<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class AuthController extends Controller
{
    public function login(LoginRequest $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $user = User::where('email', Str::lower($request->string('email')->value()))->first();
        if (! $user || ! Hash::check($request->string('password')->value(), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        abort_unless($user->hasVerifiedEmail(), 403, 'Email belum diverifikasi.');
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->verifySecondFactor($request, $user, $twoFactor);
        }

        return response()->json(['data' => [
            'token' => $user->createToken($request->string('device_name')->value())->plainTextToken,
            'token_type' => 'Bearer',
            'user' => $this->profile($user),
        ]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profile($request->user())]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function verifySecondFactor(LoginRequest $request, User $user, TwoFactorAuthenticationProvider $twoFactor): void
    {
        if ($request->filled('recovery_code')) {
            $given = $request->string('recovery_code')->value();
            $match = array_find($user->recoveryCodes(), fn (string $code): bool => hash_equals($code, $given));
            if ($match === null) {
                throw ValidationException::withMessages(['recovery_code' => 'Kode pemulihan tidak valid.']);
            }
            $user->replaceRecoveryCode($match);

            return;
        }
        $valid = $request->filled('code') && $twoFactor->verify(
            Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            $request->string('code')->value(),
        );
        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'Masukkan kode autentikasi dua faktor yang valid.']);
        }
    }

    /** @return array{id: int, name: string, email: string, permissions: list<string>} */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'permissions' => AccessControl::permissionsFor($user),
        ];
    }
}
