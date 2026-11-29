<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// withoutOverlapping() is mandatory on shared hosts: a slow run (big workspace,
// slow SMTP) would otherwise stack on top of the next tick and double-charge
// recurring invoices / duplicate reminders.
Schedule::command('invoices:generate-recurring')->hourly()->withoutOverlapping();
Schedule::command('reminders:process')->hourly()->withoutOverlapping();
Schedule::command('invoices:send-scheduled')->hourly()->withoutOverlapping();
Schedule::command('subscriptions:dun')->weekly()->withoutOverlapping();
Schedule::command('invoices:escalate-overdue')->hourly()->withoutOverlapping();
Schedule::command('quotes:mark-expired')->hourly()->withoutOverlapping();
Schedule::command('late-fees:apply')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('seo:indexnow --pseo')->dailyAt('02:45')->withoutOverlapping();
Schedule::command('db:backup')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('reports:send-scheduled')->hourly()->withoutOverlapping();
