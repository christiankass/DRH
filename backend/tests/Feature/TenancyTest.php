<?php

namespace Tests\Feature;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Site;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Isolation multi-organisations (RG014, critères T01-T02). */
class TenancyTest extends TestCase
{
    private string $insp;

    private string $cousp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->cousp = $this->createOrganization('COUSP');
        $this->createSite($this->insp, 'KIN');
        $this->createSite($this->insp, 'LUB');
        $this->createSite($this->cousp, 'GOMA');
    }

    public function test_default_institution_is_used_without_header(): void
    {
        $this->createUser('rh@insp.test', [$this->insp, $this->cousp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.organization.id', $this->insp)
            ->assertJsonCount(2, 'data.organizations')
            ->assertJsonPath('data.permissions', ['organizations.view']);
    }

    public function test_member_can_switch_institution_and_permissions_follow(): void
    {
        $this->createUser('rh@insp.test', [$this->insp, $this->cousp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token, $this->cousp)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.organization.id', $this->cousp)
            ->assertJsonPath('data.permissions', []);
    }

    public function test_foreign_institution_is_refused(): void
    {
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token, $this->cousp)->getJson('/api/v1/sites')
            ->assertStatus(403)->assertJsonPath('error.code', 'organization_forbidden');
        $this->asToken($token, 'pas-un-uuid')->getJson('/api/v1/sites')
            ->assertStatus(403)->assertJsonPath('error.code', 'organization_forbidden');
    }

    public function test_lists_only_contain_the_active_institution(): void
    {
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');

        $response = $this->asToken($token)->getJson('/api/v1/sites')->assertOk();
        $this->assertSame(['KIN', 'LUB'], array_column($response->json('data'), 'code'));
        $this->assertSame(2, $response->json('meta.total'));
    }

    public function test_other_institution_detail_is_not_found(): void
    {
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token)->getJson("/api/v1/organizations/{$this->insp}")
            ->assertOk()->assertJsonPath('data.code', 'INSP');
        $this->asToken($token)->getJson("/api/v1/organizations/{$this->cousp}")
            ->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    public function test_permission_is_required(): void
    {
        $this->createUser('agent@insp.test', [$this->insp]);
        $token = $this->login('agent@insp.test');

        $this->asToken($token)->getJson('/api/v1/sites')
            ->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_database_blocks_other_institutions_even_without_the_eloquent_scope(): void
    {
        $tenant = app(TenantContext::class);
        $tenant->setOrganization($this->insp);

        // La portée Eloquent est retirée : seule la RLS PostgreSQL protège encore.
        $codes = Site::withoutGlobalScopes()->orderBy('code')->pluck('code')->all();
        $this->assertSame(['KIN', 'LUB'], $codes);
        $this->assertSame(0, DB::table('sites')->where('organization_id', $this->cousp)->count());

        // Écrire dans une autre institution est refusé par la base.
        $this->expectExceptionMessageMatches('/row-level security/');
        DB::table('sites')->insert([
            'organization_id' => $this->cousp, 'code' => 'X', 'name' => json_encode(['fr' => 'X']),
        ]);
    }

    public function test_without_context_nothing_is_visible(): void
    {
        app(TenantContext::class)->reset();
        $this->assertSame(0, DB::table('sites')->count());
        $this->assertSame(0, Site::count());
    }

    public function test_context_is_cleared_after_each_request(): void
    {
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view']]);
        $token = $this->login('rh@insp.test');
        $this->asToken($token)->getJson('/api/v1/sites')->assertOk();

        $this->assertSame('', DB::selectOne("select current_setting('app.organization_ids', true) as v")->v ?? '');
        $this->assertSame('', DB::selectOne("select current_setting('app.user_id', true) as v")->v ?? '');
    }

    public function test_platform_admin_needs_a_justification_and_is_audited(): void
    {
        $adminId = $this->createUser('admin@sigrh.test', [], attributes: ['is_platform_admin' => true]);
        $token = $this->login('admin@sigrh.test');

        $this->asToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.organization', null);

        $this->asToken($token, $this->cousp)->getJson('/api/v1/sites')
            ->assertStatus(403)->assertJsonPath('error.code', 'justification_required');

        $this->asToken($token, $this->cousp)
            ->withHeader('X-Access-Justification', 'Contrôle de cohérence des effectifs')
            ->getJson('/api/v1/sites')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'GOMA');

        $audit = $this->owner()->table('audit_logs')->where('action', 'cross_org_access')->first();
        $this->assertNotNull($audit);
        $this->assertSame($this->cousp, $audit->organization_id);
        $this->assertSame($adminId, $audit->user_id);
        $this->assertSame('Contrôle de cohérence des effectifs', $audit->justification);
    }

    public function test_the_application_role_cannot_bypass_rls(): void
    {
        $row = DB::selectOne('select rolbypassrls, rolsuper from pg_roles where rolname = current_user');
        $this->assertFalse($row->rolbypassrls);
        $this->assertFalse($row->rolsuper);
    }
}
