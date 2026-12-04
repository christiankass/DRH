<?php

use App\Modules\Exits\Services\ExitService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// M15 : prise d'effet des départs validés dont la date est atteinte (statut sorti, clôture des affectations et contrats).
Artisan::command('sigrh:apply-exits', function (ExitService $exits) {
    $this->info($exits->applyDueEverywhere().' départ(s) appliqué(s).');
})->purpose('Applique les départs validés arrivés à échéance');

Schedule::command('sigrh:apply-exits')->dailyAt('00:30');
