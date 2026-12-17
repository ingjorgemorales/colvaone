<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:send-overdue-reminders')
    ->dailyAt('08:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();

Schedule::command('cierre:enviar-alertas')
    ->dailyAt('07:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();
