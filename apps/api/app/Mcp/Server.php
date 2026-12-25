<?php

namespace App\Mcp;

use App\Security\PromptGuard;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A Model Context Protocol server over Streamable HTTP, without sessions: every request is
 * one JSON-RPC message answered with one JSON response. It handles initialize, ping,
 * tools/list and tools/call (see App\Mcp\Tools), and answers resources and prompts with
 * empty lists.
 */
final class Server
{
    public const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    public function __construct(private Tools $tools) {}

    /** @return array|null the JSON-RPC response, or null for a notification */
    public function handle(mixed $message, array $key): ?array
    {
        if (! is_array($message) || array_is_list($message)) {
            return $this->error(null, -32600, 'Send one JSON-RPC request per HTTP request.');
        }

        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;

        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
            return $this->error($id, -32600, 'Invalid JSON-RPC request.');
        }

        // Notifications (no id) need no answer.
        if (! array_key_exists('id', $message)) {
            return null;
        }

        if (! is_string($id) && ! is_int($id)) {
            return $this->error(null, -32600, 'The request id must be a string or a number.');
        }

        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($method) {
            'initialize' => $this->result($id, $this->initialize($params)),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => array_values(array_map(
                fn ($name) => Tools::describe($name, $this->tools->all()[$name]),
                array_keys($this->tools->forKey($key)),
            ))]),
            'tools/call' => $this->call($id, $params, $key),
            'resources/list' => $this->result($id, ['resources' => []]),
            'resources/templates/list' => $this->result($id, ['resourceTemplates' => []]),
            'prompts/list' => $this->result($id, ['prompts' => []]),
            default => $this->error($id, -32601, "Unknown method {$method}."),
        };
    }

    private function initialize(array $params): array
    {
        $asked = (string) ($params['protocolVersion'] ?? '');

        return [
            'protocolVersion' => in_array($asked, self::VERSIONS, true) ? $asked : self::VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'small-business-cms', 'title' => config('app.name').' CMS', 'version' => '1.0.0'],
            'instructions' => PromptGuard::SERVER_NOTICE,
        ];
    }

    private function call(int|string $id, array $params, array $key): array
    {
        $name = (string) ($params['name'] ?? '');
        $tools = $this->tools->all();
        $args = $params['arguments'] ?? [];

        if (! isset($tools[$name])) {
            return $this->error($id, -32602, "Unknown tool {$name}.");
        }

        $tool = $tools[$name];

        if (! isset($this->tools->forKey($key)[$name])) {
            Audit::write($key, $name, false, 'scope');

            return $this->toolError($id, "This API key does not have the {$tool['scope']} scope that {$name} needs.");
        }

        if (! is_array($args) || ($args !== [] && array_is_list($args))) {
            return $this->error($id, -32602, 'Tool arguments must be an object.');
        }

        $unknown = array_diff(array_keys($args), array_keys($tool['schema']));
        if ($unknown) {
            return $this->toolError($id, 'Unknown argument: '.implode(', ', $unknown));
        }

        if (empty($tool['read'])) {
            $limit = max(1, (int) config('cms.mcp.writes_per_minute', 20));
            if (RateLimiter::tooManyAttempts('mcp-write:'.$key['id'], $limit)) {
                return $this->toolError($id, 'Too many changes from this key. Wait a minute and try again.');
            }
            RateLimiter::hit('mcp-write:'.$key['id'], 60);
        }

        try {
            $args = Validator::make($args, $tool['rules'])->validate() + array_intersect_key($args, $tool['schema']);
            $this->limitLinks($args, $tool['links'] ?? []);

            $out = ($tool['run'])($args, $key);
            $wrapped = PromptGuard::wrap($out['data'], $out['source']);
            Audit::write($key, $name, true, null, isset($wrapped['injection_warnings']));

            return $this->result($id, [
                'content' => [['type' => 'text', 'text' => json_encode($wrapped, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
                'structuredContent' => $wrapped,
                'isError' => false,
            ]);
        } catch (ValidationException $e) {
            Audit::write($key, $name, false, 'invalid');

            return $this->toolError($id, implode(' ', $e->validator->errors()->all()));
        } catch (HttpExceptionInterface $e) {
            Audit::write($key, $name, false, (string) $e->getStatusCode());

            return $this->toolError($id, $e->getMessage() ?: 'Not found.');
        } catch (\Throwable $e) {
            Log::error("MCP tool {$name} failed: ".$e->getMessage());
            Audit::write($key, $name, false, 'error');

            return $this->toolError($id, 'The tool failed on the server.');
        }
    }

    /** Messages sent in the business's name may carry only a few links. */
    private function limitLinks(array $args, array $fields): void
    {
        $max = (int) config('cms.forms.max_links', 3);
        $text = implode("\n", array_map(fn ($f) => (string) ($args[$f] ?? ''), $fields));

        if ($fields && $max >= 0 && preg_match_all('#(https?://|www\.)#i', $text) > $max) {
            throw ValidationException::withMessages(['message' => "Use no more than {$max} links."]);
        }
    }

    private function result(int|string $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function toolError(int|string $id, string $message): array
    {
        return $this->result($id, ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true]);
    }

    private function error(int|string|null $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
