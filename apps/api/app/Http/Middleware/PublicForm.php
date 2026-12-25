<?php

namespace App\Http\Middleware;

use App\Access\Access;
use App\Security\ApiKeys;
use App\Security\Captcha;
use App\Security\EmailCode;
use App\Security\FormToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Spam protection for forms anyone can send without signing in.
 *
 * Usage: ->middleware('public.form:mail') where "mail" is the form's email field.
 * Add ",code" as a second parameter to skip the email-code rule (for the form that
 * asks for the code itself).
 *
 * - Signed-in people skip the email code and the browser checks: their address is known.
 * - Programs with an API key holding "forms.submit" skip them too, at their own rate limit.
 * - Everyone else must leave the hidden "website" field empty, send the form token the
 *   page was given (and not faster than a person could type), pass the robot check
 *   (ALTCHA or Turnstile, see App\Security\Captcha) and have confirmed the email
 *   address with a code in this session.
 * - Each address may send each form only so many times an hour, and links are limited.
 */
class PublicForm
{
    public function handle(Request $request, Closure $next, string $emailField = 'email', string $mode = 'full'): Response
    {
        $key = ApiKeys::fromRequest($request);

        if ($key) {
            if (! ApiKeys::allows($key, 'forms.submit')) {
                return response()->json(['message' => 'This API key may not send forms.'], 403);
            }
            if (RateLimiter::tooManyAttempts('form-key:'.$key['id'], 60)) {
                return response()->json(['message' => 'Too many forms from this key. Try again in a minute.'], 429);
            }
            RateLimiter::hit('form-key:'.$key['id'], 60);
            $request->attributes->set('sbcms.form_key', $key);

            return $this->tooManyLinks($request)
                ?? $this->limitPerEmail($request, $emailField)
                ?? $next($request);
        }

        if ($request->filled('website')) {
            return $this->refuse($request, 'honeypot');
        }

        $signedIn = Access::account($request) !== null;

        if (! $signedIn) {
            if ($problem = FormToken::problem($request->input('form_token'))) {
                return $this->refuse($request, 'form token '.$problem, $problem === 'too fast'
                    ? 'That was quick. Please check the form and send it again.'
                    : 'This form has expired. Reload the page and try again.');
            }

            if (! Captcha::passes($request)) {
                return $this->refuse($request, 'captcha', 'The check that you are not a robot did not pass. Please try again.');
            }
        }

        if ($response = $this->tooManyLinks($request)) {
            return $response;
        }

        if ($mode !== 'code' && ! $signedIn && ! EmailCode::isVerified($request, (string) $request->input($emailField))) {
            return response()->json([
                'message' => 'Confirm your email address with the code we send you, then send the form again.',
                'needs_email_code' => true,
            ], 422);
        }

        return $this->limitPerEmail($request, $emailField) ?? $next($request);
    }

    private function limitPerEmail(Request $request, string $field): ?Response
    {
        $email = EmailCode::normalise((string) ($request->input($field) ?: (Access::account($request)['email'] ?? '')));
        if ($email === '') {
            return null;
        }

        $key = 'form-email:'.($request->route()?->uri() ?? $request->path()).':'.hash('sha256', $email);
        $limit = max(1, (int) config('cms.forms.per_email_hour', 10));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json(['message' => 'You have sent this form several times already. Please try again later.'], 429);
        }
        RateLimiter::hit($key, 3600);

        return null;
    }

    private function tooManyLinks(Request $request): ?Response
    {
        $max = (int) config('cms.forms.max_links', 3);
        if ($max < 0) {
            return null;
        }

        $text = collect($request->except(['form_token', 'cf-turnstile-response', 'turnstile_token', 'altcha', 'signature', '_token']))
            ->flatten()->filter(fn ($v) => is_string($v))->implode("\n");

        return preg_match_all('#(https?://|www\.)#i', $text) > $max
            ? $this->refuse($request, 'links', "Please send no more than {$max} links in a message.")
            : null;
    }

    private function refuse(Request $request, string $reason, string $message = 'Your form could not be sent.'): Response
    {
        Log::notice('Public form refused: '.$reason, ['path' => $request->path(), 'ip' => $request->ip()]);

        return response()->json(['message' => $message], 422);
    }
}
