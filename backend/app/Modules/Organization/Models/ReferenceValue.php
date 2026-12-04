<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\SharedWithNational;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Listes de valeurs paramétrables (situations administratives, pièces d'identité, situations
 * matrimoniales, types de sanction...) : nationales (organization_id NULL) ou propres à l'institution.
 */
class ReferenceValue extends Model
{
    use HasTranslations, HasUuids, SharedWithNational;

    /** Domaines utilisés par l'application (d'autres peuvent être ajoutés sans code). */
    public const DOMAINS = ['administrative_situation', 'id_document_type', 'marital_status', 'relationship',
        'sanction_type', 'award_type', 'exit_reason', 'mission_expense_type', 'training_domain', 'benefit_type',
        'absence_reason', 'overtime_type'];

    protected $fillable = ['organization_id', 'domain', 'code', 'label', 'sort_order', 'is_active', 'metadata'];

    protected function casts(): array
    {
        return ['label' => I18nText::class, 'is_active' => 'boolean', 'sort_order' => 'integer', 'metadata' => 'array'];
    }
}
