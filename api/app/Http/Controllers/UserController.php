<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    #[Authorize('view', 'user')]
    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    #[Authorize('update', 'user')]
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $user->update($request->safe()->only(['name', 'nickname', 'email', 'photo_url']));

        return new UserResource($user->refresh());
    }

    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        $user->update($request->safe()->only(['name', 'nickname', 'photo_url', 'password']));

        return new UserResource($user->refresh());
    }

    #[Authorize('update', 'user')]
    public function patchPhotoURL(Request $request, User $user)
    {
        $data = $request->validate(['photo_url' => 'nullable|string']);

        if ($user->photo_url && Storage::disk('public')->exists('photos/'.$user->photo_url)) {
            Storage::disk('public')->delete('photos/'.$user->photo_url);
        }

        $user->photo_url = isset($data['photo_url']) ? basename($data['photo_url']) : null;
        $user->save();

        return new UserResource($user);
    }
}
