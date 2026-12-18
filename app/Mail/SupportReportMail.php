<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A support report reaches the platform owner's inbox the moment a shop
 * files it, so a report is not lost inside one shop's screen.
 */
final class SupportReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, string> $lines */
    public function __construct(
        public string $shopName,
        public array $lines,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'بلاغ دعم جديد من '.$this->shopName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.support-report',
            with: [
                'heading' => 'بلاغ دعم جديد من '.$this->shopName,
                'lines' => $this->lines,
            ],
        );
    }
}
