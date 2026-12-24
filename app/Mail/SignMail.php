<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Gemeinsame Form der Mails: kurz, ohne Dateinamen, Titel und Inhalte aus Dokumenten (Datenminimierung). */
abstract class SignMail extends Mailable
{
    use Queueable, SerializesModels;

    abstract protected function headline(): string;

    /** @return list<string> */
    abstract protected function paragraphs(): array;

    /** @return array{label: string, url: string}|null */
    protected function action(): ?array
    {
        return null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->headline());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.message', text: 'mail.message-text', with: ['headline' => $this->headline(), 'paragraphs' => $this->paragraphs(), 'action' => $this->action()]);
    }
}
