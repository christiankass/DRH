<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\ReferenceValue;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Dossier agent : relation d'une personne avec l'institution (RG002, RG003). */
class Employee extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes;

    public const STATUSES = ['pre_hire', 'active', 'suspended', 'exited'];

    protected $fillable = ['person_id', 'employee_number', 'administrative_number', 'service_card_number', 'hire_date',
        'seniority_date', 'lifecycle_status', 'administrative_situation_id', 'preferred_locale', 'photo_document_id',
        'exited_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['hire_date' => 'date:Y-m-d', 'seniority_date' => 'date:Y-m-d', 'exited_at' => 'date:Y-m-d'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(EmployeeContact::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(EmployeeStatusHistory::class)->orderByDesc('start_date');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function situation(): BelongsTo
    {
        return $this->belongsTo(ReferenceValue::class, 'administrative_situation_id');
    }

    /** Résumé {id, matricule, nom} utilisé par les autres modules. */
    public function summary(): array
    {
        return ['id' => $this->id, 'employee_number' => $this->employee_number, 'full_name' => $this->person?->fullName()];
    }
}
