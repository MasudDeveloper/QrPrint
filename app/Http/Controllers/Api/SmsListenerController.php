<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\PrintJob;
use App\Services\JobPaymentService;
use Illuminate\Http\Request;

class SmsListenerController extends Controller
{
    public function receiveSms(Request $request, JobPaymentService $payments)
    {
        $token = $request->bearerToken() ?: $request->header('X-Agent-Token');
        $shop = $token ? Shop::where('api_token', $token)->first() : null;
        if (!$shop) {
            return response()->json(['error' => 'Invalid shop token'], 401);
        }

        $shop->update(['last_app_heartbeat_at' => now()]);

        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->json([
                'status' => 'subscription_expired',
                'message' => 'Shop subscription has expired.',
            ], 403);
        }

        $trxId = strtoupper(trim((string) $request->input('trx_id')));
        $amount = (float) $request->input('amount', 0);
        $method = strtolower((string) $request->input('method')) === 'nagad' ? 'nagad' : 'bkash';
        $sender = substr(preg_replace('/[^0-9+]/', '', (string) $request->input('sender_phone')), 0, 20) ?: null;

        if (!preg_match('/^[A-Z0-9]{6,50}$/', $trxId) || $amount <= 0) {
            return response()->json(['error' => 'Missing transaction data'], 400);
        }

        $transaction = $payments->record($shop->id, $trxId, $amount, $method, $sender);
        if ($transaction->print_job_id) {
            return response()->json([
                'status' => 'already_used',
                'message' => 'Transaction ID already recorded and linked to a job.',
            ]);
        }

        $pending = PrintJob::where('shop_id', $shop->id)
            ->where('payment_status', 'pending')
            ->where('total_amount', '<=', $transaction->amount);

        $job = (clone $pending)->where('payment_trx_id', $trxId)->oldest('id')->first();

        // Customers who gave a phone number but no TrxID: accept only an unambiguous match.
        if (!$job && $sender && strlen($digits = substr(preg_replace('/[^0-9]/', '', $sender), -10)) === 10) {
            $candidates = (clone $pending)
                ->whereNull('payment_trx_id')
                ->whereIn('payment_method', ['bkash', 'nagad'])
                ->where('customer_phone', 'like', "%{$digits}")
                ->where('created_at', '>=', now()->subHours(2))
                ->limit(2)
                ->get();
            $job = $candidates->count() === 1 ? $candidates->first() : null;
        }

        $result = $job ? $payments->settle($job, $trxId) : null;

        if ($result === JobPaymentService::RELEASED) {
            return response()->json([
                'status' => 'matched',
                'job_token' => $job->job_token,
                'message' => 'Payment verified, job released for printing.',
            ]);
        }

        if ($result === JobPaymentService::NEEDS_REVIEW) {
            return response()->json([
                'status' => 'matched_needs_review',
                'job_token' => $job->job_token,
                'message' => 'Payment verified. The shopkeeper must confirm the page count.',
            ]);
        }

        return response()->json([
            'status' => 'recorded',
            'message' => 'Transaction logged, awaiting customer claim.',
        ]);
    }

    public function appHeartbeat(Request $request)
    {
        $token = $request->bearerToken() ?: $request->header('X-Agent-Token');
        $shop = $token ? Shop::where('api_token', $token)->first() : null;
        if (!$shop) {
            return response()->json(['error' => 'Invalid shop token'], 401);
        }

        $shop->update(['last_app_heartbeat_at' => now()]);

        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->json([
                'status' => 'subscription_expired',
                'message' => 'Shop subscription has expired.',
            ], 403);
        }

        return response()->json([
            'status' => 'ok',
            'shop_name' => $shop->name,
            'server_time' => now()->format('Y-m-d H:i:s'),
            'message' => 'Android SMS App connected successfully.',
        ]);
    }
}
