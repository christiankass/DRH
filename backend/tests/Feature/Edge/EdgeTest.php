<?php

namespace Tests\Feature\Edge;

use Illuminate\Support\Str;
use Tests\TestCase;

class EdgeTest extends TestCase
{
    private const PERMISSIONS = ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage', 'settings.manage',
        'attendance.view', 'attendance.manage', 'edge.manage', 'audit.view'];

    private string $insp;

    private string $token;

    private array $employee;

    private array $node;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('dsi@insp.test', [$this->insp], [$this->insp => self::PERMISSIONS], $this->mfaAttributes());
        $this->token = $this->login('dsi@insp.test');
        $this->employee = $this->make('employees', ['last_name' => 'Ilunga', 'sex' => 'F', 'hire_date' => '2024-01-01']);
        $site = $this->createSite($this->insp, 'KIN');
        $this->node = $this->make('edge-nodes', ['code' => 'EDGE-KIN', 'name' => 'Serveur Kinshasa', 'site_id' => $site]);
        $this->make('attendance-devices', ['code' => 'D1', 'site_id' => $site, 'capture_method' => 'rfid', 'edge_node_id' => $this->node['id']]);
        $this->make('device-enrollments', ['employee_id' => $this->employee['id'], 'external_user_ref' => '0042']);
        $this->key = $this->asToken($this->token)->postJson("/api/v1/edge-nodes/{$this->node['id']}/key")->assertOk()->json('data.key');
    }

    private function make(string $path, array $body): array
    {
        return $this->asToken($this->token)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function sync(array $body, ?string $key = null)
    {
        return $this->withToken($key ?? $this->key)->postJson('/api/v1/edge/sync', $body);
    }

    private function event(string $type, string $at, array $extra = []): array
    {
        return array_merge(['id' => (string) Str::uuid7(), 'device_code' => 'D1', 'external_user_ref' => '0042', 'event_type' => $type,
            'capture_method' => 'rfid', 'occurred_at' => $at], $extra);
    }

    public function test_a_new_server_is_provisioning_and_its_key_is_shown_once(): void
    {
        $this->assertSame('provisioning', $this->node['status']);
        $this->assertStringStartsWith('edge_', $this->key);
        // Seule l'empreinte est conservée, et elle n'est jamais renvoyée.
        $this->assertArrayNotHasKey('auth_key_fingerprint', $this->asToken($this->token)->getJson("/api/v1/edge-nodes/{$this->node['id']}")->json('data'));
        $this->assertSame(hash('sha256', $this->key), $this->owner()->table('edge_nodes')->where('id', $this->node['id'])->value('auth_key_fingerprint'));
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $this->node['id'])->where('action', 'security')->exists());

        $this->withToken('edge_inconnue')->getJson('/api/v1/edge/config')->assertStatus(401)->assertJsonPath('error.code', 'edge_unauthenticated');
        $config = $this->withToken($this->key)->getJson('/api/v1/edge/config')->assertOk()->json('data');
        $this->assertSame('D1', $config['devices'][0]['code']);
        $this->assertSame('0042', $config['enrollments'][0]['external_user_ref']);

        // Nouvelle clé : l'ancienne ne fonctionne plus.
        $this->asToken($this->token)->postJson("/api/v1/edge-nodes/{$this->node['id']}/key")->assertOk();
        $this->withToken($this->key)->getJson('/api/v1/edge/config')->assertStatus(401);
    }

    public function test_sync_is_idempotent_and_feeds_attendance(): void
    {
        $batch = (string) Str::uuid7();
        $in = $this->event('check_in', '2026-11-02T08:00:00+01:00');
        $body = ['batch_id' => $batch, 'covers_until' => '2026-11-02T18:00:00+01:00', 'software_version' => '1.0.0', 'events' => [
            $in, $this->event('check_out', '2026-11-02T16:00:00+01:00'),
            $this->event('check_in', '2099-01-01T08:00:00+01:00'), ['id' => 'pas-un-uuid'],
            $this->event('check_in', '2026-11-02T08:00:00+01:00', ['device_code' => 'INCONNU']),
        ]];
        $ack = $this->sync($body)->assertOk()->json('data');
        $this->assertSame(['partially_rejected', false, 2, 0, 3], [$ack['status'], $ack['replay'], $ack['accepted'], $ack['duplicates'], $ack['rejected']]);
        $this->assertSame(['invalid_time', 'invalid_id', 'unknown_device'], array_column($ack['errors'], 'reason'));
        // Même lot renvoyé (coupure réseau) : même accusé, rien de doublé.
        $this->sync($body)->assertOk()->assertJsonPath('data.replay', true)->assertJsonPath('data.accepted', 2);
        // Pointage déjà reçu dans un autre lot : compté comme doublon.
        $this->sync(['batch_id' => (string) Str::uuid7(), 'events' => [$in]])->assertOk()
            ->assertJsonPath('data.status', 'acknowledged')->assertJsonPath('data.accepted', 0)->assertJsonPath('data.duplicates', 1);

        $events = $this->asToken($this->token)->getJson("/api/v1/attendance-events?employee_id={$this->employee['id']}")->assertOk()->json('data');
        $this->assertCount(2, $events);
        $this->assertSame(['valid', 'valid'], array_column($events, 'validation_status'));

        $node = $this->asToken($this->token)->getJson("/api/v1/edge-nodes/{$this->node['id']}")->assertOk()->json('data');
        $this->assertSame(['active', '1.0.0'], [$node['status'], $node['software_version']]);
        $this->assertSame('2026-11-02T17:00:00+00:00', $node['last_synced_until']);
        $this->assertCount(2, $node['recent_batches']);
        $batches = $this->asToken($this->token)->getJson("/api/v1/sync-batches?edge_node_id={$this->node['id']}&status=partially_rejected")->assertOk()->json('data');
        $this->assertSame($batch, $batches[0]['id']);
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $batch)->where('source', 'edge')->where('action', 'sync')->exists());

        // Serveur désactivé : synchronisation refusée.
        $this->asToken($this->token)->patchJson("/api/v1/edge-nodes/{$this->node['id']}", ['status' => 'disabled'])->assertOk();
        $this->sync(['batch_id' => (string) Str::uuid7(), 'events' => []])->assertStatus(403)->assertJsonPath('error.code', 'edge_disabled');
    }

    public function test_audit_log_is_scoped_filtered_and_its_consultation_traced(): void
    {
        $logs = $this->asToken($this->token)->getJson('/api/v1/audit-logs?action=security')->assertOk()->json('data');
        $this->assertSame('edge_nodes', $logs[0]['entity_type']);
        $this->assertSame('dsi@insp.test', $logs[0]['user']['email']);
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_type', 'audit_logs')->where('action', 'view')->exists());

        // Une autre institution ne voit pas ce journal ; un agent sans droit est refusé.
        $other = $this->createOrganization('CNTS');
        $this->createUser('dsi@cnts.test', [$other], [$other => ['audit.view']], $this->mfaAttributes());
        $this->assertSame([], collect($this->asToken($this->login('dsi@cnts.test'))->getJson('/api/v1/audit-logs')->assertOk()->json('data'))
            ->where('entity_type', 'edge_nodes')->values()->all());
        $this->createUser('agent@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $this->asToken($this->login('agent@insp.test'))->getJson('/api/v1/audit-logs')->assertForbidden();
    }
}
