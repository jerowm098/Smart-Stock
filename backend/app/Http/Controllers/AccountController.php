<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Self-service account settings for the signed-in user.
 *
 * The Users page manages every OTHER account (Admin only). The account that is
 * currently signed in is edited from the header account menu instead, so this
 * controller is auth-guarded but role-agnostic: an Admin and a Cashier can each
 * update their own name, username, email and password — never their own role.
 *
 * BRD (Account Management) still forbids self-service REGISTRATION; this only
 * lets an existing account maintain its own details.
 */
class AccountController extends Controller
{
    /** Complete first-login setup and activate a provisioned account. */
    public function completePasswordSetup(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->password_setup_pending) {
            return response()->json(['message' => 'No initial password setup is pending.'], 422);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'max:30', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{16,}$/', 'confirmed'],
        ], [
            'password.regex' => 'Password must be at least 16 characters and include an uppercase letter, a lowercase letter, a special symbol, and a number.',
        ]);

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'default_password_hint' => null,
            'password_setup_pending' => false,
            'is_active' => true,
        ])->save();

        return response()->json([
            'message' => 'Password set successfully. Your account is now active.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role,
                'password_setup_pending' => false,
            ],
        ]);
    }

    /**
     * Update the authenticated user's own account.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $data = $request->validate([
            'name'     => ['sometimes', 'required', 'string', 'max:100', 'regex:/^[A-Za-zÑñ]+(?: [A-Za-zÑñ]+)*$/'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:255', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('users', 'username')->ignore($user->id)],
            'email'    => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            // Optional: an empty password keeps the current one.
            'password' => ['nullable', 'string', 'min:6', 'max:30', 'confirmed'],
        ], [
            'name.regex' => 'Full name may only contain letters and spaces.',
            'username.regex' => 'Username may only contain letters and numbers, no special characters.',
        ]);

        $dupErrors = [];
        if (isset($data['username']) && User::where('id', '!=', $user->id)->whereRaw('LOWER(TRIM(username)) = ?', [strtolower(trim($data['username']))])->exists()) {
            $dupErrors['username'] = 'This username is already taken.';
        }
        if (isset($data['email']) && User::where('id', '!=', $user->id)->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($data['email']))])->exists()) {
            $dupErrors['email'] = 'This email address is already registered.';
        }
        if (! empty($dupErrors)) {
            throw ValidationException::withMessages($dupErrors);
        }

        // The role is intentionally NOT accepted here: nobody can promote or
        // demote themselves from the account modal.
        $before = $user->only(['name', 'username', 'email', 'role']);

        $passwordChanged = ! empty($data['password']);

        $user->fill(array_intersect_key($data, array_flip(['name', 'username', 'email'])));

        if ($passwordChanged) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        ActivityLogger::safe(fn () => ActivityLogger::userUpdated($user, $user->fresh(), $before, $passwordChanged));

        return response()->json([
            'message' => $passwordChanged
                ? 'Account and password updated successfully.'
                : 'Account updated successfully.',
            'user'    => $this->present($user->fresh()),
        ]);
    }

    /**
     * Fetch the protected default Cashier account for Settings -> Account -> Cashier Default (Admin only).
     */
    public function defaultCashier(): JsonResponse
    {
        $cashier = User::where('role', 'cashier')
            ->where('is_default', true)
            ->orderBy('id')
            ->first();

        return response()->json([
            'cashier' => $cashier ? $this->present($cashier) : null,
        ]);
    }

    /**
     * Update (or create if missing) the protected default Cashier account (Admin only).
     */
    public function updateDefaultCashier(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $admin) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $cashier = User::where('role', 'cashier')
            ->where('is_default', true)
            ->orderBy('id')
            ->first();

        $ignoreId = $cashier?->id;

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100', 'regex:/^[A-Za-zÑñ]+(?: [A-Za-zÑñ]+)*$/'],
            'username' => ['required', 'string', 'min:3', 'max:255', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('users', 'username')->ignore($ignoreId)],
            'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreId)],
            'password' => [$cashier ? 'nullable' : 'required', 'string', 'min:6', 'max:30', 'confirmed'],
        ], [
            'name.regex' => 'Full name may only contain letters and spaces.',
            'username.regex' => 'Username may only contain letters and numbers, no special characters.',
        ]);

        $dupErrors = [];
        $usernameQ = User::whereRaw('LOWER(TRIM(username)) = ?', [strtolower(trim($data['username']))]);
        if ($ignoreId !== null) {
            $usernameQ->where('id', '!=', $ignoreId);
        }
        if ($usernameQ->exists()) {
            $dupErrors['username'] = 'This username is already taken.';
        }

        $emailQ = User::whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($data['email']))]);
        if ($ignoreId !== null) {
            $emailQ->where('id', '!=', $ignoreId);
        }
        if ($emailQ->exists()) {
            $dupErrors['email'] = 'This email address is already registered.';
        }

        if (! empty($dupErrors)) {
            throw ValidationException::withMessages($dupErrors);
        }

        $passwordChanged = ! empty($data['password']);

        if (! $cashier) {
            $cashier = User::create([
                'name'       => $data['name'],
                'username'   => $data['username'],
                'email'      => $data['email'],
                'password'   => Hash::make((string) $data['password']),
                'role'       => 'cashier',
                'is_active'  => true,
                'is_default' => true,
            ]);

            ActivityLogger::safe(fn () => ActivityLogger::userCreated($admin, $cashier));

            return response()->json([
                'message' => 'Default cashier account created successfully.',
                'cashier' => $this->present($cashier->fresh()),
            ], 201);
        }

        $before = $cashier->only(['name', 'username', 'email', 'role']);
        $cashier->fill([
            'name'       => $data['name'],
            'username'   => $data['username'],
            'email'      => $data['email'],
            'is_active'  => true,
            'is_default' => true,
        ]);

        if ($passwordChanged) {
            $cashier->password = Hash::make((string) $data['password']);
            $cashier->default_password_hint = null;
        }

        $cashier->save();

        ActivityLogger::safe(fn () => ActivityLogger::userUpdated($admin, $cashier->fresh(), $before, $passwordChanged));

        return response()->json([
            'message' => $passwordChanged
                ? 'Default cashier account and password updated successfully.'
                : 'Default cashier account updated successfully.',
            'cashier' => $this->present($cashier->fresh()),
        ]);
    }

    /**
     * Shape the account for the SPA (never leak the password hash).
     */
    private function present(User $user): array
    {
        return [
            'id'       => $user->id,
            'name'     => $user->name,
            'username' => $user->username,
            'email'    => $user->email,
            'role'     => $user->role,
        ];
    }
}
