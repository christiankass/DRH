<?php

namespace App\Modules\Organization\Services;

use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lecture et écriture des paramètres versionnés de l'institution (organization_settings).
 * Le catalogue ci-dessous liste les paramètres connus de l'application ; leurs valeurs viennent
 * des services RH, financiers et juridiques (décisions D-*). Les valeurs tirées des textes officiels
 * de la RDC se chargent à la demande (RdcDefaults), avec leur source.
 */
class Settings
{
    /** @var array<string, array{type: string, module: string}> */
    public const KNOWN = [
        'retirement.age_limit' => ['type' => 'integer', 'module' => 'M15'],
        'retirement.max_service_years' => ['type' => 'integer', 'module' => 'M15'],
        'retirement.notice_months' => ['type' => 'integer', 'module' => 'M15'],
        'attendance.late_tolerance_minutes' => ['type' => 'integer', 'module' => 'M07'],
        'attendance.default_start_time' => ['type' => 'time', 'module' => 'M07'],
        'attendance.default_end_time' => ['type' => 'time', 'module' => 'M07'],
        'attendance.duplicate_window_seconds' => ['type' => 'integer', 'module' => 'M07'],
        'attendance.web_check_in' => ['type' => 'boolean', 'module' => 'M07'],
        'leave.count_saturday' => ['type' => 'boolean', 'module' => 'M08'],
        'leave.max_carry_over_days' => ['type' => 'decimal', 'module' => 'M08'],
        'payroll.variation_alert_percent' => ['type' => 'decimal', 'module' => 'M09'],
        'payroll.payment_day' => ['type' => 'integer', 'module' => 'M09'],
        'payroll.approval_levels' => ['type' => 'integer', 'module' => 'M09'],
        'contracts.expiry_warning_days' => ['type' => 'integer', 'module' => 'M05'],
        'documents.default_language' => ['type' => 'locale', 'module' => 'M16'],
        'performance.rating_scale_max' => ['type' => 'decimal', 'module' => 'M12'],
        'missions.default_per_diem_currency' => ['type' => 'string', 'module' => 'M13'],
    ];

    public function __construct(private readonly TenantContext $tenant) {}

    /** Valeur en vigueur à une date (null si non paramétrée). */
    public function get(string $key, mixed $default = null, ?string $date = null): mixed
    {
        $date ??= now()->toDateString();
        $value = DB::table('organization_settings')->where('organization_id', $this->tenant->organizationId())
            ->where('key', $key)->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderByDesc('valid_from')->value('value');

        return $value === null ? $default : (json_decode($value, true) ?? $default);
    }

    /** Nouvelle valeur à partir d'une date : la précédente est close la veille. Null = paramètre retiré. */
    public function set(string $key, mixed $value, string $validFrom, ?string $description = null): void
    {
        $org = $this->tenant->organizationId();
        $from = CarbonImmutable::parse($validFrom);
        DB::transaction(function () use ($org, $key, $value, $from, $description) {
            DB::table('organization_settings')->where('organization_id', $org)->where('key', $key)
                ->where('valid_from', '>=', $from->toDateString())->delete();
            DB::table('organization_settings')->where('organization_id', $org)->where('key', $key)
                ->whereNull('valid_to')->update(['valid_to' => $from->subDay()->toDateString(), 'updated_at' => now()]);
            if ($value !== null) {
                DB::table('organization_settings')->insert([
                    'id' => (string) Str::uuid7(), 'organization_id' => $org, 'key' => $key,
                    'value' => json_encode($value), 'valid_from' => $from->toDateString(),
                    'description' => $description, 'updated_by' => $this->tenant->userId(),
                ]);
            }
        });
    }
}
