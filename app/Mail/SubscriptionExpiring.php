<?php

namespace App\Mail;

use App\Models\Shop;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SubscriptionExpiring extends Mailable
{
    public function __construct(public Shop $shop)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "PrintSheba-র মেয়াদ শেষ হচ্ছে: {$this->shop->time_remaining_label}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.subscription-expiring');
    }
}
