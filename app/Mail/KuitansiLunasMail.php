<?php

namespace App\Mail;

use App\Models\Pembayaran;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class KuitansiLunasMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public Pembayaran $pembayaran,
    ) {}

    public function envelope(): Envelope
    {
        $nomor = $this->pembayaran->no_kuitansi ?? "#{$this->pembayaran->id}";

        return new Envelope(
            subject: "Kuitansi Pembayaran Lunas {$nomor}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.kuitansi-lunas',
            with: [
                'pembayaran' => $this->pembayaran,
                'siswa' => $this->pembayaran->siswa,
            ],
        );
    }
}
