<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Sites (siège, représentations provinciales, laboratoires...) de l'institution active. */
class SiteController extends StructureCrudController
{
    public const TYPES = ['head_office', 'provincial_office', 'office', 'laboratory', 'hospital', 'emergency_center', 'warehouse', 'other'];

    protected function model(): string
    {
        return Site::class;
    }

    protected function table(): string
    {
        return 'sites';
    }

    protected function query(Request $request): Builder
    {
        return Site::query()
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return [
            'site_type' => ['sometimes', Rule::in(self::TYPES)],
            'province_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('provinces', 'id')],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'timezone' => ['sometimes', 'nullable', 'timezone:all'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('departments')->where('site_id', $model->getKey())->whereNull('deleted_at')->exists()
            || DB::table('employee_assignments')->where('site_id', $model->getKey())->exists();
    }

    protected function present(Model $site): array
    {
        /** @var Site $site */
        return [
            'id' => $site->id,
            'code' => $site->code,
            'name' => $site->name,
            'name_display' => $site->translate('name'),
            'site_type' => $site->site_type,
            'province_id' => $site->province_id,
            'address' => $site->address,
            'city' => $site->city,
            'timezone' => $site->timezone,
            'latitude' => $site->latitude === null ? null : (float) $site->latitude,
            'longitude' => $site->longitude === null ? null : (float) $site->longitude,
            'is_active' => $site->is_active,
        ];
    }
}
