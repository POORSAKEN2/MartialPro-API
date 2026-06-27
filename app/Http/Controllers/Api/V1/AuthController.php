<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Auth — replaces Supabase Auth. Owner self-registration is OTP-gated:
 * register -> emailed code -> verify-otp returns a Sanctum token. Members and
 * coaches are provisioned by staff (see MembersController), not here.
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    /**
     * Step 1 of owner registration. Creates the (unverified) owner account and
     * emails an OTP. `superadmin` is never honored from self-service input.
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
        ]);

        User::create([
            'email' => $data['email'],
            'password' => $data['password'],
            'full_name' => $data['full_name'],
            'role' => 'owner',
        ]);

        $this->otp->issue($data['email'], 'register');

        return response()->json(['ok' => true, 'message' => 'Verification code sent.']);
    }

    /** Re-send a registration code to an account that hasn't verified yet. */
    public function resendOtp(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        // Only (re)issue for a real, still-unverified account — don't leak which.
        $user = User::where('email', $data['email'])->whereNull('email_verified_at')->first();
        if ($user) {
            $this->otp->issue($data['email'], 'register');
        }

        return response()->json(['ok' => true]);
    }

    /** Passwordless login — step 1: email a code (only if the account exists). */
    public function loginOtp(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        if (User::where('email', $data['email'])->exists()) {
            $this->otp->issue($data['email'], 'login');
        }

        return response()->json(['ok' => true]);
    }

    /** Step 2: confirm an OTP, mark email verified, return a session token. */
    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['sometimes', 'in:register,login'],
        ]);
        $purpose = $data['purpose'] ?? 'register';

        if (! $this->otp->verify($data['email'], $data['code'], $purpose)) {
            throw ValidationException::withMessages(['code' => 'Invalid or expired code.']);
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->tokenResponse($user);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        return $this->tokenResponse($user);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    /** Replaces the web DAL `requireUser()` — the session identity. */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'email' => $user->email,
            'role' => $user->role,
            'gym_id' => $user->gym_id,
            'full_name' => $user->full_name,
            'username' => $user->username,
        ]);
    }

    private function tokenResponse(User $user)
    {
        $token = $user->createToken('session')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'role' => $user->role,
                'gym_id' => $user->gym_id,
                'full_name' => $user->full_name,
            ],
        ]);
    }
}
