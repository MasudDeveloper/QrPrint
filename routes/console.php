<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\PrintJob;
use App\Support\PrintStorage;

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

Schedule::command('print:cleanup-orphaned')->hourly()->withoutOverlapping();
