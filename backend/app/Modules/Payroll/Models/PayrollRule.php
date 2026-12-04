<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Règle de calcul versionnée d'une rubrique (RG011) : une version validée n'est jamais modifiée. */
class PayrollRule extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    public const METHODS = ['fixed_amount', 'percentage', 'grid_lookup', 'bracket_scale', 'per_unit', 'formula', 'manual_input'];

    public const ROUNDING = ['half_up', 'half_even', 'up', 'down'];

    protected $table = 'payroll_rules';

    protected $fillable = ['payroll_component_id', 'version', 'calculation_method', 'parameters', 'conditions', 'base_component_codes', 'calculation_sequence', 'rounding_mode', 'valid_from', 'valid_to', 'legal_reference', 'status', 'created_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'conditions' => 'array', 'valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'approved_at' => 'datetime', 'version' => 'integer', 'calculation_sequence' => 'integer'];
    }

    /** Colonne text[] : lue et écrite comme une liste de codes. */
    protected function baseComponentCodes(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? [] : array_values(array_filter(str_getcsv(trim($value, '{}')), fn ($c) => $c !== '')),
            set: fn (?array $value) => $value ? '{'.implode(',', array_map(fn ($c) => '"'.str_replace('"', '', $c).'"', $value)).'}' : null,
        );
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(PayrollComponent::class, 'payroll_component_id');
    }
}
