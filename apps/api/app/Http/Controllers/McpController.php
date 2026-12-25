<?php

namespace App\Http\Controllers;

use App\Access\Accounts;
use App\Mcp\Server;
use App\Security\ApiKeys;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The MCP connector's address: POST /api/mcp with "Authorization: Bearer <API key>".
 * See App\Mcp\Server for the protocol and App\Mcp\Tools for what it can do.
 */
class McpController extends Controller
{
    public function __construct(private Server $server) {}

    public function handle(Request $request)
    {
        abort_unless((bool) config('cms.mcp.enabled', true), 404);

        if (! $this->originAllowed($request)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32000, 'message' => 'This origin may not use the connector.']], 403);
        }

        $version = $request->header('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, Server::VERSIONS, true)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32000, 'message' => 'Unsupported MCP protocol version. Supported: '.implode(', ', Server::VERSIONS)]], 400);
        }

        if (RateLimiter::tooManyAttempts('mcp-bad-key:'.$request->ip(), 20)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32002, 'message' => 'Too many wrong keys from this address. Try again later.']], 429);
        }

        $key = ApiKeys::fromRequest($request);
        if (! $key) {
            // Count failed keys per address, so keys can't be guessed.
            RateLimiter::hit('mcp-bad-key:'.$request->ip(), 600);

            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'A valid API key is needed: Authorization: Bearer <key>.']], 401)
                ->header('WWW-Authenticate', 'Bearer realm="small-business-cms"');
        }

        $limit = max(1, (int) config('cms.mcp.per_minute', 60));
        if (RateLimiter::tooManyAttempts('mcp:'.$key['id'], $limit)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32002, 'message' => 'Too many requests for this key. Try again in a minute.']], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn('mcp:'.$key['id']));
        }
        RateLimiter::hit('mcp:'.$key['id'], 60);

        if (strlen($request->getContent()) > 1024 * 1024) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'The request is too large (1 MB at most).']], 413);
        }

        $message = json_decode($request->getContent(), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'The body is not valid JSON.']], 400);
        }

        $owner = Accounts::find($key['owner']);
        $key['owner_name'] = $owner['name'] ?? '';
        // Pages and other files record who changed them; the key's owner, with no session powers.
        $request->attributes->set('sbcms.account', $owner ? ['roles' => []] + $owner : null);

        $response = $this->server->handle($message, $key);

        return $response === null
            ? response('', 202)
            : response()->json($response, 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Only GET and DELETE reach here: there are no event streams or sessions to open or end. */
    public function other()
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32000, 'message' => 'Send JSON-RPC messages with POST.']], 405)->header('Allow', 'POST');
    }

    /**
     * Browsers send an Origin header; programs usually don't. A browser page may use the
     * connector only from the site itself or an origin listed in CMS_MCP_ALLOWED_ORIGINS,
     * which stops other websites (and DNS rebinding) from reaching it.
     */
    private function originAllowed(Request $request): bool
    {
        $origin = $request->header('Origin');
        if ($origin === null || $origin === '') {
            return true;
        }

        $allowed = array_filter(array_map('trim', explode(',', (string) config('cms.mcp.allowed_origins', ''))));
        foreach ([config('cms.site_url'), config('app.url')] as $own) {
            if ($own && ($parts = parse_url($own)) && isset($parts['scheme'], $parts['host'])) {
                $allowed[] = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            }
        }

        return in_array(rtrim($origin, '/'), $allowed, true);
    }
}
