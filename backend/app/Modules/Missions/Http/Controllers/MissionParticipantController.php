<?php

namespace App\Modules\Missions\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Missions\Models\Mission;
use App\Modules\Missions\Models\MissionParticipant;
use App\Modules\Missions\Services\MissionService;
use App\Modules\Organization\Services\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Participants d'une mission. L'indemnité journalière et le nombre de jours indemnisés sont
 * saisis (selon le barème de l'institution, non codé) ; la devise par défaut vient du paramètre
 * missions.default_per_diem_currency. Ajout et retrait uniquement tant que l'ordre est en préparation.
 */
class MissionParticipantController extends CrudController
{
    protected function model(): string
    {
        return MissionParticipant::class;
    }

    protected function table(): string
    {
        return 'mission_participants';
    }

    protected function viewPermission(): string
    {
        return 'missions.view';
    }

    protected function managePermission(): string
    {
        return 'missions.manage';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['mission_id' => ['nullable', 'uuid'], 'employee_id' => ['nullable', 'uuid'],
            'settlement_status' => ['nullable', Rule::in(MissionParticipant::SETTLEMENT)]]);

        return MissionParticipant::query()->with(['employee.person', 'mission', 'expenses'])
            ->when($request->query('mission_id'), fn ($q, $id) => $q->where('mission_id', $id))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('settlement_status'), fn ($q, $s) => $q->where('settlement_status', $s))
            ->orderByDesc(Mission::query()->select('departure_date')->whereColumn('missions.id', 'mission_participants.mission_id'));
    }

    protected function editable(Model $model): bool
    {
        return ! in_array($model->mission?->status, ['closed', 'cancelled', 'rejected'], true);
    }

    protected function inUse(Model $model): bool
    {
        return $model->mission?->status !== 'draft' || $model->expenses()->exists();
    }

    protected function rules(?Model $model): array
    {
        return [
            'mission_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('missions')],
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true),
                Rule::unique('mission_participants')->where('mission_id', request()->input('mission_id'))],
            'role' => ['sometimes', 'nullable', 'string', 'max:60'],
            'daily_allowance' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'allowance_days' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'advance_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'advance_paid_at' => ['sometimes', 'nullable', 'date'],
            'settlement_status' => ['sometimes', 'nullable', Rule::in(MissionParticipant::SETTLEMENT)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (array_key_exists('settlement_status', $data) && ($data['settlement_status'] === null || ! $model)) {
            unset($data['settlement_status']);
        }
        if (! $model) {
            /** @var Mission $mission */
            $mission = Mission::query()->findOrFail($data['mission_id']);
            if ($mission->status !== 'draft') {
                throw ApiException::make('locked', 409);
            }
            app(MissionService::class)->assertAvailable([$data['employee_id']], $mission->departure_date->toDateString(),
                $mission->return_date->toDateString(), $mission->id);
        }
        $hasAmount = ($data['daily_allowance'] ?? $model?->daily_allowance) !== null || ($data['advance_amount'] ?? $model?->advance_amount) !== null;
        if ($hasAmount && empty($data['currency']) && ! $model?->currency) {
            $data['currency'] = app(Settings::class)->get('missions.default_per_diem_currency');
            if (! $data['currency']) {
                throw ApiException::make('currency_required', 422);
            }
        }

        return $data;
    }

    /** Résumé pour la fiche mission : indemnités dues, avance, dépenses acceptées. */
    public static function summarize(MissionParticipant $p): array
    {
        $allowance = $p->daily_allowance !== null && $p->allowance_days !== null ? round($p->daily_allowance * $p->allowance_days, 2) : null;
        $expenses = $p->relationLoaded('expenses') ? $p->expenses : $p->expenses()->get();

        return [
            'id' => $p->id, 'employee_id' => $p->employee_id, 'employee' => $p->employee?->summary(), 'role' => $p->role,
            'daily_allowance' => $p->daily_allowance, 'allowance_days' => $p->allowance_days, 'allowance_total' => $allowance,
            'currency' => $p->currency, 'advance_amount' => $p->advance_amount, 'advance_paid_at' => $p->advance_paid_at?->toIso8601String(),
            'settlement_status' => $p->settlement_status,
            'expenses_submitted' => $expenses->where('status', 'submitted')->count(),
            'expenses_accepted' => $expenses->where('status', 'accepted')->groupBy('currency')
                ->map(fn ($g, $c) => ['currency' => $c, 'amount' => round($g->sum('amount'), 2)])->values(),
        ];
    }

    protected function present(Model $p): array
    {
        /** @var MissionParticipant $p */
        $p->loadMissing(['employee.person', 'mission', 'expenses']);

        return self::summarize($p) + [
            'mission_id' => $p->mission_id,
            'mission' => $p->mission ? ['id' => $p->mission->id, 'reference_number' => $p->mission->reference_number,
                'destination_text' => $p->mission->destination_text, 'departure_date' => $p->mission->departure_date?->toDateString(),
                'return_date' => $p->mission->return_date?->toDateString(), 'status' => $p->mission->status] : null,
            'editable' => $this->editable($p),
            'label' => trim(($p->employee?->person?->fullName() ?? '').' · '.($p->mission?->reference_number ?? '')),
        ];
    }
}
