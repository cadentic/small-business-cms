<?php

namespace App\Http\Controllers;

use App\Security\Captcha;
use App\Security\EmailCode;
use App\Security\FormToken;
use Illuminate\Http\Request;

/** Email codes for the public forms (see App\Security\EmailCode). */
class MailController extends Controller
{
    /** A form token for a public form, given when the form is shown (see App\Security\FormToken). */
    public function start()
    {
        return response()->json(['token' => FormToken::issue(), 'turnstile' => Captcha::provider() === 'turnstile', 'captcha' => Captcha::forForm(), 'code_minutes' => EmailCode::minutes()])
            ->header('Cache-Control', 'no-store');
    }

    /** A fresh ALTCHA puzzle; each one is accepted once, so forms ask again for each send. */
    public function captcha()
    {
        return response()->json(Captcha::forForm())->header('Cache-Control', 'no-store');
    }

    public function sendEmail(Request $request)
    {
        $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);

        if (! EmailCode::send($request, (string) $request->input('email'))) {
            return response()->json(['message' => 'We have sent several codes to this address already. Please wait a while and try again.'], 429);
        }

        return response()->json(['sent' => true, 'minutes' => EmailCode::minutes()]);
    }

    public function validateEmail(Request $request)
    {
        $request->validate(['emailotp' => ['nullable', 'string', 'max:20']]);

        return response()->json(['validated' => EmailCode::check($request, trim((string) $request->input('emailotp')))]);
    }
}
