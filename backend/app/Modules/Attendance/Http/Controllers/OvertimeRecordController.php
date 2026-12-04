<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\OvertimeRecord;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Heures supplémentaires et heures de garde : calculées par le moteur de temps ou déclarées,
 * validées avant transmission à la paie. Leur valorisation relève des règles de paie (D-PAIE-2).
 */
class OvertimeRecordController extends CrudController
{
    protected function model(): string
    {
        return OvertimeRecord::class;
    }

    protected function table(): string
    {
        return 'overtime_records';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.adjust';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(OvertimeRecord::STATUSES)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return OvertimeRecord::query()->with(['employee.person', 'type'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('work_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('work_date', '<=', $d))
            ->orderByDesc('work_date');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'pending';
    }

    protected function rules(?Model $model): array
    {
        $org = $this->tenant()->organizationId();

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'work_date' => [$model ? 'sometimes' : 'required', 'date', 'before_or_equal:today'],
            'minutes' => [$model ? 'sometimes' : 'required', 'integer', 'between:1,1440'],
            'overtime_type_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('reference_values', 'id')->where('domain', 'overtime_type')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $org))],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        return $model ? $data : $data + ['source' => 'declared', 'status' => 'pending'];
    }

    public function approve(string $id): JsonResponse
    {
        return $this->decide($id, 'approved');
    }

    public function reject(string $id): JsonResponse
    {
        return $this->decide($id, 'rejected');
    }

    private function decide(string $id, string $status): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $record = $this->find($id);
        if ($record->status !== 'pending') {
            throw ApiException::make('invalid_transition', 409);
        }
        $record->update(['status' => $status, 'approved_by' => $status === 'approved' ? $this->tenant()->userId() : null,
            'approved_at' => $status === 'approved' ? now() : null]);
        $this->audit()->log($status === 'approved' ? 'approve' : 'reject', 'overtime_records', $record->id);

        return response()->json(['data' => $this->present($record->fresh())]);
    }

    protected function present(Model $o): array
    {
        /** @var OvertimeRecord $o */
        $o->loadMissing(['employee.person', 'type']);

        return [
            'id' => $o->id, 'employee' => $o->employee?->summary(), 'employee_id' => $o->employee_id, 'work_date' => $o->work_date?->toDateString(),
            'minutes' => $o->minutes, 'overtime_type' => $o->type ? ['id' => $o->type->id, 'code' => $o->type->code, 'name_display' => $o->type->translate('label')] : null,
            'overtime_type_id' => $o->overtime_type_id, 'source' => $o->source, 'status' => $o->status,
            'approved_at' => $o->approved_at?->toIso8601String(), 'label' => $o->work_date?->toDateString(),
        ];
    }
}
