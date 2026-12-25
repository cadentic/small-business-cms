<?php

namespace App\Http\Controllers\Builder;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Mcp\Audit;
use App\Security\ApiKeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** The API keys screen: issue, list and revoke keys, and see the connector's latest calls. */
class ApiKeyController extends Controller
{
    public function index()
    {
        return response()->json([
            'keys' => ApiKeys::all(),
            'scopes' => ApiKeys::SCOPES,
            'calls' => Audit::latest(50),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scopes' => ['present', 'array'],
            'scopes.*' => ['string'],
            'days' => ['nullable', 'integer', 'min:1', 'max:730'],
        ]);

        $owner = Access::account();
        abort_if(empty($owner['ref']), 409, 'Sign in again before making an API key.');

        $made = ApiKeys::issue($owner, $data['name'], $data['scopes'], $data['days'] ?? 90);
        Log::notice('API key issued', ['key' => $made['record']['id'], 'by' => $owner['ref'], 'scopes' => $data['scopes']]);

        return response()->json($made, 201);
    }

    public function destroy(string $key)
    {
        abort_unless(ApiKeys::revoke($key), 404, 'Key not found or already revoked.');
        Log::notice('API key revoked', ['key' => $key, 'by' => Access::account()['ref'] ?? null]);

        return response()->noContent();
    }
}
