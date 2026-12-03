<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    /**
     * Tokens from /api/login stop working after this many days.
     */
    public const LOGIN_TOKEN_DAYS = 30;

    #[OA\Post(
        path: '/api/login',
        summary: 'Log in and receive a Bearer token (full access, limited by your role; expires after 30 days)',
        description: 'Accounts with two-factor login on must also send `code`: the 6-digit code from their authenticator app, or one of their recovery codes (each works once).',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email', 'password'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@example.com'),
                new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password'),
                new OA\Property(property: 'code', type: 'string', nullable: true, example: '123456', description: 'Two-factor code or recovery code; required when two-factor login is on'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Logged in', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'token', type: 'string', example: '1|abc123...'),
                new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                new OA\Property(property: 'user', properties: [
                    new OA\Property(property: 'id', type: 'integer', example: 1),
                    new OA\Property(property: 'name', type: 'string', example: 'Admin'),
                    new OA\Property(property: 'email', type: 'string', example: 'admin@example.com'),
                ], type: 'object'),
            ])),
            new OA\Response(response: 403, description: 'Email address not verified yet'),
            new OA\Response(ref: '#/components/responses/ValidationFailed', response: 422),
            new OA\Response(response: 429, description: 'Too many login attempts'),
        ],
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // Same rule as the website: no access until the email is verified.
        if (! $user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verify your email address before using the API.'], 403);
        }

        // A password alone is not enough when the account has two-factor login on.
        if ($user->hasEnabledTwoFactorAuthentication() && ! $this->passesTwoFactor($user, $request->validated('code'))) {
            throw ValidationException::withMessages([
                'code' => $request->filled('code')
                    ? 'That two-factor code is not valid.'
                    : 'This account uses two-factor login: send the 6-digit code from your authenticator app (or a recovery code) as "code".',
            ]);
        }

        // Any team member may get a token; what they can do with it is
        // decided per request by their role in the current team.
        $expiresAt = now()->addDays(self::LOGIN_TOKEN_DAYS);
        $token = $user->createToken('API login', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user->only(['id', 'name', 'email']),
        ]);
    }

    /**
     * A valid authenticator code (Fortify's check rejects reuse of the same
     * code), or one of the user's recovery codes, which is then used up.
     */
    private function passesTwoFactor(User $user, ?string $code): bool
    {
        $code = trim((string) $code);

        if ($code === '') {
            return false;
        }

        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

        if (app(TwoFactorAuthenticationProvider::class)->verify($secret, $code)) {
            return true;
        }

        $recoveryCode = collect($user->recoveryCodes())->first(fn (string $stored) => hash_equals($stored, $code));

        if ($recoveryCode === null) {
            return false;
        }

        $user->replaceRecoveryCode($recoveryCode);

        return true;
    }

    #[OA\Get(
        path: '/api/me',
        summary: 'Get the currently authenticated user',
        security: [['sanctum' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Current user', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'id', type: 'integer', example: 1),
                new OA\Property(property: 'name', type: 'string', example: 'Admin'),
                new OA\Property(property: 'email', type: 'string', example: 'admin@example.com'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ],
    )]
    public function me(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['id', 'name', 'email']));
    }

    #[OA\Post(
        path: '/api/logout',
        summary: 'Revoke the current token',
        security: [['sanctum' => []]],
        tags: ['Auth'],
        responses: [
            new OA\Response(response: 200, description: 'Logged out', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Logged out.'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthenticated', response: 401),
        ],
    )]
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
