<?php

namespace App\Modules\Identity\Models;

use App\Modules\Core\Tenancy\TenantContext;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Jeton Sanctum. Dès qu'un jeton est retrouvé, l'identité de son titulaire est poussée dans la
 * session PostgreSQL (app.user_id) : la politique RLS users_read autorise alors la lecture de
 * son propre compte, avant même que l'institution soit connue.
 */
class PersonalAccessToken extends SanctumToken
{
    public static function findToken($token)
    {
        $found = parent::findToken($token);
        if ($found !== null) {
            app(TenantContext::class)->setUser($found->tokenable_id);
        }

        return $found;
    }
}
