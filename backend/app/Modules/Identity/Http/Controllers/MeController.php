<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\UpdateLocaleRequest;
use App\Modules\Identity\Http\Resources\UserResource;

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
}
