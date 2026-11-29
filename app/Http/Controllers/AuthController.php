<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Laravel\Socialite\Facades\Socialite;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request) {
        if(Auth::attempt($request->only("email", "password"))) {
            $user = Auth::user();
            $token = $user->createToken("admin")->accessToken;
            // return response()->json(["user" => $user, "token" => $token], Response::HTTP_OK);

            $cookie = cookie("jwt", $token, 3600);
            return response([
                "token" => $token
            ])->withCookie($cookie);
        }

        return response()->json(["message" => "Invalid credentials"], Response::HTTP_UNAUTHORIZED);
    }

    public function logout() {
        $cookie = Cookie::forget("jwt"); 

        return response([
            "message" => "success"
        ])
        ->withCookie($cookie);
    }

    public function register(RegisterRequest $request) {
        $user = User::create(
            $request->only("first_name", "last_name", "email", "role_id")
            +
            ["password" => $request->input("password") ? bcrypt($request->input("password")) : Hash::make("password")]
        );

        return response()->json(["user" => $user], Response::HTTP_CREATED);
    }

    public function redirectToProvider(string $provider)
    {
        $validProviders = ['google', 'facebook', 'github', 'linkedin-openid'];

        // if (!in_array($provider, $validProviders, true)) {
        //     return response()->json(['message' => 'Unsupported OAuth provider.'], 422);
        // }
        abort_unless(in_array($provider, $validProviders), 404, 'Unsupported OAuth Provider');

        return response()->json([
            'redirect_url' => Socialite::driver($provider)->stateless()->redirect()->getTargetUrl()
        ]);
    }

    public function handleProviderCallback(string $provider)
    {
        $allowed = ['google', 'facebook', 'github', 'linkedin-openid'];
        abort_unless(in_array($provider, $allowed, true), 404);

        
        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();
        } catch (\Exception $e) {
            return redirect(env('FRONTEND_URL', '') . '/login?error=oauth_failed');
        }

        // Split full name into first_name and last_name for your users table schema
        $fullName = trim($socialUser->getName() ?: $socialUser->getNickname() ?: 'Store Customer');
        $parts = explode(' ', $fullName, 2);
        $firstName = $parts[0];
        $lastName = $parts[1] ?? '';

        // Fallback email if Facebook user didn't share email
        $email = $socialUser->getEmail() ?: "{$provider}_{$socialUser->getId()}@oauth.local";

        // Default Role for new social sign-ups (Viewer / Customer = Role ID 3, fallback to 1)
        $defaultRoleId = Role::where('name', 'Viewer')->value('id')
            ?? Role::where('name', 'Customer')->value('id')
            ?? 3;

        // Sign In existing user OR Sign Up new user
        $user = User::where('email', $email)
            ->orWhere(function ($q) use ($provider, $socialUser) {
                $q->where('provider_name', $provider)
                ->where('provider_id', $socialUser->getId());
            })
            ->first();

        if ($user) {
            $user->update([
                'provider_name' => $provider,
                'provider_id'   => $socialUser->getId(),
                'avatar'        => $socialUser->getAvatar(),
            ]);
        } else {
            $user = User::create([
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'email'         => $email,
                'password'      => Hash::make(Str::random(24)),
                'role_id'       => $defaultRoleId,
                'provider_name' => $provider,
                'provider_id'   => $socialUser->getId(),
                'avatar'        => $socialUser->getAvatar(),
            ]);
        }

        // Issue Passport access token
        $token = $user->createToken('admin')->accessToken;

        // Attach the `jwt` cookie for TokenFromCookie middleware AND pass token to React
        $cookie = cookie('jwt', $token, 60 * 24); // 1 day

        return redirect(env('FRONTEND_URL', '') . "/oauth-callback?token={$token}")
            ->withCookie($cookie);
        }
}
