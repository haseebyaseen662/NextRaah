<?php

namespace App\Mail;

use App\Models\AdmissionEvent;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Stub for future Resend delivery. Prefer the log/array mailer until
 * MAIL_MAILER=resend and RESEND_API_KEY are configured.
 */
class AdmissionAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public AdmissionEvent $event,
    ) {}

    public function envelope(): Envelope
    {
        $university = $this->event->university?->name ?? 'University';

        return new Envelope(
            subject: $university.': '.$this->event->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.admission-alert',
        );
    }
}
