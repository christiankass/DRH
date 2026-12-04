<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Candidat (identité dans people, réutilisée à l'engagement). */
class Candidate extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    protected $table = 'candidates';

    protected $fillable = ['person_id', 'email', 'phone', 'highest_degree', 'years_of_experience', 'cv_document_id', 'consent_given_at'];

    protected function casts(): array
    {
        return ['consent_given_at' => 'datetime', 'years_of_experience' => 'float'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'candidate_id');
    }
}
