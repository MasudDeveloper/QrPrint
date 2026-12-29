<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Mail\SubscriptionExpiring;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Support\PrintStorage;
use Illuminate\Support\Facades\Mail;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('print:cleanup-orphaned', function () {
    $count = 0;

    PrintJob::where('payment_status', 'pending')
        ->where('created_at', '<', now()->subHours(24))
        ->whereDoesntHave('transactions') // Money was received: the shopkeeper must decide.
        ->eachById(function (PrintJob $job) use (&$count) {
            PrintStorage::delete($job->file_path);
            $job->update([
                'is_deleted_from_disk' => true,
                'payment_status' => 'cancelled',
                'print_status' => 'cancelled',
                'cancel_reason' => 'পেমেন্ট না করায় ২৪ ঘণ্টা পর স্বয়ংক্রিয়ভাবে মুছে ফেলা হয়েছে',
            ]);
            $count++;
        });

    // Files that are no longer needed. Paid jobs still waiting to print are never touched.
    PrintJob::where('is_deleted_from_disk', false)
        ->where(fn ($query) => $query
            ->where(fn ($q) => $q->whereIn('print_status', ['cancelled', 'printed'])->where('updated_at', '<', now()->subHours(24)))
            ->orWhere(fn ($q) => $q->where('print_status', 'failed')->where('updated_at', '<', now()->subHours(72))))
        ->eachById(function (PrintJob $job) use (&$count) {
            PrintStorage::delete($job->file_path);
            $job->timestamps = false;
            $job->update(['is_deleted_from_disk' => true]);
            $count++;
        });

    $temporary = PrintStorage::purgeOlderThan('share_temp', now()->subHours(24)->timestamp);
    foreach (glob(storage_path('app') . '/{ps_pkg_,temp_in_,temp_nid_}*', GLOB_BRACE) ?: [] as $file) {
        if (is_file($file) && filemtime($file) < now()->subHours(2)->timestamp && @unlink($file)) {
            $temporary++;
        }
    }

    $this->info("Cleaned up {$count} print job file(s) and {$temporary} temporary file(s).");
})->purpose('Purge expired unpaid customer files older than 24 hours to free server disk space');

Artisan::command('subscriptions:remind', function () {
    app('mail.manager'); // Applies the SMTP account saved in the admin panel.
    if (config('mail.default') === 'log') {
        $this->warn('No SMTP account is set up, so no reminder was sent.');

        return;
    }

    $sent = 0;
    Shop::with('user')->where('is_active', true)->where('is_lifetime', false)
        ->whereBetween('subscription_expires_at', [now(), now()->addDays(3)])
        ->eachById(function (Shop $shop) use (&$sent) {
            $days = $shop->dueExpiryReminder();
            if (!$days || !$shop->user?->email) {
                return;
            }

            // Marked before sending: if the mark cannot be saved, nobody is mailed every hour.
            $before = $shop->expiry_reminder_sent;
            $shop->update(['expiry_reminder_sent' => $shop->expiryReminderKey($days)]);

            try {
                Mail::to($shop->user->email)->send(new SubscriptionExpiring($shop));
                $sent++;
            } catch (\Throwable $e) {
                $shop->update(['expiry_reminder_sent' => $before]); // The next hourly run tries again.
                report($e);
            }
        });

    $this->info("Sent {$sent} reminder(s).");
})->purpose('Email shops and offices 3 days and 1 day before their package expires');

// Hourly, so a missed run is caught up the same day; each reminder goes out once.
Schedule::command('subscriptions:remind')->hourly()->between('9:00', '20:59')->withoutOverlapping();
Schedule::command('print:cleanup-orphaned')->hourly()->withoutOverlapping();
