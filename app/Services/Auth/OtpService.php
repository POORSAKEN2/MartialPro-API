<?php

namespace App\Services\Auth;

use App\Models\OtpCode;
use App\Services\Mail\PhpMailerService;
use Illuminate\Support\Carbon;

/**
 * Email one-time codes — replaces Supabase Auth's email OTP. A 6-digit code is
 * mailed and must be verified before a session token is issued.
 */
class OtpService
{
    public function __construct(private PhpMailerService $mailer)
    {
    }

    public function issue(string $email, string $purpose = 'register'): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::create([
            'email' => $email,
            'code' => $code,
            'purpose' => $purpose,
            'expires_at' => Carbon::now()->addMinutes((int) config('app.otp_ttl_minutes', 10)),
        ]);

        $this->mailer->sendText(
            $email,
            'MartialPro verification code',
            "Your MartialPro verification code is: {$code}",
        );
    }

    public function verify(string $email, string $code, string $purpose = 'register'): bool
    {
        $otp = OtpCode::where('email', $email)
            ->where('code', $code)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', Carbon::now())
            ->latest('id')
            ->first();

        if (! $otp) {
            return false;
        }

        $otp->update(['consumed_at' => Carbon::now()]);

        return true;
    }
}
