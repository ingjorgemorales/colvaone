<?php

namespace App\Mail;

use App\Models\ClosingActivity;
use App\Models\ClosingResponsible;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso de nueva actividad del cronograma de cierre para sus responsables y usuarios en copia. */
class ClosingActivityCreatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ClosingActivity $activity,
        public string $createdBy,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Nueva actividad asignada - Cronograma de Cierre');
    }

    public function content(): Content
    {
        $activity = $this->activity;
        $dates = $activity->deadlines
            ->where('no_aplica', false)
            ->filter(fn ($deadline) => $deadline->fecha_vencimiento)
            ->map(fn ($deadline) => [
                'month' => $deadline->monthName(),
                'dates' => collect($deadline->dueDates())->map(fn ($date) => $date->format('d/m/Y'))->implode(' y '),
            ])
            ->values();

        return new Content(
            html: 'emails.closing-activity-created',
            with: [
                'year' => $activity->schedule->anio,
                'responsibles' => $activity->responsibleNames(', ') ?: '-',
                'copies' => ClosingActivity::ccEnabled()
                    ? $activity->ccUsers->map(fn ($user) => ClosingResponsible::userFullName($user))->implode(', ')
                    : '',
                'dates' => $dates,
                'createdByName' => $this->createdBy,
                'url' => $activity->url(),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
