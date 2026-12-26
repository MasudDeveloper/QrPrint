<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PrintJob extends Model
{
    protected $fillable = [
        'shop_id',
        'printer_id',
        'job_token',
        'customer_name',
        'customer_phone',
        'pickup_reference',
        'file_name',
        'original_name',
        'file_path',
        'file_type',
        'total_pages',
        'copies',
        'color_mode',
        'is_duplex',
        'paper_size',
        'page_range',
        'total_amount',
        'needs_review',
        'payment_method',
        'payment_trx_id',
        'payment_sender_number',
        'payment_status',
        'print_status',
        'is_deleted_from_disk',
        'is_office_job',
        'cancel_reason',
        'cancelled_at',
        'printed_at',
    ];

    protected $casts = [
        'shop_id' => 'integer',
        'is_duplex' => 'boolean',
        'is_deleted_from_disk' => 'boolean',
        'is_office_job' => 'boolean',
        'needs_review' => 'boolean',
        'total_amount' => 'decimal:2',
        'printed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($job) {
            if (empty($job->job_token)) {
                $job->job_token = 'PS-' . strtoupper(Str::random(8));
            }
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Sheets of paper used: two pages share a sheet when printed on both sides. */
    public function sheetsUsed(): int
    {
        $sheetsPerCopy = $this->is_duplex ? (int) ceil($this->total_pages / 2) : (int) $this->total_pages;

        return $sheetsPerCopy * (int) $this->copies;
    }

    public function printStatusLabel(): string
    {
        return match ($this->print_status) {
            'printed' => 'প্রিন্ট সম্পন্ন',
            'cancelled' => 'বাতিল',
            'failed' => 'প্রিন্ট ব্যর্থ',
            'spooling' => 'প্রিন্ট হচ্ছে',
            default => 'কিউতে আছে',
        };
    }
}
