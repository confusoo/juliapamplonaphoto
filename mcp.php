<?php
// Read-only MCP server (Streamable HTTP, JSON responses) at /mcp.
// Lets AI agents ask about Júlia's work: who she is, what she photographs, where,
// how to get in touch, and the photos in the gallery. Nothing here can change the site.
require_once __DIR__ . '/admin/lib/site.php';

const MCP_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];
const MCP_SERVER = ['name' => 'juliapamplonaphoto', 'title' => 'Júlia Pamplona — Fotografia', 'version' => '1.0.0'];

function mcp_tools(): array {
    $readOnly = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    return [
        [
            'name' => 'get_photographer_info',
            'title' => 'Sobre a fotógrafa',
            'description' => 'Who Júlia Pamplona is: services (couples and weddings, portraits, food, visual identity), areas served (Margem Sul and Lisbon, Portugal), language, how to contact or book her, and links to her pages and profiles.',
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
            'annotations' => $readOnly + ['title' => 'Sobre a fotógrafa'],
        ],
        [
            'name' => 'list_portfolio',
            'title' => 'Portefólio',
            'description' => 'Photos currently shown in the portfolio gallery, newest first, each with title, caption, category, a description of the image and its URL. Optionally filter by category.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'category' => ['type' => 'string', 'description' => 'Category id to filter by. Leave empty for all.', 'enum' => array_values(array_merge([''], array_column(site_portfolio()['categories'] ?? [], 'id')))],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Maximum number of photos (default 30).'],
                ],
                'additionalProperties' => false,
            ],
            'annotations' => $readOnly + ['title' => 'Portefólio'],
        ],
        [
            'name' => 'get_page',
            'title' => 'Página em Markdown',
            'description' => 'The text of the website as Markdown: the whole home page, or only one section (about, process, contact).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => ['section' => ['type' => 'string', 'enum' => ['all', 'about', 'contact'], 'description' => 'Which part of the site (default all).']],
                'additionalProperties' => false,
            ],
            'annotations' => $readOnly + ['title' => 'Página em Markdown'],
        ],
    ];
}

function mcp_call(string $name, array $args): array {
    switch ($name) {
        case 'get_photographer_info':
            $info = site_info();
            return ['content' => [['type' => 'text', 'text' => json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'structuredContent' => $info];
        case 'list_portfolio':
            $category = (string)($args['category'] ?? '');
            $limit = max(1, min(100, (int)($args['limit'] ?? 30)));
            $photos = array_slice(site_photos(null, $category), 0, $limit);
            $data = ['count' => count($photos), 'photos' => $photos];
            return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'structuredContent' => $data];
        case 'get_page':
            $section = (string)($args['section'] ?? 'all');
            $md = match ($section) { 'about' => site_markdown('sobre'), 'contact' => site_markdown('contacto'), default => site_markdown() };
            return ['content' => [['type' => 'text', 'text' => $md]]];
    }
    throw new InvalidArgumentException("Unknown tool: $name");
}

/** One JSON-RPC message in, one response out (null for notifications). */
function mcp_handle(array $msg): ?array {
    $id = $msg['id'] ?? null;
    $method = (string)($msg['method'] ?? '');
    $isNotification = !array_key_exists('id', $msg);
    $ok = fn($result) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    $err = fn(int $code, string $message) => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    if (($msg['jsonrpc'] ?? '') !== '2.0' || $method === '') return $isNotification ? null : $err(-32600, 'Invalid Request');
    if ($isNotification) return null;   // notifications/initialized, cancelled, …
    $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];
    try {
        switch ($method) {
            case 'initialize':
                $asked = (string)($params['protocolVersion'] ?? '');
                return $ok([
                    'protocolVersion' => in_array($asked, MCP_VERSIONS, true) ? $asked : MCP_VERSIONS[0],
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => MCP_SERVER,
                    'instructions' => 'Read-only information about Júlia Pamplona, a photographer in Margem Sul and Lisbon (Portugal). Bookings and questions go through her Instagram: ' . SITE_INSTAGRAM,
                ]);
            case 'ping':
                return $ok(new stdClass());
            case 'tools/list':
                return $ok(['tools' => mcp_tools()]);
            case 'tools/call':
                $name = (string)($params['name'] ?? '');
                if (!in_array($name, array_column(mcp_tools(), 'name'), true)) return $err(-32602, "Unknown tool: $name");
                return $ok(mcp_call($name, is_array($params['arguments'] ?? null) ? $params['arguments'] : []));
            case 'resources/list':
                return $ok(['resources' => []]);
            case 'prompts/list':
                return $ok(['prompts' => []]);
        }
        return $err(-32601, "Method not found: $method");
    } catch (Throwable $e) {
        error_log('mcp: ' . $e->getMessage());
        return $err(-32603, 'Internal error');
    }
}

if (!defined('PAINEL_NO_RUN')) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Session-Id, Mcp-Protocol-Version');
    header('Cache-Control: no-store');
    header('X-LiteSpeed-Cache-Control: no-cache');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'OPTIONS') { http_response_code(204); exit; }
    if ($method !== 'POST') {
        // No server-to-client stream: point people (and agents) at the docs instead.
        http_response_code(405);
        header('Allow: POST, OPTIONS');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Use POST with JSON-RPC (MCP Streamable HTTP).', 'serverCard' => SITE_URL . '/.well-known/mcp/server-card.json'], JSON_UNESCAPED_SLASHES);
        exit;
    }
    $body = json_decode((string)file_get_contents('php://input'), true);
    header('Content-Type: application/json; charset=utf-8');
    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
        exit;
    }
    $batch = array_is_list($body) && $body;
    $replies = array_values(array_filter(array_map(fn($m) => is_array($m) ? mcp_handle($m) : ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid Request']], $batch ? $body : [$body])));
    if (!$replies) { http_response_code(202); exit; }   // only notifications
    echo json_encode($batch ? $replies : $replies[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
