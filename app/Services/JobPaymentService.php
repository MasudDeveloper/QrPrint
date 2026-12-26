<?php

namespace App\Services;

use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * The single place where a digital payment is attached to a print job.
 * Every step holds a lock on the shop row, so one payment can never release two jobs.
 */
class JobPaymentService
{
    public const RELEASED = 'released';
    public const NEEDS_REVIEW = 'needs_review';
    public const INSUFFICIENT = 'insufficient';
    public const ALREADY_USED = 'already_used';
    public const NOT_FOUND = 'not_found';
    public const NOT_PAYABLE = 'not_payable';

    /** Record a payment reported by the shop's phone or by bKash. Safe to call twice. */
    public function record(int $shopId, string $trxId, float $amount, string $method, ?string $sender): Transaction
    {
        return $this->locked($shopId, fn () => Transaction::firstOrCreate(
            ['shop_id' => $shopId, 'trx_id' => $trxId],
            [
                'amount' => $amount,
                'payment_method' => $method,
                'sender_number' => $sender,
                'status' => 'completed',
            ]
        ));
    }

    /** Pay a job with an already recorded transaction. */
    public function settle(PrintJob $job, string $trxId): string
    {
        return $this->locked($job->shop_id, function () use ($job, $trxId) {
            $job->refresh();
            $transaction = Transaction::where('shop_id', $job->shop_id)
                ->where('trx_id', $trxId)
                ->where('status', 'completed')
                ->first();

            if (!$transaction) {
                return self::NOT_FOUND;
            }
            if ($transaction->print_job_id) {
                return self::ALREADY_USED;
            }
            if ($job->payment_status !== 'pending' || $job->transactions()->exists()) {
                return self::NOT_PAYABLE;
            }
            if ((float) $transaction->amount < (float) $job->total_amount) {
                return self::INSUFFICIENT;
            }

            $transaction->update(['print_job_id' => $job->id]);
            $job->update([
                'payment_status' => $job->needs_review ? 'pending' : 'paid',
                'payment_trx_id' => $trxId,
                'payment_sender_number' => $transaction->sender_number ?: $job->payment_sender_number,
            ]);

            return $job->needs_review ? self::NEEDS_REVIEW : self::RELEASED;
        });
    }

    /** Why a TrxID typed by a customer cannot pay this amount, or null when it can (or has not arrived yet). */
    public function rejection(Shop $shop, string $trxId, float $amount): ?string
    {
        $transaction = Transaction::where('shop_id', $shop->id)->where('trx_id', $trxId)->first();
        $usedByJob = PrintJob::where('shop_id', $shop->id)
            ->where('payment_trx_id', $trxId)
            ->where('payment_status', 'paid')
            ->exists();

        if ($usedByJob || $transaction?->print_job_id) {
            return "এই TrxID ({$trxId}) ইতিমধ্যে ব্যবহার করা হয়েছে! অনুগ্রহ করে সঠিক বা নতুন ট্রানজেকশন আইডি দিন।";
        }

        if ($transaction && (float) $transaction->amount < $amount) {
            return "প্রদত্ত TrxID-এর পেমেন্ট পরিমাণ (৳{$transaction->amount}) আপনার মোট বিলের (৳{$amount}) চেয়ে কম! অনুগ্রহ করে সঠিক পরিমাণের পেমেন্ট করুন অথবা কাউন্টারে ক্যাশ দিন।";
        }

        return null;
    }

    private function locked(int $shopId, \Closure $work): mixed
    {
        return DB::transaction(function () use ($shopId, $work) {
            Shop::whereKey($shopId)->lockForUpdate()->first();

            return $work();
        });
    }
}
