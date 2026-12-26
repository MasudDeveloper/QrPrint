<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The app clock moved from UTC to Asia/Dhaka (UTC+6). Existing expiry times were
 * written in UTC, so without this every subscription would end six hours early.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->shift(6);
    }

    public function down(): void
    {
        $this->shift(-6);
    }

    private function shift(int $hours): void
    {
        DB::table('shops')->whereNotNull('subscription_expires_at')->orderBy('id')
            ->each(function ($shop) use ($hours) {
                DB::table('shops')->where('id', $shop->id)->update([
                    'subscription_expires_at' => Carbon::parse($shop->subscription_expires_at)->addHours($hours)->format('Y-m-d H:i:s'),
                ]);
            });
    }
};
