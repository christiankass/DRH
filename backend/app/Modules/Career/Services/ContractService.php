<?php

namespace App\Modules\Career\Services;

use App\Modules\Career\Models\ContractType;
use App\Modules\Career\Models\EmploymentContract;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie des contrats (M05) : brouillon -> soumis -> actif -> terminé / rompu, renouvellement
 * chaîné, annulation avant validation seulement. Un contrat validé n'est jamais supprimé (RG004).
 */
class ContractService
{
    private const TRANSITIONS = [
        'submit' => [['draft'], 'pending_approval'],
        'approve' => [['draft', 'pending_approval'], 'active'],
        'suspend' => [['active'], 'suspended'],
        'resume' => [['suspended'], 'active'],
        'end' => [['active', 'suspended'], 'ended'],
        'terminate' => [['active', 'suspended'], 'terminated'],
        'cancel' => [['draft', 'pending_approval'], 'cancelled'],
    ];

    public function __construct(private readonly TenantContext $tenant) {}

    public function checkDates(array $data, ?EmploymentContract $contract = null): void
    {
        $typeId = $data['contract_type_id'] ?? $contract?->contract_type_id;
        $end = array_key_exists('end_date', $data) ? $data['end_date'] : $contract?->end_date;
        if ($typeId && ContractType::query()->whereKey($typeId)->value('has_end_date') && ! $end) {
            throw ApiException::make('contract_end_required', 422);
        }
    }

    public function transition(EmploymentContract $contract, string $action, array $data = []): EmploymentContract
    {
        [$from, $to] = self::TRANSITIONS[$action] ?? throw ApiException::make('not_found', 404);
        if (! in_array($contract->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }

        return DB::transaction(function () use ($contract, $action, $to, $data) {
            $changes = ['status' => $to];
            if ($action === 'approve') {
                $changes += ['approved_by' => $this->tenant->userId(), 'approved_at' => now()];
                // Le contrat renouvelé prend fin la veille du nouveau.
                if ($contract->previous_contract_id) {
                    $previous = EmploymentContract::query()->find($contract->previous_contract_id);
                    if ($previous && in_array($previous->status, ['active', 'suspended'], true)) {
                        $previousEnd = CarbonImmutable::parse($contract->start_date)->subDay();
                        $previous->update(['status' => 'ended', 'end_date' => $previous->end_date && $previous->end_date->lt($previousEnd) ? $previous->end_date : $previousEnd->toDateString()]);
                    }
                }
            }
            if (in_array($action, ['end', 'terminate'], true)) {
                $changes['end_date'] = $data['end_date'] ?? $contract->end_date?->toDateString() ?? now()->toDateString();
                if ($action === 'terminate') {
                    $changes['termination_reason'] = $data['termination_reason'] ?? null;
                }
            }
            $contract->fill($changes)->save();

            return $contract;
        });
    }

    /** Renouvellement : nouveau contrat en brouillon chaîné au précédent. */
    public function renew(EmploymentContract $contract, array $data): EmploymentContract
    {
        if (! in_array($contract->status, ['active', 'suspended', 'ended'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $start = $data['start_date'] ?? ($contract->end_date ? $contract->end_date->addDay()->toDateString() : now()->toDateString());

        return EmploymentContract::create([
            'employee_id' => $contract->employee_id,
            'contract_type_id' => $data['contract_type_id'] ?? $contract->contract_type_id,
            'reference_number' => $data['reference_number'],
            'start_date' => $start,
            'end_date' => $data['end_date'] ?? null,
            'position_id' => $contract->position_id,
            'job_grade_id' => $contract->job_grade_id,
            'weekly_hours' => $contract->weekly_hours,
            'previous_contract_id' => $contract->id,
            'status' => 'draft',
            'created_by' => $this->tenant->userId(),
        ]);
    }
}
