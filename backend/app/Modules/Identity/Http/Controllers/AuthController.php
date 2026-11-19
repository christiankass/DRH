<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Resources\MembershipResource;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Services\AuthenticationService;
use App\Modules\Identity\Services\PermissionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function __construct(private readonly AuthenticationService $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->string('device_name')->toString() ?: 'web',
        );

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

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->user());

        return response()->noContent();
    }

    public function me(Request $request, PermissionResolver $permissions): JsonResponse
    {
        $active = $request->attributes->get('organization');

        return response()->json(['data' => [
            'user' => new UserResource($request->user()),
            'organization' => $active ? new MembershipResource($active) : null,
            'organizations' => MembershipResource::collection($request->attributes->get('memberships')),
            'permissions' => $permissions->for($request->user()),
        ]]);
    }
}
