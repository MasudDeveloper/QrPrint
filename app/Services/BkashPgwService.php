<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BkashPgwService
{
    protected string $baseUrl;
    protected string $appKey;
    protected string $appSecret;
    protected string $username;
    protected string $password;
    protected bool $isSandbox;

    public function __construct()
    {
        $this->isSandbox = (bool) Setting::get('bkash_pgw_sandbox', true);
        $this->baseUrl = $this->isSandbox 
            ? 'https://tokenized.sandbox.bka.sh/v1.2.0-beta' 
            : 'https://tokenized.pay.bka.sh/v1.2.0-beta';

        $this->appKey = (string) Setting::get('bkash_pgw_app_key', config('services.bkash.app_key'));
        $this->appSecret = (string) Setting::get('bkash_pgw_app_secret', config('services.bkash.app_secret'));
        $this->username = (string) Setting::get('bkash_pgw_username', config('services.bkash.username'));
        $this->password = (string) Setting::get('bkash_pgw_password', config('services.bkash.password'));
    }

    public static function isEnabled(): bool
    {
        return (bool) Setting::get('bkash_pgw_enabled', false);
    }

    /**
     * Get or refresh bKash ID Token
     */
    public function grantToken(): ?string
    {
        if (empty($this->appKey) || empty($this->appSecret) || empty($this->username) || empty($this->password)) {
            return null;
        }

        try {
            $response = Http::timeout(30)->withHeaders([
                'Content-Type' => 'application/json',
                'username' => $this->username,
                'password' => $this->password,
            ])->post($this->baseUrl . '/tokenized/checkout/token/grant', [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['id_token'] ?? null;
            }

            Log::warning('bKash Grant Token Failed: ' . $response->body());
            return null;
        } catch (\Throwable $e) {
            Log::error('bKash Grant Token Exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create bKash Payment URL
     */
    public function createPayment(float $amount, string $invoiceNumber, string $callbackUrl): array
    {
        $idToken = $this->grantToken();
        if (!$idToken) {
            return ['status' => 'error', 'message' => 'বিকাশ গেটওয়ে অথেনটিকেশন ব্যর্থ হয়েছে। ক্রেডেনশিয়াল চেক করুন।'];
        }

        try {
            $response = Http::timeout(30)->withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => $idToken,
                'X-APP-Key' => $this->appKey,
            ])->post($this->baseUrl . '/tokenized/checkout/create', [
                'mode' => '0011',
                'payerReference' => $invoiceNumber,
                'callbackURL' => $callbackUrl,
                'amount' => number_format($amount, 2, '.', ''),
                'currency' => 'BDT',
                'intent' => 'sale',
                'merchantInvoiceNumber' => $invoiceNumber,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['bkashURL'])) {
                    return [
                        'status' => 'success',
                        'paymentID' => $data['paymentID'],
                        'bkashURL' => $data['bkashURL'],
                    ];
                }
                return ['status' => 'error', 'message' => $data['statusMessage'] ?? 'পেমেন্ট তৈরি করতে ব্যর্থ'];
            }

            return ['status' => 'error', 'message' => 'বিকাশ সার্ভার রেসপন্স ত্রুটি: ' . $response->status()];
        } catch (\Throwable $e) {
            Log::error('bKash create payment failed: ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'বিকাশ সার্ভারে সংযোগ করা যায়নি।'];
        }
    }

    /**
     * Execute bKash Payment after customer PIN entry
     */
    public function executePayment(string $paymentId): array
    {
        $idToken = $this->grantToken();
        if (!$idToken) {
            return ['status' => 'error', 'message' => 'টোকেন এক্সপায়ার হয়েছে'];
        }

        try {
            $response = Http::timeout(30)->withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => $idToken,
                'X-APP-Key' => $this->appKey,
            ])->post($this->baseUrl . '/tokenized/checkout/execute', [
                'paymentID' => $paymentId,
            ]);

            $data = $response->json();
            if (($data['transactionStatus'] ?? null) !== 'Completed') {
                // A repeated callback cannot be executed twice, so ask bKash what became of it.
                $data = $this->queryPayment($paymentId, $idToken) ?? $data;
            }
        } catch (\Throwable $e) {
            Log::warning('bKash execute failed, querying payment instead: ' . $e->getMessage());
            $data = $this->queryPayment($paymentId, $idToken);
        }

        if (($data['transactionStatus'] ?? null) === 'Completed' && !empty($data['trxID'])) {
            return [
                'status' => 'success',
                'trxID' => strtoupper($data['trxID']),
                'amount' => (float) ($data['amount'] ?? 0),
                'invoice' => $data['merchantInvoiceNumber'] ?? $data['merchantInvoice'] ?? null,
                'customerMsisdn' => $data['customerMsisdn'] ?? null,
            ];
        }

        return ['status' => 'error', 'message' => $data['statusMessage'] ?? 'পেমেন্ট সফল হয়নি'];
    }

    private function queryPayment(string $paymentId, string $idToken): ?array
    {
        try {
            $response = Http::timeout(30)->withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => $idToken,
                'X-APP-Key' => $this->appKey,
            ])->post($this->baseUrl . '/tokenized/checkout/payment/status', [
                'paymentID' => $paymentId,
            ]);

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::error('bKash payment query failed: ' . $e->getMessage());
            return null;
        }
    }
}
