<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Training\Models\EmployeeCertification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Certifications, diplômes professionnels et attestations ; alertes avant expiration. */
class EmployeeCertificationController extends CrudController
{
    protected function model(): string
    {
        return EmployeeCertification::class;
    }

    protected function table(): string
    {
        return 'employee_certifications';
    }

    protected function viewPermission(): string
    {
        return 'training.view';
    }

    protected function managePermission(): string
    {
        return 'training.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'expiring' => ['nullable', 'boolean'], 'days' => ['nullable', 'integer', 'between:1,3650']]);
        $days = (int) $request->query('days', 90);

        return EmployeeCertification::query()->with('employee.person')
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->boolean('expiring'), fn ($q) => $q->whereNotNull('expires_on')
                ->where('expires_on', '<=', now()->addDays($days)->toDateString())->orderBy('expires_on'))
            ->orderByDesc('issued_on');
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'name' => [$model ? 'sometimes' : 'required', 'string', 'max:255'],
            'issuer' => ['sometimes', 'nullable', 'string', 'max:200'],
            'certificate_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'expires_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:issued_on'],
            'document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents', true)],
        ];
    }

    protected function present(Model $c): array
    {
        /** @var EmployeeCertification $c */
        $expired = $c->expires_on && $c->expires_on->isPast();

        return ['id' => $c->id, 'employee_id' => $c->employee_id, 'employee' => $c->employee?->summary(), 'name' => $c->name,
            'issuer' => $c->issuer, 'certificate_number' => $c->certificate_number, 'issued_on' => $c->issued_on?->toDateString(),
            'expires_on' => $c->expires_on?->toDateString(), 'document_id' => $c->document_id, 'employee_training_id' => $c->employee_training_id,
            'status' => $c->expires_on ? ($expired ? 'expired' : ($c->expires_on->lte(now()->addDays(90)) ? 'expiring' : 'valid')) : 'valid'];
    }
}
