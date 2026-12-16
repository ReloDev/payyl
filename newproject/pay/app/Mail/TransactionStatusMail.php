<?php

namespace App\Mail;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TransactionStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $transaction_status,
        public Transaction $transaction,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Paiement à GENERAL INVASION SARL',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.transaction_status',
        );
    }
}
