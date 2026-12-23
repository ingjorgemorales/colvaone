<?php

namespace App\Mail;

use App\Models\ClosingDeadline;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Aviso de cambio de estado de un vencimiento mensual del cronograma de cierre. */
class ClosingStatusChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ClosingDeadline $deadline,
        public string $previousStatus,
        public string $newStatus,
        public string $changedBy,
        public Carbon $changedAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Actualización de estado - Cronograma de Cierre');
    }

    public function content(): Content
    {
        $activity = $this->deadline->activity;

        return new Content(
            html: 'emails.closing-status-changed',
            with: [
                'activity' => $activity,
                'deadline' => $this->deadline,
                'month' => mb_strtolower($this->deadline->monthName()),
                'year' => $activity->schedule->anio,
                'previousStatus' => $this->previousStatus,
                'newStatus' => $this->newStatus,
                'changedBy' => $this->changedBy,
                'changedAtText' => $this->changedAt->format('d/m/Y H:i'),
                'url' => route('financial.closing.index', ['anio' => $activity->schedule->anio, 'search' => Str::limit($activity->concepto, 60, '')]),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
