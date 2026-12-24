<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Support\WhatsApp;
use Illuminate\Http\Request;

/**
 * The WhatsApp opt-in page. A number's choice can only be read or changed by someone who
 * proved it is theirs: a code texted to it in this session, or a signed-in account with it.
 */
class WhatsAppController extends Controller
{
    public function show(Request $request)
    {
        $phone = $this->ownPhone($request);

        return response()->json([
            'phone' => $phone,
            'opted_in' => $phone ? (bool) (WhatsApp::find($phone)['opted_in'] ?? false) : null,
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ()-]{6,20}$/'],
            'opted_in' => ['required', 'boolean'],
        ]);

        $phone = WhatsApp::normalise($data['phone']);
        abort_unless($phone !== '' && $phone === $this->ownPhone($request), 403, 'Confirm this number with the code we text you first.');

        $account = Access::account();
        $record = WhatsApp::choose($phone, (bool) $data['opted_in'], 'website', $request->ip(), $account['ref'] ?? null);

        return response()->json(['phone' => $phone, 'opted_in' => $record['opted_in']]);
    }

    /** Staff list of choices, newest first. */
    public function index()
    {
        return response()->json(array_map(fn ($r) => collect($r)->except('history')->all() + ['changes' => count($r['history'] ?? [])], WhatsApp::all()));
    }

    /** The number this visitor has shown is theirs, if any. */
    private function ownPhone(Request $request): ?string
    {
        $verified = WhatsApp::normalise((string) $request->session()->get('verified_mobile'));
        if ($verified !== '') {
            return $verified;
        }

        $account = Access::account();
        $mobile = WhatsApp::normalise((string) ($account['mobile'] ?? ''));

        return ($account && $account['kind'] !== 'staff' && $mobile !== '') ? $mobile : null;
    }
}
