<?php

namespace App\Http\Controllers;

use App\Actions\Auth\RevokeCredentials;
use App\Http\Requests\UpdateInfoRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UserCreateRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index()
    {
        Gate::authorize('view', 'users');

        return UserResource::collection(User::with('role')->paginate(10));
    }

    public function show($id): UserResource
    {
        Gate::authorize('view', 'users');

        return new UserResource(User::findOrFail($id));
    }

    public function store(UserCreateRequest $request): JsonResponse
    {
        Gate::authorize('edit', 'users');
        $data = $request->safe()->only(['first_name', 'last_name', 'email', 'password', 'role_id']);
        $data['password'] = Hash::make($data['password']);
        $user = User::create($data);
        event(new Registered($user));

        return response()->json(['user' => new UserResource($user)], 201);
    }

    public function update(UserUpdateRequest $request, $id, RevokeCredentials $revoke): JsonResponse
    {
        Gate::authorize('edit', 'users');
        $user = User::findOrFail($id);

        DB::transaction(function () use ($request, $user, $revoke): void {
            $user->fill($request->validated());
            if ($user->isDirty('email') || $user->isDirty('role_id')) {
                // Clear credentials and reset links against the previous email.
                $revoke(User::findOrFail($user->getKey()));
                $user->remember_token = Str::random(60);
            }
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->save();
        });

        if ($user->wasChanged(['email', 'role_id']) && Auth::guard('web')->id() === $user->getKey()) {
            $this->endSession($request);
        }

        if ($user->wasChanged('email')) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['user' => new UserResource($user)], 202);
    }

    public function destroy($id, RevokeCredentials $revoke)
    {
        Gate::authorize('edit', 'users');
        $user = User::findOrFail($id);
        DB::transaction(function () use ($user, $revoke): void {
            $revoke($user);
            $user->delete();
        });

        if (Auth::guard('web')->id() === $user->getKey()) {
            $this->endSession(request());
        }

        return response()->noContent();
    }

    public function userProfile(Request $request): UserResource
    {
        $user = $request->user();

        return (new UserResource($user->load('role')))->additional([
            'data' => ['permissions' => $user->permissions()],
        ]);
    }

    public function updateInfo(UpdateInfoRequest $request, RevokeCredentials $revoke): JsonResponse
    {
        $user = $request->user();
        $data = $request->safe()->only(['first_name', 'last_name', 'email']);
        $changingEmail = isset($data['email']) && $data['email'] !== $user->email;

        DB::transaction(function () use ($user, $data, $changingEmail, $revoke): void {
            if ($changingEmail) {
                $revoke($user);
                $user->email_verified_at = null;
                $user->remember_token = Str::random(60);
            }
            $user->fill($data)->save();
        });

        if ($changingEmail) {
            $this->endSession($request);
            $user->sendEmailVerificationNotification();

            return response()->json(['message' => 'Email changed. Sign in and verify your new address.', 'reauthenticate' => true]);
        }

        return response()->json(new UserResource($user), 202);
    }

    public function updatePassword(UpdatePasswordRequest $request, RevokeCredentials $revoke): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $request, $revoke): void {
            $user->forceFill([
                'password' => Hash::make($request->validated('password')),
                'remember_token' => Str::random(60),
            ])->save();
            $revoke($user);
        });
        $this->endSession($request);

        return response()->json(['message' => 'Password changed. Sign in again.']);
    }

    private function endSession(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
