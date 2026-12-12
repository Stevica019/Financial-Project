<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\DefaultCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token authentication for the mobile app. Native apps can't use the web app's
 * session cookies, so they receive a Sanctum personal access token and send it as
 * a Bearer token. The web app keeps using AuthController's session flow.
 */
class MobileAuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $device = $this->deviceName($request);

        [$user, $token] = DB::transaction(function () use ($request, $device) {
            $user = User::create($request->safe()->only(['name', 'email', 'password']));
            DefaultCategories::seed($user->id);

            return [$user->fresh(), $user->createToken($device)->plainTextToken];
        });

        return response()->json(['token' => $token, 'user' => $user], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $device = $this->deviceName($request);
        $guard = Auth::guard('web');

        // validate() checks the credentials without starting a session.
        if (! $guard->validate($request->validated())) {
            throw ValidationException::withMessages([
                'email' => ['The email or password is incorrect.'],
            ]);
        }
        /** @var User $user */
        $user = $guard->getLastAttempted();

        return response()->json(['token' => $user->createToken($device)->plainTextToken, 'user' => $user]);
    }

    public function logout(Request $request): Response
    {
        // Only a token-authenticated request has a token to delete.
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    private function deviceName(Request $request): string
    {
        $data = $request->validate(['device_name' => ['sometimes', 'nullable', 'string', 'max:100']]);

        return $data['device_name'] ?? 'Mobile app';
    }
}
