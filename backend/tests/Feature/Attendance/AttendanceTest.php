<?php

namespace Tests\Feature\Attendance;

use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private const PERMISSIONS = ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage', 'settings.manage',
        'attendance.view', 'attendance.manage', 'attendance.adjust'];

    private string $insp;

    private string $token;

    private array $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => self::PERMISSIONS]);
        $this->token = $this->login('rh@insp.test');
        $this->employee = $this->make('employees', ['last_name' => 'Ilunga', 'sex' => 'F', 'hire_date' => '2024-01-01']);
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->token)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    /** Horaire de journée du lundi au vendredi, 08:00-16:00 avec une heure de pause, tolérance 10 min. */
    private function daySchedule(): array
    {
        $pattern = ['pattern_mon' => 'JOUR', 'pattern_tue' => 'JOUR', 'pattern_wed' => 'JOUR', 'pattern_thu' => 'JOUR', 'pattern_fri' => 'JOUR'];
        $schedule = $this->make('work-schedules', ['code' => 'STD', 'name' => ['fr' => 'Journée'], 'schedule_type' => 'standard',
            'late_tolerance_minutes' => 10, 'valid_from' => '2024-01-01'] + $pattern);
        $shift = $this->make('work-shifts', ['work_schedule_id' => $schedule['id'], 'code' => 'jour', 'name' => ['fr' => 'Jour'],
            'start_time' => '08:00', 'end_time' => '16:00', 'break_minutes' => 60]);
        $this->assertSame(['JOUR', 480, false], [$shift['code'], $shift['duration_minutes'], $shift['crosses_midnight']]);
        $this->make('employee-schedules', ['employee_id' => $this->employee['id'], 'work_schedule_id' => $schedule['id'], 'start_date' => '2026-01-01']);

        return $schedule;
    }

    private function manual(string $type, string $at): array
    {
        return $this->make('attendance-events', ['employee_id' => $this->employee['id'], 'event_type' => $type, 'occurred_at' => $at,
            'justification' => 'Pointeuse en panne']);
    }

    private function day(string $date): array
    {
        return collect($this->asToken($this->token)->getJson("/api/v1/attendance-summaries?employee_id={$this->employee['id']}&from={$date}&to={$date}")
            ->assertOk()->json('data'))->first() ?? [];
    }

    public function test_daily_consolidation_from_schedule_events_and_holidays(): void
    {
        $this->daySchedule();
        $this->make('public-holidays', ['holiday_date' => '2026-11-05', 'name' => ['fr' => 'Jour férié de test']]);
        $this->manual('check_in', '2026-11-02T08:20:00+01:00');
        $this->manual('check_out', '2026-11-02T17:30:00+01:00');
        $this->manual('check_in', '2026-11-04T08:05:00+01:00');

        $this->asToken($this->token)->postJson('/api/v1/attendance-summaries/consolidate', ['from' => '2026-11-02', 'to' => '2026-11-08'])
            ->assertOk()->assertJsonPath('data.days', 7);

        $monday = $this->day('2026-11-02');
        $this->assertSame(['late', 420, 550, 20, 130], [$monday['day_status'], $monday['scheduled_minutes'], $monday['worked_minutes'],
            $monday['late_minutes'], $monday['overtime_minutes']]);
        $this->assertSame('absent', $this->day('2026-11-03')['day_status']);
        $this->assertSame('incomplete', $this->day('2026-11-04')['day_status']);
        $this->assertSame('holiday', $this->day('2026-11-05')['day_status']);
        $this->assertSame('absent', $this->day('2026-11-06')['day_status']);
        $this->assertSame('rest_day', $this->day('2026-11-07')['day_status']);

        // Heures supplémentaires calculées, en attente de validation avant la paie.
        $overtime = $this->asToken($this->token)->getJson("/api/v1/overtime-records?employee_id={$this->employee['id']}")->assertOk()->json('data');
        $this->assertSame([130, 'computed', 'pending'], [$overtime[0]['minutes'], $overtime[0]['source'], $overtime[0]['status']]);
        $this->asToken($this->token)->postJson("/api/v1/overtime-records/{$overtime[0]['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        $this->asToken($this->token)->getJson('/api/v1/attendance-summaries/monthly?month=2026-11')->assertOk()
            ->assertJsonPath('data.0.days_absent', 2)->assertJsonPath('data.0.days_late', 1);
    }

    public function test_raw_events_are_immutable_and_adjustments_need_another_approver(): void
    {
        $this->daySchedule();
        $this->asToken($this->token)->postJson('/api/v1/attendance-events', ['employee_id' => $this->employee['id'], 'event_type' => 'check_in',
            'occurred_at' => '2026-11-04T08:05:00+01:00'])->assertStatus(422)->assertJsonValidationErrorFor('justification', 'error.errors');
        $event = $this->manual('check_in', '2026-11-04T08:05:00+01:00');
        $this->assertSame(['manual', 'valid'], [$event['capture_method'], $event['validation_status']]);
        $this->asToken($this->token)->patchJson("/api/v1/attendance-events/{$event['id']}", ['event_type' => 'check_out'])->assertStatus(405);
        $this->asToken($this->token)->deleteJson("/api/v1/attendance-events/{$event['id']}")->assertStatus(405);

        $adjustment = $this->make('attendance-adjustments', ['employee_id' => $this->employee['id'], 'adjustment_type' => 'add_event',
            'work_date' => '2026-11-04', 'corrected_occurred_at' => '2026-11-04T16:00:00+01:00', 'corrected_event_type' => 'check_out',
            'reason' => 'Oubli de pointage à la sortie']);
        $this->asToken($this->token)->postJson("/api/v1/attendance-adjustments/{$adjustment['id']}/approve")
            ->assertStatus(403)->assertJsonPath('error.code', 'same_requester');

        $this->createUser('chef@insp.test', [$this->insp], [$this->insp => self::PERMISSIONS]);
        $chef = $this->login('chef@insp.test');
        $this->asToken($chef)->postJson("/api/v1/attendance-adjustments/{$adjustment['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $wednesday = $this->day('2026-11-04');
        $this->assertSame(['present', 0], [$wednesday['day_status'], $wednesday['late_minutes']]);

        // Une correction de changement d'heure s'applique sans toucher au pointage brut.
        $change = $this->make('attendance-adjustments', ['employee_id' => $this->employee['id'], 'adjustment_type' => 'change_time',
            'attendance_event_id' => $event['id'], 'corrected_occurred_at' => '2026-11-04T08:30:00+01:00', 'reason' => 'Heure réelle d\'arrivée']);
        $this->assertSame('2026-11-04', $change['work_date']);
        $this->asToken($chef)->postJson("/api/v1/attendance-adjustments/{$change['id']}/approve")->assertOk();
        $this->assertSame(['late', 30], [$this->day('2026-11-04')['day_status'], $this->day('2026-11-04')['late_minutes']]);
        $this->asToken($this->token)->getJson("/api/v1/attendance-events/{$event['id']}")->assertJsonPath('data.occurred_at', '2026-11-04T08:05:00+01:00');

        // Heure saisie sans fuseau (formulaire) : heure de l'institution ; correction demandée depuis le pointage.
        $local = $this->manual('check_in', '2026-11-05T07:50');
        $this->assertSame('2026-11-05T07:50:00+01:00', $local['occurred_at']);
        $this->asToken($this->token)->postJson("/api/v1/attendance-events/{$local['id']}/adjust", ['adjustment_type' => 'void_event', 'reason' => 'Badge prêté'])
            ->assertCreated()->assertJsonStructure(['data' => ['adjustment_id']]);
    }

    public function test_csv_import_is_idempotent_and_matches_enrolled_badges(): void
    {
        $site = $this->createSite($this->insp, 'KIN');
        $device = $this->make('attendance-devices', ['code' => 'D1', 'site_id' => $site, 'capture_method' => 'rfid']);
        $this->make('device-enrollments', ['employee_id' => $this->employee['id'], 'external_user_ref' => '0042']);
        $this->asToken($this->token)->postJson('/api/v1/device-enrollments', ['employee_id' => $this->employee['id'], 'external_user_ref' => '0042'])->assertStatus(422);
        $this->assertSame('D1', $device['code']);

        $number = $this->employee['employee_number'];
        $csv = "employee_number;external_user_ref;event_type;occurred_at\n;0042;check_in;2026-11-02 08:00\n{$number};;check_out;2026-11-02 16:00\n;;check_in;n'importe quoi\n;9999;check_in;2026-11-02 08:01\n";
        $upload = fn () => UploadedFile::fake()->createWithContent('pointages.csv', $csv);
        $this->asToken($this->token)->post('/api/v1/attendance-events/import', ['file' => $upload()], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.imported', 3)->assertJsonPath('data.duplicates', 0)->assertJsonCount(1, 'data.errors');
        $this->asToken($this->token)->post('/api/v1/attendance-events/import', ['file' => $upload()], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.imported', 0)->assertJsonPath('data.duplicates', 3);

        $events = $this->asToken($this->token)->getJson("/api/v1/attendance-events?employee_id={$this->employee['id']}")->assertOk()->json('data');
        $this->assertCount(2, $events);
        $this->assertSame(['valid', 'valid'], array_column($events, 'validation_status'));

        // Badge inconnu : en attente de rapprochement, rattaché une seule fois.
        $unmatched = $this->asToken($this->token)->getJson('/api/v1/attendance-events?validation_status=unmatched')->assertOk()->json('data');
        $this->assertCount(1, $unmatched);
        $this->asToken($this->token)->postJson("/api/v1/attendance-events/{$unmatched[0]['id']}/match", ['employee_id' => $this->employee['id']])
            ->assertOk()->assertJsonPath('data.employee_id', $this->employee['id']);
        $this->asToken($this->token)->postJson("/api/v1/attendance-events/{$unmatched[0]['id']}/match", ['employee_id' => $this->employee['id']])->assertStatus(409);
    }

    public function test_employee_portal_web_check_in_follows_the_institution_setting(): void
    {
        $userId = $this->createUser('agent@insp.test', [$this->insp]);
        $this->owner()->table('user_organizations')->where('user_id', $userId)->update(['employee_id' => $this->employee['id']]);
        $agent = $this->login('agent@insp.test');

        $this->asToken($agent)->postJson('/api/v1/me/attendance/check', ['event_type' => 'check_in'])
            ->assertStatus(403)->assertJsonPath('error.code', 'web_check_in_disabled');
        $this->asToken($this->token)->putJson('/api/v1/settings/attendance.web_check_in', ['value' => true, 'valid_from' => now()->subDay()->toDateString()])->assertOk();
        $this->asToken($agent)->postJson('/api/v1/me/attendance/check', ['event_type' => 'check_in'])->assertCreated()
            ->assertJsonPath('data.capture_method', 'web');

        $this->asToken($agent)->postJson('/api/v1/me/attendance/adjustments', ['adjustment_type' => 'excuse', 'work_date' => '2026-11-03',
            'reason' => 'Rendez-vous médical'])->assertCreated()->assertJsonPath('data.status', 'requested');
        $mine = $this->asToken($agent)->getJson('/api/v1/me/attendance')->assertOk();
        $mine->assertJsonPath('data.web_check_in', true)->assertJsonCount(1, 'data.events')->assertJsonCount(1, 'data.adjustments');
        // Sans permission, l'agent ne voit pas les présences des autres.
        $this->asToken($agent)->getJson('/api/v1/attendance-events')->assertForbidden();
    }
}
