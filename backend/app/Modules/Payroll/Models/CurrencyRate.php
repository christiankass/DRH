<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Taux de change retenus par l'institution (D-PAIE-4). */
class CurrencyRate extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    protected $table = 'currency_rates';

    protected $fillable = ['base_currency', 'quote_currency', 'rate', 'rate_date', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['rate' => 'float', 'rate_date' => 'date:Y-m-d'];
    }
}
