<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Exits\Services\ExitService;
use App\Modules\Organization\Services\RdcDefaults;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// M15 : prise d'effet des départs validés dont la date est atteinte (statut sorti, clôture des affectations et contrats).
Artisan::command('sigrh:apply-exits', function (ExitService $exits) {
    $this->info($exits->applyDueEverywhere().' départ(s) appliqué(s).');
})->purpose('Applique les départs validés arrivés à échéance');

// Paramétrage de référence tiré des textes officiels de la RDC (paie, congés, retraite), non destructif.
Artisan::command('sigrh:rdc-defaults {organization* : code(s) de l\'institution, ou « all » pour toutes}', function (TenantContext $tenant, RdcDefaults $defaults) {
    $codes = $this->argument('organization');
    $orgs = $tenant->asPlatformAdmin(fn () => DB::table('organizations')->when($codes !== ['all'],
        fn ($q) => $q->whereIn('code', $codes))->pluck('id', 'code'));
    if ($orgs->isEmpty()) {
        $this->error('Aucune institution trouvée.');

        return 1;
    }
    foreach ($orgs as $code => $id) {
        $report = $tenant->runAs(null, $id, fn () => $defaults->apply());
        $this->info(sprintf('%s : %d paramètre(s), %d type(s) de congé, %d rubrique(s) de paie créés (règles en brouillon).', $code,
            count($report['settings']['created']), count($report['leave_types']['created']), count($report['payroll']['created'])));
    }

    return 0;
})->purpose('Charge le paramétrage officiel RDC (retraite, congés, cotisations, IPR) dans une ou plusieurs institutions');

Schedule::command('sigrh:apply-exits')->dailyAt('00:30');
