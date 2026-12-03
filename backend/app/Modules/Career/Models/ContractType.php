<?php

namespace App\Modules\Career\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Type d'engagement ou statut (statutaire, contractuel, consultant...). */
class ContractType extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    protected $table = 'contract_types';

    protected $fillable = ['code', 'name', 'has_end_date', 'is_statutory'];

    protected function casts(): array
    {
        return ['has_end_date' => 'boolean', 'is_statutory' => 'boolean', 'name' => I18nText::class];
    }
}
