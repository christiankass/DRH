<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\UpdateLocaleRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Services\MfaService;
use App\Modules\Identity\Services\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Espace personnel : langue, mot de passe, vérification en deux étapes. */
class MeController extends Controller
{
    /** Langue préférée : interface, notifications et documents personnels. */
    public function updateLocale(UpdateLocaleRequest $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['locale' => $request->validated('locale')])->save();
        app()->setLocale($user->locale);

        return new UserResource($user);
    }

    public function changePassword(Request $request, PasswordService $passwords): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordService::rule()],
        ]);
        $passwords->change($request->user(), $data['current_password'], $data['password']);

        return response()->json(['data' => ['message' => __('api.auth.password_changed')]]);
    }

    public function mfaStatus(Request $request, MfaService $mfa): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $user->mfa_enabled,
            'confirmed_at' => $user->mfa_confirmed_at?->toIso8601ZuluString(),
            'recovery_codes_remaining' => $user->mfa_enabled ? $mfa->remainingRecoveryCodes($user) : 0,
        ]]);
    }

    /** Activation, étape 1 : clé et URI otpauth:// (QR code) à scanner. */
    public function mfaSetup(Request $request, MfaService $mfa): JsonResponse
    {
        return response()->json(['data' => $mfa->begin($request->user())]);
    }

    /** Activation, étape 2 : premier code ; renvoie les codes de secours (affichés une fois). */
    public function mfaConfirm(Request $request, MfaService $mfa): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        return response()->json(['data' => ['recovery_codes' => $mfa->confirm($request->user(), $data['code'])]]);
    }

    public function mfaDisable(Request $request, MfaService $mfa): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255'], 'code' => ['required', 'string', 'max:20']]);
        $mfa->disable($request->user(), $data['password'], $data['code']);

        return response()->json(['data' => ['enabled' => false]]);
    }

    public function mfaRecoveryCodes(Request $request, MfaService $mfa): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255']]);

        return response()->json(['data' => ['recovery_codes' => $mfa->regenerateRecoveryCodes($request->user(), $data['password'])]]);
    }
}
