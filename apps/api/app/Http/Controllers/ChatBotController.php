<?php

namespace App\Http\Controllers;

use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Twilio\Rest\Client;
use Twilio\Security\RequestValidator;

class ChatBotController extends Controller
{
    /**
     * Twilio WhatsApp webhook: replies with the GitHub profile named in the message.
     */
    public function listenToReplies(Request $request)
    {
        $this->ensureFromTwilio($request);

        $from = (string) $request->input('From');
        $username = trim((string) $request->input('Body'));

        // STOP and START change the sender's WhatsApp choice, as people expect.
        $word = strtoupper($username);
        if (in_array($word, ['STOP', 'UNSUBSCRIBE', 'START'], true)) {
            WhatsApp::choose($from, $word === 'START', 'whatsapp message');
            $this->sendWhatsAppMessage($word === 'START' ? 'You will get WhatsApp messages from us again. Send STOP to stop.' : 'You will not get any more WhatsApp messages from us. Send START to change your mind.', $from);

            return response()->noContent();
        }

        if (! preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/', $username)) {
            $this->sendWhatsAppMessage('Please send a valid GitHub username.', $from);

            return response()->noContent();
        }

        $response = Http::timeout(10)->get('https://api.github.com/users/'.rawurlencode($username));
        $github = $response->object();

        if ($response->successful()) {
            $message = "*Name:* {$github->name}\n";
            $message .= "*Bio:* {$github->bio}\n";
            $message .= "*Lives in:* {$github->location}\n";
            $message .= "*Number of Repos:* {$github->public_repos}\n";
            $message .= "*Followers:* {$github->followers} devs\n";
            $message .= "*Following:* {$github->following} devs\n";
            $message .= "*URL:* {$github->html_url}\n";
            $this->sendWhatsAppMessage($message, $from);
        } else {
            $this->sendWhatsAppMessage($github->message ?? 'User not found', $from);
        }

        return response()->noContent();
    }

    /**
     * Sends a WhatsApp message to a user through Twilio.
     */
    public function sendWhatsAppMessage(string $message, string $recipient)
    {
        $client = new Client(config('services.twilio.sid'), config('services.twilio.token'));

        return $client->messages->create($recipient, [
            'from' => 'whatsapp:'.config('services.twilio.whatsapp_from'),
            'body' => $message,
        ]);
    }

    /**
     * Rejects webhook calls that are not signed by Twilio with this account's auth token.
     */
    private function ensureFromTwilio(Request $request): void
    {
        $token = (string) config('services.twilio.token');
        $signature = (string) $request->header('X-Twilio-Signature');

        abort_if($token === '' || $signature === '', 403);

        $valid = (new RequestValidator($token))->validate($signature, $request->fullUrl(), $request->post());

        abort_unless($valid, 403);
    }
}
