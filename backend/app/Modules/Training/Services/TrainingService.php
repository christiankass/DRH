<?php

namespace App\Modules\Training\Services;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Training\Models\EmployeeCertification;
use App\Modules\Training\Models\EmployeeCompetency;
use App\Modules\Training\Models\EmployeeTraining;
use App\Modules\Training\Models\TrainingNeed;
use Illuminate\Support\Facades\DB;

/**
 * Effets d'une formation réussie : compétences du programme portées au niveau visé (une ligne
 * d'historique, jamais à la baisse), attestation pour un programme certifiant, besoins de
 * formation correspondants marqués comme traités.
 */
class TrainingService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function completed(EmployeeTraining $training): void
    {
        $session = $training->session;
        if (! $session) {
            return;
        }
        $program = $session->program;
        $date = ($session->end_date ?? now())->toDateString();
        $links = DB::table('training_program_competencies')->where('training_program_id', $program->id)->whereNotNull('target_level')->get();
        foreach ($links as $link) {
            $current = EmployeeCompetency::query()->where('employee_id', $training->employee_id)->where('competency_id', $link->competency_id)
                ->orderByDesc('assessed_at')->orderByDesc('id')->value('level');
            if ($current === null || $current < $link->target_level) {
                EmployeeCompetency::create(['employee_id' => $training->employee_id, 'competency_id' => $link->competency_id,
                    'level' => $link->target_level, 'source' => 'training', 'assessed_at' => $date, 'assessed_by' => $this->tenant->userId()]);
            }
        }
        if ($program->is_certifying && ! EmployeeCertification::query()->where('employee_training_id', $training->id)->exists()) {
            EmployeeCertification::create(['employee_id' => $training->employee_id, 'name' => $program->translate('title'),
                'issuer' => $session->provider_name, 'issued_on' => $date, 'employee_training_id' => $training->id]);
        }
        TrainingNeed::query()->where('employee_id', $training->employee_id)->whereIn('status', ['identified', 'planned'])
            ->whereIn('competency_id', $links->pluck('competency_id'))->update(['status' => 'addressed']);
    }
}
