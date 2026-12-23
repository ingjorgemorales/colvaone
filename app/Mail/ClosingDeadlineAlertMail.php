<?php

namespace App\Mail;

use App\Models\ClosingAlert;
use App\Models\ClosingDeadline;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class ClosingDeadlineAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ClosingDeadline $deadline,
        public string $type,
        public int $daysLeft,
        // Fecha que vence (la principal o la segunda fecha del mes).
        public ?\Carbon\CarbonInterface $dueOn = null,
    ) {}

    public function envelope(): Envelope
    {
        $concept = Str::limit($this->deadline->activity->concepto, 70);
        $prefix = $this->type === ClosingAlert::TYPE_DUE
            ? 'Vence hoy'
            : "Vence en {$this->daysLeft} " . ($this->daysLeft === 1 ? 'día' : 'días');

        return new Envelope(
            subject: "Cronograma de cierre · {$prefix}: {$concept}",
        );
    }

    public function content(): Content
    {
        $activity = $this->deadline->activity;

        return new Content(
            html: 'emails.closing-deadline-alert',
            with: [
                'deadline' => $this->deadline,
                'activity' => $activity,
                'isDueToday' => $this->type === ClosingAlert::TYPE_DUE,
                'daysLeft' => $this->daysLeft,
                'period' => $this->deadline->monthName() . ' ' . $activity->schedule->anio,
                'dueDate' => ClosingDeadline::spanishDate($this->dueOn ?? $this->deadline->fecha_vencimiento),
                'url' => route('financial.closing.index', ['anio' => $activity->schedule->anio, 'search' => Str::limit($activity->concepto, 60, '')]),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
