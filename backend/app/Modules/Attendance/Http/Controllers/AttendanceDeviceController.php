<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\AttendanceDevice;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Terminaux de pointage. Le terminal vérifie l'empreinte ou le visage : aucun gabarit biométrique n'est transmis ni stocké (D-BIO-1). */
class AttendanceDeviceController extends CrudController
{
    protected function model(): string
    {
        return AttendanceDevice::class;
    }

    protected function table(): string
    {
        return 'attendance_devices';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function rules(?Model $model): array
    {
        return [
            'site_id' => [$model ? 'sometimes' : 'required', 'uuid', $this->existsInOrg('sites', true)],
            'edge_node_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('edge_nodes')],
            'vendor' => ['sometimes', 'nullable', 'string', 'max:60'],
            'model' => ['sometimes', 'nullable', 'string', 'max:60'],
            'serial_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'capture_method' => [$model ? 'sometimes' : 'required', Rule::in(AttendanceDevice::METHODS)],
            'protocol' => ['sometimes', 'nullable', 'string', 'max:30'],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
            'status' => ['sometimes', Rule::in(AttendanceDevice::STATUSES)],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('attendance_events')->where('attendance_device_id', $model->getKey())->exists();
    }

    protected function present(Model $d): array
    {
        /** @var AttendanceDevice $d */
        return [
            'id' => $d->id, 'code' => $d->code, 'site' => self::ref($d->site), 'site_id' => $d->site_id, 'edge_node_id' => $d->edge_node_id,
            'vendor' => $d->vendor, 'model' => $d->model, 'serial_number' => $d->serial_number, 'capture_method' => $d->capture_method,
            'protocol' => $d->protocol, 'timezone' => $d->timezone, 'status' => $d->status, 'last_event_at' => AttendanceEngine::local($d->last_event_at),
        ];
    }
}
