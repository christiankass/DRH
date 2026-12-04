<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\PublicHoliday;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Jours fériés : calendrier national (lecture seule) et jours propres à l'institution. Aucune date n'est pré-remplie. */
class PublicHolidayController extends CrudController
{
    protected function model(): string
    {
        return PublicHoliday::class;
    }

    protected function table(): string
    {
        return 'public_holidays';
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

    protected function query(Request $request): Builder
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);

        return PublicHoliday::query()->with('province')
            ->when($request->query('year'), fn ($q, $y) => $q->whereYear('holiday_date', (int) $y))->orderByDesc('holiday_date');
    }

    protected function editable(Model $model): bool
    {
        /** @var PublicHoliday $model */
        return ! $model->isNational();
    }

    protected function rules(?Model $model): array
    {
        $unique = Rule::unique('public_holidays', 'holiday_date')->where('organization_id', $this->tenant()->organizationId())->ignore($model?->getKey());

        return [
            'holiday_date' => [$model ? 'sometimes' : 'required', 'date', $unique],
            'province_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('provinces', 'id')],
        ];
    }

    protected function present(Model $h): array
    {
        /** @var PublicHoliday $h */
        return [
            'id' => $h->id, 'holiday_date' => $h->holiday_date?->toDateString(), 'name' => $h->name, 'name_display' => $h->translate('name'),
            'province' => self::ref($h->province), 'province_id' => $h->province_id, 'is_national' => $h->isNational(), 'editable' => ! $h->isNational(),
        ];
    }
}
