<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BrevoMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Resolve the account for a login identifier.
     *
     * Accounts carry both a username and an email; the store owner may type
     * either, so both are accepted here while the BRD's username remains the
     * primary identifier.
     */
    private function findAuthenticatable(string $identifier): ?User
    {
        return User::query()
            ->where('username', $identifier)
            ->orWhere('email', $identifier)
            ->first();
    }

    /**
     * BRD (Account Management) removes self-service registration, so the
     * public showRegister()/register() methods were deleted along with the
     * /register routes. Accounts are created by an Admin via
     * App\Http\Controllers\UserController (POST /api/users).
     */

    /**
     * Who is signed in? Used by the React SPA on boot.
     *
     * Public on purpose: the SPA asks this before it knows whether a session
     * exists, and the response also carries the XSRF-TOKEN cookie the SPA
     * needs before its first POST.
     */
    public function apiUser(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user ? [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
                'password_setup_pending' => (bool) $user->password_setup_pending,
            ] : null,
        ]);
    }

    /**
     * SS-59: Handle API login — returns JSON.
     *
     * Username-first identifier (email accepted as a convenience),
     * deactivated accounts rejected, and the response reports the role plus
     * the SPA landing path so the client can route to the POS or dashboard.
     */
    public function apiLogin(Request $request): \Illuminate\Http\JsonResponse
    {
        // Mirror the web login: username is primary, email accepted as fallback.
        $request->merge([
            'username' => $request->input('username') ?: $request->input('email'),
        ]);

        $validated = $request->validate([
            'username' => 'required|string|max:30',
            'password' => 'required|string|min:6|max:30',
        ]);

        $identifier = trim((string) $validated['username']);
        $emojiPattern = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u';
        if (preg_match($emojiPattern, $identifier) || preg_match($emojiPattern, (string) $validated['password'])) {
            return response()->json([
                'message' => 'Emojis are not allowed in login credentials.',
            ], 422);
        }
        if (substr_count($identifier, '@') > 1) {
            return response()->json([
                'message' => 'Only one "@" symbol is allowed in an email address.',
            ], 422);
        }
        if (str_contains($identifier, '@') && ! preg_match('/^[^@\s]+@gmail\.com$/i', $identifier)) {
            return response()->json([
                'message' => 'Only @gmail.com email addresses are accepted.',
            ], 422);
        }

        $user = $this->findAuthenticatable($identifier);

        // Security hardening: laging mag-bcrypt check kahit walang user, para
        // pareho ang response time ng "walang ganitong username" at "maling
        // password" (iwas username enumeration sa pamamagitan ng timing).
        $passwordOk = Hash::check(
            $validated['password'],
            $user?->password ?? '$2y$12$pYR/XLCnZWxT4j7B.T6xTOkgzIzzkTC3MmqmkosY1gYk50ayejHiK'
        );

        $failCounterKey = 'auth_failed_attempts:' . sha1(strtolower($identifier) . '|' . (string) $request->ip());

        if (! $user || (! $user->isActive() && ! $user->password_setup_pending) || ! $passwordOk) {
            $reason = ! $user
                ? 'Unknown account'
                : ((! $user->isActive() && ! $user->password_setup_pending) ? 'Deactivated account' : 'Invalid password');
            ActivityLogger::safe(fn () => ActivityLogger::authLoginFailed(
                (string) $validated['username'],
                $reason,
                $user,
                $request->ip()
            ));

            $attempts = (int) Cache::get($failCounterKey, 0) + 1;
            Cache::put($failCounterKey, $attempts, now()->addMinutes(10));
            if ($attempts >= 3) {
                try {
                    BrevoMailer::sendSuspiciousLoginAlert(
                        $identifier,
                        (string) $request->ip(),
                        $attempts,
                        $user
                    );
                } catch (\Throwable) {
                    // Best-effort security alert.
                }
            }

            return response()->json([
                'message' => 'The provided credentials do not match our records.',
            ], 401);
        }

        Cache::forget($failCounterKey);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        ActivityLogger::safe(fn () => ActivityLogger::userLoggedIn($user, $request->ip()));

        return response()->json([
            'message' => 'Login successful.',
            // SPA landing path per role. Admin -> Stock Inventory (the first
            // sidebar page, daily entry point), cashier -> POS. Mirrors the
            // SPA homeFor() helper.
            'redirect' => $user->isAdmin() ? '/dashboard' : '/pos',
            'user'    => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'role'     => $user->role,
                'password_setup_pending' => (bool) $user->password_setup_pending,
            ],
        ]);
    }

    /**
     * SS-59: Handle API logout — returns JSON and invalidates session.
     */
    public function apiLogout(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        if ($user instanceof User) {
            ActivityLogger::safe(fn () => ActivityLogger::userLoggedOut($user, $request->ip()));
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * SS-120 / SS-126 / D3: Request a password reset token.
     *
     * Stores a SHA-256 hash of the token plus a 30-minute expiry on the user
     * record (SS-128). When Brevo is configured (BREVO_API_KEY primary, or
     * MAIL_USERNAME + MAIL_PASSWORD SMTP relay fallback), the link is emailed
     * to the account and the raw token is NEVER returned in the JSON response.
     * Without any Brevo credentials (local demo), the documented BRD fallback
     * still returns the link in the response so the flow works.
     */
    public function apiForgotPassword(Request $request): JsonResponse
    {
        if (! $request->filled('email') && $request->filled('identifier')) {
            $request->merge([
                'email' => $request->input('identifier'),
            ]);
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:30'],
        ], [
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'email.max' => 'Email address cannot exceed 30 characters.',
        ]);

        $email = strtolower(trim($validated['email']));
        $emojiPattern = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u';
        if (preg_match($emojiPattern, $email)) {
            return response()->json([
                'message' => 'Emojis are not allowed in email address.',
            ], 422);
        }
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return response()->json([
                'message' => 'No account found with that email address.',
            ], 404);
        }

        if (! $user->isActive() && ! $user->password_setup_pending) {
            return response()->json([
                'message' => 'This account is inactive. Please contact an administrator.',
            ], 403);
        }

        $plainToken = Str::random(64);
        $expiresAt = now()->addMinutes(30);

        $user->forceFill([
            'reset_token' => hash('sha256', $plainToken),
            'reset_token_expires_at' => $expiresAt,
        ])->save();

        $resetPath = "/reset-password?token={$plainToken}";

        ActivityLogger::safe(fn () => ActivityLogger::passwordResetRequested(
            $user,
            BrevoMailer::isConfigured()
        ));

        // SECURE PATH: Brevo configured (API or SMTP) -> email the link; no token in JSON.
        if (BrevoMailer::isConfigured()) {
            // Emailed links must open the SPA, not the API-only backend.
            // Production: FRONTEND_URL = deployed domain (same service).
            // Local: FRONTEND_URL = http://localhost:5173 (Vite).
            $configuredBase = rtrim((string) config('app.frontend_url'), '/');
            $requestHost = strtolower((string) $request->getHost());
            $isDeployedRequest = $requestHost !== '' && ! in_array($requestHost, ['localhost', '127.0.0.1'], true);
            $looksLocalConfig = $configuredBase === '' || str_contains($configuredBase, 'localhost') || str_contains($configuredBase, '127.0.0.1');
            $frontendBase = ($isDeployedRequest && $looksLocalConfig)
                ? rtrim($request->getSchemeAndHttpHost(), '/')
                : $configuredBase;

            $resetUrl = $frontendBase . $resetPath . '&theme=light';

            $sent = BrevoMailer::sendPasswordReset(
                (string) $user->email,
                (string) $user->name,
                $resetUrl,
                30
            );

            return response()->json([
                'message' => $sent
                    ? 'A password reset link has been sent to the registered email address.'
                    : 'Unable to send the reset email right now. Please try again or contact the administrator.',
                'email_sent' => $sent,
            ], $sent ? 200 : 503);
        }

        // BRD fallback (no SMTP credentials): keep the demo usable without
        // leaking anything when a real mail provider IS available.
        return response()->json([
            'message' => 'Password reset link generated. It will expire in 30 minutes.',
            'reset_token' => $plainToken,
            'reset_url' => $resetPath,
            'expires_at' => $expiresAt->toISOString(),
            'demo_mode' => true,
        ]);
    }

    /**
     * SS-120 / SS-127: Complete a password reset using a valid, non-expired token.
     */
    public function apiResetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'max:30', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{16,}$/', 'confirmed'],
        ], [
            'password.regex' => 'Password must be at least 16 characters and include an uppercase letter, a lowercase letter, a special symbol, and a number.',
        ]);

        $hashedToken = hash('sha256', trim($validated['token']));
        $user = User::where('reset_token', $hashedToken)->first();

        if (! $user || (! $user->isActive() && ! $user->password_setup_pending)) {
            ActivityLogger::safe(fn () => ActivityLogger::passwordResetFailed(
                ! $user ? 'Invalid reset token' : 'Deactivated account',
                $user,
                $request->ip()
            ));

            return response()->json([
                'message' => 'This password reset token is invalid.',
            ], 422);
        }

        if (! $user->reset_token_expires_at || $user->reset_token_expires_at->isPast()) {
            $user->forceFill([
                'reset_token' => null,
                'reset_token_expires_at' => null,
            ])->save();

            ActivityLogger::safe(fn () => ActivityLogger::passwordResetFailed(
                'Expired reset token',
                $user,
                $request->ip()
            ));

            return response()->json([
                'message' => 'This password reset token has expired. Please request a new one.',
            ], 422);
        }

        if (Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Your new password must be different from your current password.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'reset_token' => null,
            'reset_token_expires_at' => null,
            'default_password_hint' => null,
            'password_setup_pending' => false,
            'is_active' => true,
        ])->save();

        ActivityLogger::safe(fn () => ActivityLogger::passwordResetCompleted($user, $request->ip()));

        $mailResult = ['sent' => false, 'notice' => null];
        try {
            $mailResult = BrevoMailer::sendPasswordChanged(
                $user->email,
                (string) $user->name,
                (string) $user->username,
                'Forgot Password Reset'
            );
        } catch (\Throwable) {
            // Best-effort security confirmation email.
        }

        return response()->json([
            'message' => 'Your password has been reset. You can now sign in with your new password.',
            'email' => $user->email,
            'email_notified' => (bool) ($mailResult['sent'] ?? false),
            'email_notice' => $mailResult['notice'] ?? null,
        ]);
    }
}
