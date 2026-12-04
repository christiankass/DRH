<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\DeviceEnrollment;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Enrôlements : identifiant de l'agent dans les terminaux (numéro d'enrôlement, badge). Aucune donnée biométrique. */
class DeviceEnrollmentController extends CrudController
{
    protected function model(): string
    {
        return DeviceEnrollment::class;
    }

    protected function table(): string
    {
        return 'employee_device_enrollments';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'attendance_device_id' => ['nullable', 'uuid']]);

        return DeviceEnrollment::query()->with(['employee.person', 'device'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('attendance_device_id'), fn ($q, $id) => $q->where('attendance_device_id', $id))
            ->when(! $request->boolean('include_revoked'), fn ($q) => $q->whereNull('revoked_at'))
            ->orderByDesc('enrolled_at');
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'attendance_device_id' => [$model ? 'prohibited' : 'nullable', 'uuid', $this->existsInOrg('attendance_devices')],
            'external_user_ref' => [$model ? 'prohibited' : 'required', 'string', 'max:60'],
            'revoked' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model) {
            $taken = DeviceEnrollment::query()->whereNull('revoked_at')->where('external_user_ref', $data['external_user_ref'])
                ->where(fn ($q) => isset($data['attendance_device_id']) ? $q->where('attendance_device_id', $data['attendance_device_id']) : $q->whereNull('attendance_device_id'))
                ->exists();
            if ($taken) {
                throw ApiException::make('validation_failed', 422, ['external_user_ref' => [__('api.errors.duplicate_code')]]);
            }
        }
        if (array_key_exists('revoked', $data)) {
            $data['revoked_at'] = $data['revoked'] ? ($model?->revoked_at ?? now()) : null;
            unset($data['revoked']);
        }

        return $data;
    }

    protected function present(Model $e): array
    {
        /** @var DeviceEnrollment $e */
        $e->loadMissing(['employee.person', 'device']);

        return [
            'id' => $e->id, 'employee' => $e->employee?->summary(), 'employee_id' => $e->employee_id, 'attendance_device' => self::ref($e->device),
            'attendance_device_id' => $e->attendance_device_id, 'external_user_ref' => $e->external_user_ref,
            'enrolled_at' => $e->enrolled_at?->toIso8601String(), 'revoked_at' => $e->revoked_at?->toIso8601String(), 'revoked' => $e->revoked_at !== null,
            'label' => $e->external_user_ref,
        ];
    }
}
