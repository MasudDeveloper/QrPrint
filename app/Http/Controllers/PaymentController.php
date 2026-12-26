<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use App\Services\BkashPgwService;
use App\Services\JobPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function initiateBkash($jobToken, BkashPgwService $bkash)
    {
        $job = PrintJob::where('job_token', $jobToken)->firstOrFail();

        if ($job->payment_status === 'paid' || $job->transactions()->exists()) {
            return redirect()->route('customer.status', $job->job_token)->with('info', 'এই অর্ডারটির বিল ইতিমধ্যে পরিশোধিত হয়েছে।');
        }

        if ($job->payment_status !== 'pending' || $job->print_status !== 'queued' || $job->total_amount <= 0) {
            return redirect()->route('customer.status', $job->job_token)->with('error_alert', 'এই অর্ডারটির জন্য আর পেমেন্ট নেওয়া যাচ্ছে না। অনুগ্রহ করে নতুন অর্ডার দিন।');
        }

        if (!BkashPgwService::isEnabled()) {
            return redirect()->route('customer.status', $job->job_token)->with('error_alert', 'বিকাশ অনলাইন পেমেন্ট গেটওয়ে বর্তমানে নিষ্ক্রিয় রয়েছে। অনুগ্রহ করে ম্যানুয়াল পেমেন্ট বা ক্যাশ ব্যবহার করুন।');
        }

        $callbackUrl = route('payment.bkash.callback', ['jobToken' => $job->job_token]);
        $result = $bkash->createPayment((float) $job->total_amount, $job->job_token, $callbackUrl);

        if ($result['status'] === 'success') {
            return redirect()->away($result['bkashURL']);
        }

        return redirect()->route('customer.status', $job->job_token)->with('error_alert', 'বিকাশ পেমেন্ট শুরু করতে সমস্যা: ' . $result['message']);
    }

    /**
     * The browser brings the customer back here, so nothing in the query is trusted:
     * the order and the amount come from bKash's own answer.
     */
    public function bkashCallback(Request $request, $jobToken, BkashPgwService $bkash, JobPaymentService $payments)
    {
        $job = PrintJob::where('job_token', $jobToken)->firstOrFail();
        $status = $request->input('status');
        $paymentId = (string) $request->input('paymentID');

        if ($job->payment_status === 'paid') {
            return redirect()->route('customer.status', $job->job_token);
        }

        if ($status === 'cancel') {
            return redirect()->route('customer.status', $job->job_token)->with('info', 'বিকাশ পেমেন্ট বাতিল করা হয়েছে। আপনি চাইলে পুনরায় চেষ্টা করতে পারেন বা কাউন্টারে ক্যাশ দিতে পারেন।');
        }

        if ($status !== 'success' || $paymentId === '') {
            return redirect()->route('customer.status', $job->job_token)->with('error_alert', 'পেমেন্ট সম্পন্ন হয়নি। কোনো সমস্যা হলে কাউন্টারে জানান।');
        }

        $payment = $bkash->executePayment($paymentId);
        if ($payment['status'] !== 'success') {
            return redirect()->route('customer.status', $job->job_token)->with('error_alert', 'বিকাশ পেমেন্ট কনফার্মেশন ব্যর্থ: ' . $payment['message']);
        }

        // Credit the order the money was really paid for, whichever order the URL names.
        $paidJob = $payment['invoice'] ? PrintJob::where('job_token', $payment['invoice'])->first() : null;
        if (!$paidJob) {
            Log::error('bKash payment without a matching order', ['trx_id' => $payment['trxID'], 'invoice' => $payment['invoice'], 'callback_job' => $job->job_token]);

            return redirect()->route('customer.status', $job->job_token)->with('error_alert', "পেমেন্টটি (TrxID: {$payment['trxID']}) এই অর্ডারের সাথে মেলেনি। অনুগ্রহ করে কাউন্টারে জানান।");
        }

        $payments->record($paidJob->shop_id, $payment['trxID'], $payment['amount'], 'bkash', $payment['customerMsisdn']);
        $result = $payments->settle($paidJob, $payment['trxID']);
        $response = redirect()->route('customer.status', $paidJob->job_token);

        return match ($result) {
            JobPaymentService::RELEASED => $response->with('success', '✅ বিকাশ পেমেন্ট সফলভাবে সম্পন্ন হয়েছে! আপনার ডকুমেন্ট স্বয়ংক্রিয়ভাবে প্রিন্ট হচ্ছে...'),
            JobPaymentService::NEEDS_REVIEW => $response->with('success', '✅ পেমেন্ট পাওয়া গেছে। দোকানদার পেজ সংখ্যা মিলিয়ে প্রিন্ট ছাড়বেন।'),
            JobPaymentService::ALREADY_USED => $response,
            default => $response->with('error_alert', "পেমেন্ট পাওয়া গেছে (TrxID: {$payment['trxID']}), কিন্তু অর্ডারের বিলের সাথে মেলেনি। অনুগ্রহ করে কাউন্টারে জানান।"),
        };
    }
}
