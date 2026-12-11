<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ResumenDiarioMail extends Mailable
{
    use Queueable;

    /** @param array $r salida de ResumenDiaConsulta::dia() */
    public function __construct(public array $r)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'POP Perote — Cierre del día '.$this->r['fecha'].': $'.number_format($this->r['ventas_cobradas'], 2),
        );
    }

    public function content(): Content
    {
        return new Content(html: 'mail.resumen-diario');
    }
}
