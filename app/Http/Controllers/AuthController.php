<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        // Accounts created with the old predictable fallback must reset it.
        if ($credentials['password'] === 'password' || strlen($credentials['password']) > 72
            || ! Auth::guard('web')->attempt($credentials)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $request->session()->regenerate();

        return response()->json(['message' => 'Signed in.'])
            ->withCookie(Cookie::forget('jwt'));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.'])
            ->withCookie(Cookie::forget('jwt'));
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        // Do not fall back to an arbitrary role ID or the privileged Viewer role.
        $roles = Role::where('name', 'Customer')->get();
        abort_unless($roles->count() === 1 && ! $roles->first()->permissions()->exists(), 503, 'Registration unavailable.');
        $data = $request->safe()->only(['first_name', 'last_name', 'email', 'password']);
        $data['role_id'] = $roles->first()->id;
        $data['password'] = Hash::make($data['password']);

        $user = User::create($data);
        event(new Registered($user));

        return response()->json(['user' => new UserResource($user)], 201);
    }

    // Task 4 will replace these disabled endpoints with stateful social login.
    public function socialUnavailable(): JsonResponse
    {
        return response()->json(['message' => 'Social sign-in is temporarily unavailable.'], 503);
    }
}
