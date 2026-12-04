<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Training\Models\TrainingProgram;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Catalogue des programmes de formation et compétences qu'ils développent (niveau visé). */
class TrainingProgramController extends CrudController
{
    protected function model(): string
    {
        return TrainingProgram::class;
    }

    protected function table(): string
    {
        return 'training_programs';
    }

    protected function viewPermission(): string
    {
        return 'training.view';
    }

    protected function managePermission(): string
    {
        return 'training.manage';
    }

    protected function i18nFields(): array
    {
        return ['title'];
    }

    protected function optionalI18nFields(): array
    {
        return ['description'];
    }

    protected function query(Request $request): Builder
    {
        return TrainingProgram::query()->withCount('sessions')->orderBy('code');
    }

    protected function inUse(Model $model): bool
    {
        return $model->sessions()->exists();
    }

    protected function rules(?Model $model): array
    {
        return I18nRules::for('description', required: false, max: 5000, sometimes: true) + [
            'domain_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'duration_hours' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:9999'],
            'is_certifying' => ['sometimes', 'boolean'],
            // Compétences développées : [{competency_id, target_level}] ou, depuis un formulaire simple, competency_id + target_level.
            'competencies' => ['sometimes', 'array', 'max:50'],
            'competencies.*.competency_id' => ['required', 'uuid', Rule::exists('competencies', 'id')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))],
            'competencies.*.target_level' => ['nullable', 'integer', 'between:1,5'],
            'competency_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('competencies', 'id')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))],
            'target_level' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ];
    }

    protected function saved(Model $model, array $data, bool $created): void
    {
        $links = $data['competencies'] ?? null;
        if ($links === null && ! empty($data['competency_id'])) {
            // Formulaire simple : ajoute (ou met à jour) une compétence sans retirer les autres.
            DB::table('training_program_competencies')->updateOrInsert(
                ['training_program_id' => $model->getKey(), 'competency_id' => $data['competency_id']],
                ['target_level' => $data['target_level'] ?? null]);

            return;
        }
        if ($links !== null) {
            DB::table('training_program_competencies')->where('training_program_id', $model->getKey())->delete();
            foreach (collect($links)->keyBy('competency_id') as $link) {
                DB::table('training_program_competencies')->insert(['training_program_id' => $model->getKey(),
                    'competency_id' => $link['competency_id'], 'target_level' => $link['target_level'] ?? null]);
            }
        }
    }

    /** @return list<array{competency_id: string, code: string, name_display: string, target_level: ?int}> */
    public static function competenciesOf(string $programId): array
    {
        $locale = app()->getLocale();

        return DB::table('training_program_competencies as l')->join('competencies as c', 'c.id', '=', 'l.competency_id')
            ->where('l.training_program_id', $programId)->orderBy('c.code')->get(['c.id', 'c.code', 'c.name', 'l.target_level'])
            ->map(function ($r) use ($locale) {
                $name = json_decode($r->name, true);

                return ['competency_id' => $r->id, 'code' => $r->code, 'name_display' => $name[$locale] ?? $name['fr'] ?? reset($name),
                    'target_level' => $r->target_level];
            })->all();
    }

    protected function present(Model $p): array
    {
        /** @var TrainingProgram $p */
        $competencies = self::competenciesOf($p->id);

        return ['id' => $p->id, 'code' => $p->code, 'title' => $p->title, 'title_display' => $p->translate('title'),
            'description' => $p->description, 'description_display' => $p->description ? $p->translate('description') : null,
            'domain_code' => $p->domain_code, 'duration_hours' => $p->duration_hours, 'is_certifying' => $p->is_certifying,
            'sessions_count' => $p->sessions_count ?? $p->sessions()->count(), 'competencies' => $competencies,
            'competencies_label' => implode(', ', array_map(fn ($c) => $c['code'].($c['target_level'] ? ' ('.$c['target_level'].')' : ''), $competencies))];
    }
}
