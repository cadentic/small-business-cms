<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Minimal MSG91 OTP client.
 *
 * Replaces the unmaintained robincsamuel/laravel-msg91 package and calls the
 * same MSG91 endpoints (sendotp.php and verifyRequestOTP.php).
 */
class Msg91
{
    public function configured(): bool
    {
        return filled(config('services.msg91.key'));
    }

    public function sendOtp(string $mobile, string $otp, ?string $message = null): mixed
    {
        $this->assertNumber($mobile);

        return $this->get('sendotp.php', [
            'sender' => config('services.msg91.sender_id'),
            'mobile' => $mobile,
            'otp' => $otp,
            'message' => $message ?? "Your otp is {$otp}",
        ]);
    }

    public function verifyOtp(string $mobile, string $otp): bool
    {
        $this->assertNumber($mobile);

        $response = $this->get('verifyRequestOTP.php', [
            'mobile' => $mobile,
            'otp' => $otp,
        ]);

        return ($response['type'] ?? null) === 'success';
    }

    private function get(string $endpoint, array $query): mixed
    {
        return Http::baseUrl(config('services.msg91.base_uri'))
            ->timeout(15)
            ->get($endpoint, $query + ['authkey' => config('services.msg91.key')])
            ->json();
    }

    private function assertNumber(string $mobile): void
    {
        if (! preg_match('/^[0-9]{6,15}$/', $mobile)) {
            throw new InvalidArgumentException('Phone number should be digits only');
        }
    }
}
