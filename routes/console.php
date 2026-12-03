<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\LeadNotificationService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leads:expire-notifications', function (LeadNotificationService $notifications) {
    $count = $notifications->expirePending();
    $this->info("{$count} notificaciones vencidas.");
})->purpose('Marca mensajes sin confirmacion de entrega dentro del plazo configurado');

Artisan::command('leads:sync-notifications', function (LeadNotificationService $notifications) {
    $count = $notifications->syncPending();
    $this->info("{$count} notificaciones consultadas en Twilio.");
})->purpose('Sincroniza con Twilio los mensajes que esperan confirmacion');
