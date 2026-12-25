<?php

namespace App\Http\Controllers;

use App\Support\SupportMail;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Inbound mail webhook: POST /api/support/inbound. Mail services post each mail that
 * reaches the support address. Three shapes are read: this app's own JSON (see README),
 * Postmark's inbound JSON and Mailgun's inbound form. The request must prove it comes from
 * your mail service: the secret in an X-Inbound-Secret header or as the password of HTTP
 * basic auth (CMS_SUPPORT_MAIL_WEBHOOK_SECRET), or Mailgun's signature (MAILGUN_SIGNING_KEY).
 */
class SupportMailController extends Controller
{
    public function inbound(Request $request)
    {
        abort_unless(SupportMail::enabled(), 404);
        abort_unless($this->trusted($request), 401, 'This request is not from your mail service.');

        return response()->json(SupportMail::ingest($this->mail($request), 'webhook'));
    }

    private function trusted(Request $request): bool
    {
        $secret = (string) config('cms.support_mail.webhook_secret');
        if (strlen($secret) >= 16) {
            $given = (string) ($request->header('X-Inbound-Secret') ?: $request->getPassword());
            if ($given !== '' && hash_equals($secret, $given)) {
                return true;
            }
        }

        $key = (string) config('services.mailgun.signing_key');
        $timestamp = (string) $request->input('timestamp');
        if ($key !== '' && ctype_digit($timestamp) && abs(time() - (int) $timestamp) < 900) {
            return hash_equals(hash_hmac('sha256', $timestamp.$request->input('token'), $key), (string) $request->input('signature'));
        }

        return false;
    }

    /** The request as a mail for SupportMail::ingest(). */
    private function mail(Request $request): array
    {
        // Postmark
        if ($request->has('FromFull') || $request->has('TextBody')) {
            $headers = collect($request->input('Headers', []))->mapWithKeys(fn ($h) => [strtolower((string) ($h['Name'] ?? '')) => (string) ($h['Value'] ?? '')])->all();

            return [
                'from_email' => $request->input('FromFull.Email', $request->input('From')),
                'from_name' => $request->input('FromFull.Name', $request->input('FromName')),
                'subject' => $request->input('Subject'),
                'text' => $request->input('StrippedTextReply') ?: $request->input('TextBody'),
                'html' => $request->input('HtmlBody'),
                'message_id' => $headers['message-id'] ?? $request->input('MessageID'),
                'in_reply_to' => $headers['in-reply-to'] ?? '',
                'references' => $headers['references'] ?? '',
                'headers' => $headers,
                'attachments' => collect($request->input('Attachments', []))->map(fn ($a) => [
                    'name' => $a['Name'] ?? '', 'type' => $a['ContentType'] ?? '', 'content' => base64_decode((string) ($a['Content'] ?? ''), true) ?: '',
                ])->all(),
            ];
        }

        // Mailgun
        if ($request->has('body-plain') || $request->has('sender')) {
            preg_match('/^(.*?)\s*<([^>]+)>$/', (string) $request->input('from'), $m);
            $headers = collect(json_decode((string) $request->input('message-headers', '[]'), true) ?: [])
                ->mapWithKeys(fn ($h) => is_array($h) && count($h) === 2 ? [strtolower((string) $h[0]) => (string) $h[1]] : [])->all();

            return [
                'from_email' => $m[2] ?? $request->input('sender'),
                'from_name' => trim($m[1] ?? '', ' "'),
                'subject' => $request->input('subject'),
                'text' => $request->input('stripped-text') ?: $request->input('body-plain'),
                'html' => $request->input('body-html'),
                'message_id' => $request->input('Message-Id', $headers['message-id'] ?? ''),
                'in_reply_to' => $request->input('In-Reply-To', $headers['in-reply-to'] ?? ''),
                'references' => $request->input('References', $headers['references'] ?? ''),
                'headers' => $headers,
                'attachments' => collect($request->allFiles())->flatten()->map(fn ($f) => [
                    'name' => $f->getClientOriginalName(), 'type' => (string) $f->getClientMimeType(), 'content' => (string) file_get_contents($f->getRealPath()),
                ])->all(),
            ];
        }

        // This app's own shape
        $data = $request->validate([
            'from_email' => ['required', 'string', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:1000'],
            'text' => ['nullable', 'string', 'max:200000'],
            'html' => ['nullable', 'string', 'max:500000'],
            'message_id' => ['nullable', 'string', 'max:500'],
            'in_reply_to' => ['nullable', 'string', 'max:2000'],
            'references' => ['nullable', 'string', 'max:5000'],
            'headers' => ['nullable', 'array'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*.name' => ['required', 'string', 'max:255'],
            'attachments.*.type' => ['nullable', 'string', 'max:255'],
            'attachments.*.content_base64' => ['required', 'string'],
        ]);
        $data['attachments'] = array_map(fn ($a) => ['name' => $a['name'], 'type' => $a['type'] ?? '', 'content' => base64_decode($a['content_base64'], true) ?: ''], $data['attachments'] ?? []);

        return Arr::except($data, []);
    }
}
