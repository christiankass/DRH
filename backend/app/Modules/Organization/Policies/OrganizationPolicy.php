<?php

namespace App\Modules\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Identity\Services\PermissionResolver;
use App\Modules\Organization\Models\Organization;

class OrganizationPolicy
{
    public function __construct(private readonly PermissionResolver $permissions, private readonly TenantContext $tenant) {}

    /** Seule l'institution active est consultable (la RLS rend les autres invisibles). */
    public function view(User $user, Organization $organization): bool
    {
        return $organization->id === $this->tenant->organizationId()
            && $this->permissions->has($user, 'organizations.view');
    }
}
