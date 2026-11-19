<?php

namespace Tests\Unit;

use App\Modules\Identity\Permissions;
use PHPUnit\Framework\TestCase;

class PermissionCatalogTest extends TestCase
{
    public function test_every_permission_has_both_labels_and_a_module(): void
    {
        foreach (Permissions::catalog() as $code => [$module, $fr, $en]) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $code);
            $this->assertMatchesRegularExpression('/^M\d{2}$/', $module);
            $this->assertNotSame('', $fr);
            $this->assertNotSame('', $en);
        }
    }

    public function test_system_roles_only_reference_known_permissions(): void
    {
        $known = array_keys(Permissions::catalog());
        foreach (Permissions::systemRoles() as $code => $role) {
            $this->assertSame([], array_diff($role['permissions'], $known), "Rôle {$code}");
        }
    }

    public function test_payroll_preparer_and_approver_are_separate_roles(): void
    {
        $roles = Permissions::systemRoles();
        $this->assertNotContains('payroll.approve', $roles['payroll_officer']['permissions']);
        $this->assertNotContains('payroll.prepare', $roles['payroll_approver']['permissions']);
    }
}
