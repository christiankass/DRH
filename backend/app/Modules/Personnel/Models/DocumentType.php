<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\SharedWithNational;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Type de pièce (national si organization_id est NULL). */
class DocumentType extends Model
{
    use HasTranslations, HasUuids, SharedWithNational;

    public const CATEGORIES = ['identity', 'education', 'contract', 'decision', 'payroll', 'mission', 'attendance', 'discipline', 'training', 'recruitment', 'other'];

    public const CONFIDENTIALITY = ['public', 'internal', 'confidential', 'restricted'];

    protected $fillable = ['organization_id', 'code', 'name', 'category', 'is_required_for_employee', 'has_expiry', 'confidentiality', 'retention_years'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'is_required_for_employee' => 'boolean', 'has_expiry' => 'boolean', 'retention_years' => 'integer'];
    }
}
