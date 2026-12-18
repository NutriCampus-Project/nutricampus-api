<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CodigoRecuperacionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $nombreUsuario,
        public readonly string $codigo,
        public readonly int $minutosValidez = 15,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Código para restablecer contraseña - NutriCampus UNA Puno',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.codigo-recuperacion',
        );
    }
}
