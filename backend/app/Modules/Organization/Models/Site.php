<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Implantation géographique d'une institution (siège, représentation provinciale...). */
class Site extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, SoftDeletes;

    protected $fillable = ['province_id', 'code', 'name', 'site_type', 'address', 'city', 'timezone', 'latitude', 'longitude', 'is_active'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'is_active' => 'boolean'];
    }
}
