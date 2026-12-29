<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Shop extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'address',
        'phone',
        'bkash_number',
        'nagad_number',
        'rate_bw_single',
        'rate_bw_double',
        'rate_photocopy_single',
        'rate_photocopy_double',
        'rate_color_single',
        'rate_color_double',
        'rate_photo_passport',
        'rate_nid_bw',
        'rate_nid_color',
        'has_bw_print',
        'has_color_print',
        'has_duplex_print',
        'has_photocopier',
        'has_passport_photo',
        'has_nid_print',
        'is_office_mode',
        'api_token',
        'is_active',
        'last_agent_heartbeat_at',
        'last_app_heartbeat_at',
        'subscription_plan',
        'subscription_expires_at',
        'expiry_reminder_sent',
        'is_lifetime',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_lifetime' => 'boolean',
        'is_office_mode' => 'boolean',
        'subscription_expires_at' => 'datetime',
        'has_bw_print' => 'boolean',
        'has_color_print' => 'boolean',
        'has_duplex_print' => 'boolean',
        'has_photocopier' => 'boolean',
        'has_passport_photo' => 'boolean',
        'has_nid_print' => 'boolean',
        'rate_bw_single' => 'decimal:2',
        'rate_bw_double' => 'decimal:2',
        'rate_photocopy_single' => 'decimal:2',
        'rate_photocopy_double' => 'decimal:2',
        'rate_color_single' => 'decimal:2',
        'rate_color_double' => 'decimal:2',
        'rate_photo_passport' => 'decimal:2',
        'rate_nid_bw' => 'decimal:2',
        'rate_nid_color' => 'decimal:2',
        'last_agent_heartbeat_at' => 'datetime',
        'last_app_heartbeat_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($shop) {
            if (empty($shop->api_token)) {
                $shop->api_token = Str::random(40);
            }
            if (empty($shop->slug)) {
                $shop->slug = Str::slug($shop->name) . '-' . Str::lower(Str::random(5));
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(Printer::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ShopSubscription::class);
    }

    /**
     * Check if shop subscription is currently valid and active
     */
    public function isSubscriptionActive(): bool
    {
        if ($this->is_lifetime) {
            return true;
        }

        if (!$this->subscription_expires_at) {
            // Default free trial logic or newly registered shop: 24 hours from created_at
            return $this->created_at ? $this->created_at->addHours(24)->isFuture() : false;
        }

        return $this->subscription_expires_at->isFuture();
    }

    /**
     * How many days before expiry (3 or 1) a reminder is due now, or null when none is.
     */
    public function dueExpiryReminder(): ?int
    {
        $expiresAt = $this->subscription_expires_at;
        if ($this->is_lifetime || !$expiresAt || $expiresAt->isPast()) {
            return null;
        }
        // The 24 hour trial would be "about to expire" from the moment of sign-up.
        if ($this->created_at && $this->created_at->copy()->addHours(25)->gte($expiresAt)) {
            return null;
        }

        $days = match (true) {
            $expiresAt->lte(now()->addDay()) => 1,
            $expiresAt->lte(now()->addDays(3)) => 3,
            default => null,
        };
        $alreadySent = in_array($this->expiry_reminder_sent, [$this->expiryReminderKey(1), $this->expiryReminderKey($days ?? 0)], true);

        return $days && !$alreadySent ? $days : null;
    }

    public function expiryReminderKey(int $days): string
    {
        return $this->subscription_expires_at->timestamp . ':' . $days;
    }

    /**
     * Get remaining days of current subscription
     */
    public function getDaysRemainingAttribute(): ?int
    {
        if ($this->is_lifetime) {
            return null; // Unlimited
        }

        $expiresAt = $this->subscription_expires_at ?? ($this->created_at ? $this->created_at->addHours(24) : null);
        if (!$expiresAt || $expiresAt->isPast()) {
            return 0;
        }

        $hours = (int) now()->diffInHours($expiresAt, false);
        return max(1, (int) ceil($hours / 24));
    }

    /**
     * Get human-friendly Bengali time remaining label
     * Example: "২৩ ঘণ্টা বাকি", "৫ দিন বাকি", "আজীবন (লাইফটাইম)", "মেয়াদ উত্তীর্ণ"
     */
    public function getTimeRemainingLabelAttribute(): string
    {
        if ($this->is_lifetime) {
            return 'আজীবন (আনলিমিটেড)';
        }

        $expiresAt = $this->subscription_expires_at ?? ($this->created_at ? $this->created_at->addHours(24) : null);
        if (!$expiresAt || $expiresAt->isPast()) {
            return 'মেয়াদ উত্তীর্ণ (Expired)';
        }

        $hours = (int) now()->diffInHours($expiresAt, false);
        if ($hours < 24) {
            $h = max(1, $hours);
            return \App\Helpers\BanglaHelper::bnNumber($h) . ' ঘণ্টা বাকি';
        }

        $days = (int) ceil($hours / 24);
        return \App\Helpers\BanglaHelper::bnNumber($days) . ' দিন বাকি';
    }

    /**
     * Get Bengali formatted expiration date
     * Example: "২৬ অক্টোবর, ২০২৬"
     */
    public function getFormattedExpiresAtAttribute(): string
    {
        if ($this->is_lifetime) {
            return 'আজীবন লাইসেন্স';
        }

        if (!$this->subscription_expires_at) {
            return 'নির্ধারিত নেই';
        }

        return \App\Helpers\BanglaHelper::bnDate($this->subscription_expires_at);
    }

    /**
     * Get friendly Bangla plan label
     */
    public function getPlanLabelAttribute(): string
    {
        if ($this->is_lifetime) {
            return 'লাইফটাইম আনলিমিটেড (Lifetime)';
        }

        return match ($this->subscription_plan) {
            'monthly_starter' => 'মান্থলি স্টার্টার (দোকান)',
            'yearly_pro' => 'ইয়ারলি প্রো (১ বছর)',
            'lifetime' => 'লাইফটাইম (দোকান)',
            'office_basic_monthly' => 'অফিস বেসিক (১ মাস)',
            'office_basic_yearly' => 'অফিস বেসিক (১ বছর)',
            'office_corporate_yearly' => 'কর্পোরেট প্রো (১ বছর)',
            'office_trial' => 'অফিস ফ্রি ট্রায়াল (Corporate Trial)',
            default => 'ফ্রি ট্রায়াল (Free Trial)',
        };
    }
}
