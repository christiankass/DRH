<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Personne physique (identité partagée entre institutions, §3.4). */
class Person extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'people';

    protected $fillable = ['last_name', 'middle_name', 'first_name', 'sex', 'birth_date', 'birth_place', 'nationality_code',
        'id_document_type_code', 'id_document_number', 'marital_status_code', 'created_by_organization_id'];

    protected function casts(): array
    {
        return ['birth_date' => 'date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::creating(function (Person $person) {
            $person->created_by_organization_id ??= app(TenantContext::class)->organizationId();
        });
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([mb_strtoupper($this->last_name), $this->middle_name ? mb_strtoupper($this->middle_name) : null, $this->first_name])));
    }
}
