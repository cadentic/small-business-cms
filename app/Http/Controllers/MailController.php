<?php

namespace App\Http\Controllers;

use App\Mail\DemoEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class MailController extends Controller
{
    /** Minutes an emailed OTP stays valid. */
    private const OTP_TTL = 10;

    public function sendEmail(Request $request)
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        $otp = (string) random_int(1000, 9999);

        // The OTP is kept (hashed) in this visitor's own session, never in a shared file.
        $request->session()->put('email_otp', [
            'email' => $request->input('email'),
            'hash' => Hash::make($otp),
            'expires' => now()->addMinutes(self::OTP_TTL)->timestamp,
            'attempts' => 0,
        ]);

        Mail::to($request->input('email'))->send(new DemoEmail('The OTP is '.$otp));

        return 'sent mail';
    }

    public function validateEmail(Request $request)
    {
        $pending = $request->session()->get('email_otp');
        $otp = (string) $request->input('emailotp');

        if (! $pending || $pending['expires'] < now()->timestamp || $pending['attempts'] >= 5) {
            $request->session()->forget('email_otp');

            return response()->json(['validated' => false]);
        }

        if ($otp !== '' && Hash::check($otp, $pending['hash'])) {
            $request->session()->forget('email_otp');
            $request->session()->put('verified_email', $pending['email']);

            return response()->json(['validated' => true]);
        }

        $pending['attempts']++;
        $request->session()->put('email_otp', $pending);

        return response()->json(['validated' => false]);
    }
}
