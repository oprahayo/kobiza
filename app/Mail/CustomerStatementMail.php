<?php

namespace App\Mail;

use App\Models\CustomerStatementLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerStatementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CustomerStatementLink $statementLink) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Account statement from '.$this->statementLink->business->name);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.customer-statement');
    }
}
