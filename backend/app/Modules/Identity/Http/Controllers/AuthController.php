<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Resources\MembershipResource;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Services\AuthenticationService;
use App\Modules\Identity\Services\PasswordService;
use App\Modules\Identity\Services\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    /**
     * Étape 1 : e-mail et mot de passe. Renvoie soit le jeton d'accès, soit, pour un compte
     * protégé par la vérification en deux étapes, { mfa_required: true, challenge_token }.
     */
    public function login(LoginRequest $request, AuthenticationService $auth): JsonResponse
    {
        $result = $auth->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name')->toString() ?: 'web',
        );

        if (isset($result['mfa_required'])) {
            return response()->json(['data' => [
                'mfa_required' => true,
                'challenge_token' => $result['challenge_token'],
                'expires_at' => $result['expires_at']->toIso8601ZuluString(),
            ]]);
        }

        return $this->session($result);
    }

    /** Étape 2 : code à 6 chiffres de l'application d'authentification, ou code de secours. */
    public function verifyMfa(Request $request, AuthenticationService $auth): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => ['required', 'string', 'max:2000'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        return $this->session($auth->verifyMfa($data['challenge_token'], $data['code']));
    }

    /** Mot de passe oublié : réponse identique, que le compte existe ou non. */
    public function forgotPassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $passwords->sendResetLink($data['email']);

        return response()->json(['data' => ['message' => __('api.auth.password_reset_sent')]], 202);
    }

    /** Validité d'un lien reçu par e-mail (avant d'afficher le formulaire). */
    public function inspectResetToken(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200'], 'email' => ['required', 'string', 'email']]);
        $found = $passwords->inspect($data['token']);
        $valid = $found !== null && mb_strtolower($found->email) === mb_strtolower($data['email']);

        return response()->json(['data' => ['valid' => $valid, 'purpose' => $valid ? $found->purpose : null]]);
    }

    public function resetPassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordService::rule()],
        ]);
        $passwords->reset($data['email'], $data['token'], $data['password']);

        return response()->json(['data' => ['message' => __('api.auth.password_reset_done')]]);
    }

    public function logout(Request $request, AuthenticationService $auth): Response
    {
        $auth->logout($request->user());

        return response()->noContent();
    }

    public function me(Request $request, PermissionResolver $permissions): JsonResponse
    {
        $active = $request->attributes->get('organization');
        $user = $request->user();
        $pending = $permissions->pendingMfa($user);

        return response()->json(['data' => [
            'user' => new UserResource($user),
            'organization' => $active ? new MembershipResource($active) : null,
            'organizations' => MembershipResource::collection($request->attributes->get('memberships')),
            'permissions' => $permissions->for($user),
            // Permissions sensibles accordées mais inactives tant que la MFA n'est pas activée.
            'permissions_pending_mfa' => $pending,
            'mfa_setup_required' => $pending !== [],
        ]]);
    }

    /** @param array{user: User, token: string, expires_at: Carbon} $result */
    private function session(array $result): JsonResponse
    {
        $memberships = collect(DB::select('select * from app_current_user_memberships()'))
            ->map(function ($m) {
                $m->name = json_decode($m->name, true);

                return $m;
            });

        return response()->json(['data' => [
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'expires_at' => $result['expires_at']->toIso8601ZuluString(),
            'user' => new UserResource($result['user']),
            'organizations' => MembershipResource::collection($memberships),
        ]]);
    }
}
