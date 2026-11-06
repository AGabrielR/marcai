<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:remind')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('marcai:online')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('clube:mensalidades')
    ->dailyAt('06:00')
    ->onOneServer();

Schedule::command('clube:pedidos-fixos')
    ->dailyAt('06:10')
    ->onOneServer();

Schedule::command('payments:alert')
    ->dailyAt('19:00')
    ->withoutOverlapping();

Schedule::command('marcai:purgar')
    ->dailyAt('03:30')
    ->onOneServer();

Schedule::command('marcai:saude --limpar')
    ->dailyAt('03:45')
    ->onOneServer();

Schedule::command('marcai:demos-vencidas')
    ->dailyAt('03:50')
    ->onOneServer();

Schedule::command('marcai:repasses')
    ->monthlyOn(1, '01:00')
    ->onOneServer();

Schedule::command('marcai:abrir-agenda')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('marcai:orcamentos-sinal')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('marcai:pagamentos-online')
    ->everyMinute()
    ->withoutOverlapping();
