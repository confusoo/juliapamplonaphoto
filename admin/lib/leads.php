<?php
// Quote requests from /pedir-orcamento. Kept in the private data folder (never in
// portfolio.json, which content.php serves publicly) and listed in the Painel.
require_once __DIR__ . '/site.php';

const LEADS_STATUSES = ['novo' => 'Novo', 'respondido' => 'Respondido', 'marcado' => 'Marcado', 'concluido' => 'Concluído', 'arquivado' => 'Arquivado'];
const LEADS_RATE_MAX = 5;          // requests per address per hour
const LEADS_MIN_SECONDS = 3;       // a person takes longer than this to fill the form
const LEADS_KEEP_DAYS = 730;       // see /termos (privacy)

function leads_path(string $name): string { return store_dir() . '/' . $name; }

function leads_read_json(string $name, $default) {
    $data = json_decode((string)@file_get_contents(leads_path($name)), true);
    return is_array($data) ? $data : $default;
}

/** Run $fn(&$data) on one JSON file under an exclusive lock, then save it. */
function leads_locked(string $name, $default, callable $fn) {
    $lock = fopen(leads_path('.leads.lock'), 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('leads: busy');
    try {
        $data = leads_read_json($name, $default);
        $result = $fn($data);
        store_write_json(leads_path($name), $data);
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function leads_secret(): string {
    $path = leads_path('form-secret');
    $s = (string)@file_get_contents($path);
    if (strlen($s) < 32) {
        $s = bin2hex(random_bytes(32));
        file_put_contents($path, $s);
        @chmod($path, 0600);
    }
    return $s;
}

/** Hidden form token: when the form was shown, signed. */
function leads_form_token(?int $now = null): string {
    $t = (string)($now ?? time());
    return $t . '.' . substr(hash_hmac('sha256', $t, leads_secret()), 0, 32);
}

function leads_token_ok(string $token, ?int $now = null): bool {
    $now ??= time();
    if (!preg_match('/^(\d{9,11})\.([0-9a-f]{32})$/', $token, $m)) return false;
    if (!hash_equals(substr(hash_hmac('sha256', $m[1], leads_secret()), 0, 32), $m[2])) return false;
    $age = $now - (int)$m[1];
    return $age >= LEADS_MIN_SECONDS && $age <= 86400;
}

/** True if this address may send another request now (and counts this one). */
function leads_rate_ok(string $ip, ?int $now = null): bool {
    $now ??= time();
    $key = substr(hash_hmac('sha256', $ip, leads_secret()), 0, 20);   // never store the address itself
    return leads_locked('leads-rate.json', [], function (&$rate) use ($key, $now) {
        foreach ($rate as $k => $times) {
            $rate[$k] = array_values(array_filter((array)$times, fn($t) => $t > $now - 3600));
            if (!$rate[$k]) unset($rate[$k]);
        }
        if (count($rate[$key] ?? []) >= LEADS_RATE_MAX) return false;
        $rate[$key][] = $now;
        return true;
    });
}

function leads_clean(string $value, int $max, bool $multiline = false): string {
    $value = str_replace("\r\n", "\n", $value);
    $value = $multiline ? preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value) : preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    $value = preg_replace("/\n{3,}/", "\n\n", (string)$value);
    return mb_substr(trim((string)$value), 0, $max);
}

/**
 * Validate a submitted form. Returns [array $lead, array $errors] (errors keyed by field).
 * $services: slug => name
 */
function leads_validate(array $in, array $services): array {
    $lead = [
        'name' => leads_clean((string)($in['nome'] ?? ''), 120),
        'email' => leads_clean((string)($in['email'] ?? ''), 160),
        'phone' => leads_clean((string)($in['telefone'] ?? ''), 40),
        'service' => (string)($in['servico'] ?? ''),
        'package' => leads_clean((string)($in['pacote'] ?? ''), 60),
        'business' => leads_clean((string)($in['negocio'] ?? ''), 160),
        'place' => leads_clean((string)($in['local'] ?? ''), 160),
        'date' => leads_clean((string)($in['data'] ?? ''), 80),
        'dishes' => leads_clean((string)($in['pratos'] ?? ''), 20),
        'message' => leads_clean((string)($in['mensagem'] ?? ''), 3000, true),
        'story' => preg_match('/^[a-z0-9-]{1,60}$/', (string)($in['historia'] ?? '')) ? (string)$in['historia'] : '',
        'source' => substr(preg_replace('#[^a-z0-9:/._-]#', '', strtolower((string)($in['origem'] ?? ''))), 0, 80),
    ];
    $errors = [];
    if (mb_strlen($lead['name']) < 2) $errors['nome'] = 'Indique o seu nome.';
    if (!filter_var($lead['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Indique um email válido, para a Júlia lhe responder.';
    if ($lead['phone'] !== '' && !preg_match('/^[0-9 +().-]{6,40}$/', $lead['phone'])) $errors['telefone'] = 'Este número não parece certo.';
    if (!isset($services[$lead['service']])) $errors['servico'] = 'Escolha o tipo de fotografia.';
    if (mb_strlen($lead['message']) < 10) $errors['mensagem'] = 'Conte um pouco do que precisa (pelo menos uma frase).';
    if (!preg_match('/^[a-z0-9-]*$/', $lead['package'])) $lead['package'] = '';
    if ($lead['service'] !== 'restaurantes') $lead['dishes'] = '';
    return [$lead, $errors];
}

function leads_add(array $lead, ?int $now = null): array {
    $now ??= time();
    $lead = ['id' => 'p' . base_convert((string)$now, 10, 36) . bin2hex(random_bytes(3)), 'created' => gmdate('c', $now), 'status' => 'novo'] + $lead;
    leads_locked('leads.json', [], function (&$list) use ($lead, $now) {
        $list = array_values(array_filter($list, fn($l) => strtotime($l['created'] ?? '') > $now - LEADS_KEEP_DAYS * 86400));
        array_unshift($list, $lead);
    });
    return $lead;
}

function leads_list(): array { return leads_read_json('leads.json', []); }

function leads_set_status(string $id, string $status): bool {
    if (!isset(LEADS_STATUSES[$status])) return false;
    return leads_locked('leads.json', [], function (&$list) use ($id, $status) {
        foreach ($list as &$l) if (($l['id'] ?? '') === $id) { $l['status'] = $status; return true; }
        return false;
    });
}

/** Amount quoted to the client (whole euros; empty clears it). */
function leads_set_quote(string $id, $amount): bool {
    $amount = is_string($amount) ? trim($amount) : $amount;
    if ($amount !== '' && $amount !== null && (!is_numeric($amount) || (int)$amount != $amount || (int)$amount < 0 || (int)$amount > 1000000)) return false;
    return leads_locked('leads.json', [], function (&$list) use ($id, $amount) {
        foreach ($list as &$l) if (($l['id'] ?? '') === $id) {
            if ($amount === '' || $amount === null) unset($l['quote']); else $l['quote'] = (int)$amount;
            return true;
        }
        return false;
    });
}

/** Short reference shown to the visitor after sending, e.g. "JP-4K7Q2". */
function leads_reference(string $id): string { return 'JP-' . strtoupper(substr($id, -5)); }

function leads_delete(string $id): bool {
    return leads_locked('leads.json', [], function (&$list) use ($id) {
        $before = count($list);
        $list = array_values(array_filter($list, fn($l) => ($l['id'] ?? '') !== $id));
        return count($list) < $before;
    });
}

function leads_settings(): array { return leads_read_json('settings.json', []); }

function leads_set_email(string $email): bool {
    $email = trim($email);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    leads_locked('settings.json', [], function (&$s) use ($email) { if ($email === '') unset($s['leadsEmail']); else $s['leadsEmail'] = $email; });
    return true;
}

/** Email the request to the address set in the Painel. Returns true if handed to the mailer. */
function leads_notify(array $lead, string $serviceName): bool {
    $to = (string)(leads_settings()['leadsEmail'] ?? '');
    if ($to === '' || !function_exists('mail')) return false;
    $rows = [
        'Nome' => $lead['name'], 'Email' => $lead['email'], 'Telefone' => $lead['phone'], 'Serviço' => $serviceName,
        'Pacote' => $lead['package'], 'Negócio / marca' => $lead['business'], 'Local' => $lead['place'], 'Data' => $lead['date'],
        'Pratos (aprox.)' => $lead['dishes'],
        'História de referência' => $lead['story'] ? SITE_URL . '/historias/' . $lead['story'] : '',
        'Origem' => $lead['source'],
        'Referência' => leads_reference($lead['id']),
    ];
    $text = "Novo pedido de orçamento no site.\n\n";
    foreach ($rows as $k => $v) if ($v !== '') $text .= "$k: $v\n";
    $text .= "\nMensagem:\n" . $lead['message'] . "\n\nResponda a este email para falar diretamente com " . $lead['name'] . ".\nTodos os pedidos: " . SITE_URL . "/admin/\n";
    $host = parse_url(SITE_URL, PHP_URL_HOST) ?: 'juliapamplonaphoto.com';
    $headers = [
        'From: ' . mb_encode_mimeheader('Site Júlia Pamplona', 'UTF-8') . " <no-reply@$host>",
        'Reply-To: ' . str_replace(["\r", "\n"], '', $lead['email']),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $subject = mb_encode_mimeheader('Pedido de orçamento — ' . $serviceName . ' — ' . $lead['name'], 'UTF-8');
    return @mail($to, $subject, $text, implode("\r\n", $headers), "-fno-reply@$host");
}
