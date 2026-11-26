<?php

namespace App\Modules\Inventory\Mail;

use App\Modules\Inventory\Models\AdminNotification;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdminAlertMail extends Mailable
{
    public function __construct(public AdminNotification $notification) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->notification->title);
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>'.e($this->notification->body).'</p>');
    }
}
