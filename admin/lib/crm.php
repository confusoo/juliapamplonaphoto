<?php
// Clients and proposals. A proposal is a page the client opens with a private link
// (/proposta/{token}), reads, and accepts or declines; the Painel sees when it was
// opened and answered. Stored in MySQL (db.php).
require_once __DIR__ . '/leads.php';
require_once __DIR__ . '/services.php';

const PROPOSAL_STATUSES = ['rascunho' => 'Rascunho', 'enviada' => 'Enviada', 'vista' => 'Vista', 'aceite' => 'Aceite', 'recusada' => 'Recusada'];
const PROPOSAL_MAX_ITEMS = 30;

function crm_clean(string $value, int $max, bool $multiline = false): string { return leads_clean($value, $max, $multiline); }

// ---------- clients ----------
function clients_format(array $r, array $counts = []): array {
    return [
        'id' => (int)$r['id'], 'created' => db_iso($r['created_at']), 'updated' => db_iso($r['updated_at']),
        'name' => $r['name'], 'business' => $r['business'], 'email' => $r['email'], 'phone' => $r['phone'],
        'city' => $r['city'], 'service' => $r['service'], 'notes' => (string)$r['notes'],
    ] + $counts;
}

function clients_list(string $q = ''): array {
    $p = [];
    $where = '';
    if (trim($q) !== '') {
        $where = 'WHERE name LIKE ? OR business LIKE ? OR email LIKE ? OR phone LIKE ? OR city LIKE ?';
        $p = array_fill(0, 5, db_like(trim($q)));
    }
    $rows = db_all("SELECT * FROM clients $where ORDER BY updated_at DESC LIMIT 500", $p);
    $count = function (string $sql) { $out = []; foreach (db_all($sql) as $r) $out[(int)$r['c']] = (int)$r['n']; return $out; };
    $leads = $count('SELECT client_id AS c, COUNT(*) AS n FROM leads WHERE client_id IS NOT NULL GROUP BY client_id');
    $props = $count('SELECT client_id AS c, COUNT(*) AS n FROM proposals WHERE client_id IS NOT NULL GROUP BY client_id');
    $gals = $count('SELECT client_id AS c, COUNT(*) AS n FROM galleries WHERE client_id IS NOT NULL GROUP BY client_id');
    $value = [];
    foreach (db_all("SELECT client_id, items, discount FROM proposals WHERE client_id IS NOT NULL AND status = 'aceite'") as $r) {
        $value[(int)$r['client_id']] = ($value[(int)$r['client_id']] ?? 0) + proposals_total($r);
    }
    return array_map(fn($r) => clients_format($r, [
        'leads' => $leads[(int)$r['id']] ?? 0, 'proposals' => $props[(int)$r['id']] ?? 0,
        'galleries' => $gals[(int)$r['id']] ?? 0, 'value' => $value[(int)$r['id']] ?? 0,
    ]), $rows);
}

function clients_get(int $id): ?array {
    $r = db_one('SELECT * FROM clients WHERE id = ?', [$id]);
    if (!$r) return null;
    $c = clients_format($r);
    $c['leads'] = leads_list(['client' => $id]);
    $c['proposals'] = proposals_list(['client' => $id]);
    $c['galleries'] = array_values(array_filter(galleries_list_safe(), fn($g) => $g['clientId'] === $id));
    return $c;
}

/** Galleries live in galleries.php; clients only need the summary list. */
function galleries_list_safe(): array {
    require_once __DIR__ . '/galleries.php';
    return galleries_list();
}

/** Create (no id) or update a client. Returns [status, client|error]. */
function clients_save(array $in, string $user): array {
    $c = [
        'name' => crm_clean((string)($in['name'] ?? ''), 120),
        'business' => crm_clean((string)($in['business'] ?? ''), 160),
        'email' => crm_clean((string)($in['email'] ?? ''), 160),
        'phone' => crm_clean((string)($in['phone'] ?? ''), 40),
        'city' => crm_clean((string)($in['city'] ?? ''), 120),
        'service' => isset(SITE_SERVICES[$in['service'] ?? '']) ? (string)$in['service'] : '',
        'notes' => crm_clean((string)($in['notes'] ?? ''), 5000, true),
    ];
    if (mb_strlen($c['name']) < 2) return [422, 'Escreve o nome do cliente.'];
    if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) return [422, 'Este email não parece certo.'];
    if ($c['phone'] !== '' && !preg_match('/^[0-9 +().-]{6,40}$/', $c['phone'])) return [422, 'Este telefone não parece certo.'];
    $id = (int)($in['id'] ?? 0);
    if ($id) {
        if (!db_val('SELECT 1 FROM clients WHERE id = ?', [$id])) return [404, 'Este cliente já não existe.'];
        db_update('clients', $c + ['updated_at' => db_now()], 'id = ?', [$id]);
    } else {
        $id = (int)db_insert('clients', $c + ['created_at' => db_now(), 'updated_at' => db_now()]);
        activity_log($user, 'cliente_criado', 'Novo cliente: ' . $c['name'] . ($c['business'] ? ' (' . $c['business'] . ')' : ''), 'cliente', (string)$id);
    }
    return [200, clients_get($id)];
}

function clients_delete(int $id, string $user): bool {
    $name = db_val('SELECT name FROM clients WHERE id = ?', [$id]);
    if ($name === null) return false;
    db_tx(function () use ($id) {
        db_q('UPDATE leads SET client_id = NULL WHERE client_id = ?', [$id]);
        db_q('UPDATE proposals SET client_id = NULL WHERE client_id = ?', [$id]);
        db_q('UPDATE galleries SET client_id = NULL WHERE client_id = ?', [$id]);
        db_q('DELETE FROM clients WHERE id = ?', [$id]);
    });
    activity_log($user, 'cliente_apagado', 'Cliente apagado: ' . $name, 'cliente', (string)$id);
    return true;
}

/** The client for a request: the one with the same email, or a new one from the request's details. */
function clients_from_lead(string $leadId, string $user): ?int {
    $l = db_one('SELECT * FROM leads WHERE id = ?', [$leadId]);
    if (!$l) return null;
    if ($l['client_id']) return (int)$l['client_id'];
    $id = $l['email'] !== '' ? (int)db_val('SELECT id FROM clients WHERE LOWER(email) = LOWER(?) ORDER BY id LIMIT 1', [$l['email']]) : 0;
    if (!$id) {
        $id = (int)db_insert('clients', [
            'created_at' => db_now(), 'updated_at' => db_now(), 'name' => $l['name'] ?: 'Cliente', 'business' => $l['business'],
            'email' => $l['email'], 'phone' => $l['phone'], 'city' => $l['place'], 'service' => $l['service'], 'notes' => '',
        ]);
        activity_log($user, 'cliente_criado', 'Novo cliente a partir do pedido de ' . $l['name'], 'cliente', (string)$id);
    }
    db_update('leads', ['client_id' => $id, 'updated_at' => db_now()], 'id = ?', [$leadId]);
    leads_event($leadId, 'cliente', 'Ligado à ficha de cliente', $user, ['clientId' => $id]);
    return $id;
}

// ---------- proposals ----------
function proposals_items_clean($items): array {
    $out = [];
    foreach (array_slice(is_array($items) ? $items : [], 0, PROPOSAL_MAX_ITEMS) as $it) {
        if (!is_array($it)) continue;
        $name = crm_clean((string)($it['name'] ?? ''), 120);
        if ($name === '') continue;
        $qty = max(1, min(999, (int)($it['qty'] ?? 1)));
        $price = max(0, min(1000000, (int)round((float)str_replace(',', '.', (string)($it['price'] ?? 0)))));
        $out[] = ['name' => $name, 'description' => crm_clean((string)($it['description'] ?? ''), 600, true), 'qty' => $qty, 'price' => $price];
    }
    return $out;
}

/** Total in whole euros: items minus discount, never below zero. $p: a row (items JSON) or a formatted proposal. */
function proposals_total(array $p): int {
    $items = is_array($p['items'] ?? null) ? $p['items'] : (json_decode((string)($p['items'] ?? '[]'), true) ?: []);
    $sum = 0;
    foreach ($items as $it) $sum += max(1, (int)($it['qty'] ?? 1)) * max(0, (int)($it['price'] ?? 0));
    return max(0, $sum - max(0, (int)($p['discount'] ?? 0)));
}

function proposals_url(string $token): string { return SITE_URL . '/proposta/' . $token; }

function proposals_expired(array $r): bool {
    return !empty($r['valid_until']) && substr((string)$r['valid_until'], 0, 10) < gmdate('Y-m-d') && !in_array($r['status'], ['aceite', 'recusada'], true);
}

function proposals_format(array $r): array {
    $items = json_decode((string)($r['items'] ?? '[]'), true) ?: [];
    return [
        'id' => (int)$r['id'], 'token' => $r['token'], 'url' => proposals_url($r['token']),
        'created' => db_iso($r['created_at']), 'updated' => db_iso($r['updated_at']), 'createdBy' => $r['created_by'],
        'leadId' => $r['lead_id'], 'clientId' => $r['client_id'] !== null ? (int)$r['client_id'] : null,
        'clientName' => $r['client_name'], 'clientEmail' => $r['client_email'],
        'title' => $r['title'], 'intro' => (string)$r['intro'], 'items' => $items, 'discount' => (int)$r['discount'],
        'terms' => (string)$r['terms'], 'validUntil' => $r['valid_until'] ? substr((string)$r['valid_until'], 0, 10) : null,
        'status' => $r['status'], 'expired' => proposals_expired($r),
        'sentAt' => db_iso($r['sent_at']), 'viewedAt' => db_iso($r['viewed_at']), 'views' => (int)$r['views'],
        'answeredAt' => db_iso($r['answered_at']), 'answerName' => $r['answer_name'], 'answerNote' => (string)$r['answer_note'],
        'total' => proposals_total(['items' => $items, 'discount' => $r['discount']]),
    ];
}

function proposals_list(array $f = []): array {
    $where = ['1 = 1'];
    $p = [];
    if (!empty($f['client'])) { $where[] = 'client_id = ?'; $p[] = (int)$f['client']; }
    if (!empty($f['lead'])) { $where[] = 'lead_id = ?'; $p[] = (string)$f['lead']; }
    if (!empty($f['status']) && isset(PROPOSAL_STATUSES[$f['status']])) { $where[] = 'status = ?'; $p[] = $f['status']; }
    return array_map('proposals_format', db_all('SELECT * FROM proposals WHERE ' . implode(' AND ', $where) . ' ORDER BY updated_at DESC LIMIT 500', $p));
}

function proposals_get(int $id): ?array {
    $r = db_one('SELECT * FROM proposals WHERE id = ?', [$id]);
    return $r ? proposals_format($r) : null;
}

function proposals_row_by_token(string $token): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{16,40}$/', $token)) return null;
    return db_one('SELECT * FROM proposals WHERE token = ?', [$token]);
}

/** A starting line for a package: its name, what it includes and the "a partir de" price. */
function proposals_item_for_package(string $packageId): ?array {
    foreach (SITE_SERVICES as $s) foreach ($s['packages'] as $pk) {
        if ($pk['id'] !== $packageId) continue;
        return ['name' => $s['name'] . ' — ' . $pk['name'], 'description' => implode("\n", $pk['items']), 'qty' => 1, 'price' => (int)(services_price(store_read(), $pk['id']) ?? 0)];
    }
    return null;
}

/** A new proposal's starting values, from a request (its package, the client's details) or a client. Not saved. */
function proposals_draft(string $leadId = '', int $clientId = 0, string $packageId = ''): array {
    $b = crm_business();
    $d = ['leadId' => null, 'clientId' => $clientId ?: null, 'clientName' => '', 'clientEmail' => '', 'title' => 'Proposta de fotografia',
        'intro' => '', 'items' => [], 'discount' => 0, 'terms' => (string)$b['terms'], 'validUntil' => gmdate('Y-m-d', time() + 30 * 86400)];
    $service = '';
    $business = '';
    $first = '';
    if ($leadId !== '' && ($l = db_one('SELECT * FROM leads WHERE id = ?', [$leadId]))) {
        $d['leadId'] = $l['id'];
        $d['clientId'] = $l['client_id'] ? (int)$l['client_id'] : $d['clientId'];
        $d['clientName'] = $l['business'] ? $l['business'] . ' — ' . $l['name'] : $l['name'];
        $d['clientEmail'] = $l['email'];
        [$service, $business, $first] = [$l['service'], $l['business'], $l['name']];
        if ($packageId === '') $packageId = (string)$l['package'];
    } elseif ($clientId && ($c = db_one('SELECT * FROM clients WHERE id = ?', [$clientId]))) {
        $d['clientName'] = $c['business'] ? $c['business'] . ' — ' . $c['name'] : $c['name'];
        $d['clientEmail'] = $c['email'];
        [$service, $business, $first] = [$c['service'], $c['business'], $c['name']];
    }
    $first = explode(' ', trim($first))[0] ?? '';
    if ($first !== '') {
        $d['intro'] = "Olá $first,\n\nObrigada pelo seu pedido! Preparei esta proposta a pensar no que me contou"
            . ($business ? " sobre $business" : '') . ".\nSe quiser ajustar alguma coisa, é só dizer.";
    }
    if (isset(SITE_SERVICES[$service])) $d['title'] = SITE_SERVICES[$service]['name'] . ($business ? ' — ' . $business : '');
    if ($packageId !== '' && ($it = proposals_item_for_package($packageId))) $d['items'][] = $it;
    if (!$d['items'] && isset(SITE_SERVICES[$service]) && SITE_SERVICES[$service]['packages']) {
        $d['items'][] = proposals_item_for_package(SITE_SERVICES[$service]['packages'][0]['id']);
    }
    if (!$d['items']) $d['items'][] = ['name' => 'Sessão fotográfica', 'description' => '', 'qty' => 1, 'price' => 0];
    return $d;
}

/** Create (no id) or update. Returns [status, proposal|error]. */
function proposals_save(array $in, string $user): array {
    $id = (int)($in['id'] ?? 0);
    $row = [
        'lead_id' => preg_match('/^[a-z0-9]{1,32}$/', (string)($in['leadId'] ?? '')) ? (string)$in['leadId'] : null,
        'client_id' => !empty($in['clientId']) ? (int)$in['clientId'] : null,
        'client_name' => crm_clean((string)($in['clientName'] ?? ''), 160),
        'client_email' => crm_clean((string)($in['clientEmail'] ?? ''), 160),
        'title' => crm_clean((string)($in['title'] ?? ''), 160),
        'intro' => crm_clean((string)($in['intro'] ?? ''), 4000, true),
        'items' => json_encode(proposals_items_clean($in['items'] ?? []), JSON_UNESCAPED_UNICODE),
        'discount' => max(0, min(1000000, (int)($in['discount'] ?? 0))),
        'terms' => crm_clean((string)($in['terms'] ?? ''), 6000, true),
        'valid_until' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['validUntil'] ?? '')) ? (string)$in['validUntil'] : null,
    ];
    if ($row['client_email'] !== '' && !filter_var($row['client_email'], FILTER_VALIDATE_EMAIL)) return [422, 'O email do cliente não parece certo.'];
    if ($row['lead_id'] && !db_val('SELECT 1 FROM leads WHERE id = ?', [$row['lead_id']])) $row['lead_id'] = null;
    if ($row['client_id'] && !db_val('SELECT 1 FROM clients WHERE id = ?', [$row['client_id']])) $row['client_id'] = null;
    if ($row['lead_id'] && $row['client_name'] === '') {
        $l = db_one('SELECT name, email, business FROM leads WHERE id = ?', [$row['lead_id']]);
        $row['client_name'] = $l['business'] ? $l['business'] . ' — ' . $l['name'] : $l['name'];
        if ($row['client_email'] === '') $row['client_email'] = $l['email'];
    }
    if ($row['title'] === '') $row['title'] = 'Proposta de fotografia';
    if ($id) {
        $cur = db_one('SELECT status FROM proposals WHERE id = ?', [$id]);
        if (!$cur) return [404, 'Esta proposta já não existe.'];
        if (in_array($cur['status'], ['aceite', 'recusada'], true)) return [409, 'Esta proposta já foi respondida — cria uma nova para mudar valores.'];
        db_update('proposals', $row + ['updated_at' => db_now()], 'id = ?', [$id]);
    } else {
        $id = (int)db_insert('proposals', $row + ['token' => db_token(18), 'created_at' => db_now(), 'updated_at' => db_now(), 'created_by' => $user, 'status' => 'rascunho']);
        activity_log($user, 'proposta_criada', 'Nova proposta: ' . $row['title'] . ($row['client_name'] ? ' para ' . $row['client_name'] : ''), 'proposta', (string)$id);
        if ($row['lead_id']) leads_event($row['lead_id'], 'proposta', 'Proposta criada: ' . $row['title'], $user, ['proposalId' => $id]);
    }
    return [200, proposals_get($id)];
}

/** Júlia sent the link: the proposal counts as sent and the request moves to "Proposta enviada". */
function proposals_mark_sent(int $id, string $user): bool {
    $r = db_one('SELECT * FROM proposals WHERE id = ?', [$id]);
    if (!$r) return false;
    if ($r['status'] === 'rascunho') db_update('proposals', ['status' => 'enviada', 'sent_at' => db_now(), 'updated_at' => db_now()], 'id = ?', [$id]);
    if ($r['lead_id']) {
        $st = db_val('SELECT status FROM leads WHERE id = ?', [$r['lead_id']]);
        if (in_array($st, ['novo', 'respondido'], true)) leads_set_status($r['lead_id'], 'proposta', $user);
        leads_event($r['lead_id'], 'proposta', 'Proposta enviada: ' . $r['title'], $user, ['proposalId' => $id]);
    }
    activity_log($user, 'proposta_enviada', 'Proposta enviada: ' . $r['title'] . ($r['client_name'] ? ' — ' . $r['client_name'] : ''), 'proposta', (string)$id);
    return true;
}

function proposals_delete(int $id, string $user): bool {
    $t = db_val('SELECT title FROM proposals WHERE id = ?', [$id]);
    if ($t === null) return false;
    db_q('DELETE FROM proposals WHERE id = ?', [$id]);
    activity_log($user, 'proposta_apagada', 'Proposta apagada: ' . $t, 'proposta', (string)$id);
    return true;
}

/** The client opened the link. Not counted when Júlia previews it from the Painel. */
function proposals_viewed(array $r): void {
    $first = !$r['viewed_at'];
    db_update('proposals', [
        'views' => (int)$r['views'] + 1,
        'viewed_at' => $r['viewed_at'] ?: db_now(),
        'status' => $r['status'] === 'enviada' ? 'vista' : $r['status'],
    ], 'id = ?', [$r['id']]);
    if ($first) {
        activity_log('cliente', 'proposta_vista', ($r['client_name'] ?: 'O cliente') . ' abriu a proposta «' . $r['title'] . '»', 'proposta', (string)$r['id']);
        if ($r['lead_id']) leads_event($r['lead_id'], 'proposta', 'O cliente abriu a proposta', 'cliente', ['proposalId' => (int)$r['id']]);
    }
}

/** Accept or decline from the proposal page. Returns an error message or null. */
function proposals_answer(array $r, bool $accept, string $name, string $note = ''): ?string {
    if (in_array($r['status'], ['aceite', 'recusada'], true)) return 'Esta proposta já foi respondida.';
    if ($r['status'] === 'rascunho') return 'Esta proposta ainda não está disponível.';
    if (proposals_expired($r)) return 'Esta proposta expirou. Peça uma nova à Júlia.';
    $name = crm_clean($name, 120);
    if ($accept && mb_strlen($name) < 2) return 'Escreva o seu nome para confirmar.';
    $note = crm_clean($note, 2000, true);
    db_update('proposals', ['status' => $accept ? 'aceite' : 'recusada', 'answered_at' => db_now(), 'answer_name' => $name, 'answer_note' => $note, 'updated_at' => db_now()], 'id = ?', [$r['id']]);
    $who = $name ?: ($r['client_name'] ?: 'O cliente');
    $total = number_format(proposals_total($r), 0, ',', ' ') . ' €';
    activity_log('cliente', $accept ? 'proposta_aceite' : 'proposta_recusada', $who . ($accept ? ' aceitou' : ' recusou') . ' a proposta «' . $r['title'] . '» (' . $total . ')', 'proposta', (string)$r['id']);
    if ($r['lead_id']) {
        leads_event($r['lead_id'], 'proposta', ($accept ? 'Proposta aceite por ' : 'Proposta recusada por ') . $who . ($note ? ": «{$note}»" : ''), 'cliente', ['proposalId' => (int)$r['id']]);
        $st = db_val('SELECT status FROM leads WHERE id = ?', [$r['lead_id']]);
        if ($accept && in_array($st, ['novo', 'respondido', 'proposta'], true)) {
            leads_set_status($r['lead_id'], 'marcado', 'cliente');
            leads_set_quote($r['lead_id'], proposals_total($r), 'cliente');
        }
    }
    $to = (string)(leads_settings()['leadsEmail'] ?? '');
    if ($to !== '') {
        leads_mail($to, ($accept ? 'Proposta aceite — ' : 'Proposta recusada — ') . $r['title'],
            $who . ($accept ? " aceitou a proposta «{$r['title']}» ($total)." : " recusou a proposta «{$r['title']}».") . ($note ? "\n\nMensagem:\n$note" : '')
            . "\n\nVer no painel: " . SITE_URL . '/admin/#/propostas/' . $r['id'] . "\n", (string)$r['client_email']);
    }
    return null;
}

// ---------- business details and reply templates (Definições) ----------
function crm_business(): array {
    return (array)settings_get('business', []) + ['name' => 'Júlia Pamplona Fotografia', 'email' => '', 'phone' => '', 'nif' => '', 'address' => '', 'terms' => '', 'vatNote' => ''];
}

function crm_set_business(array $in): ?string {
    $b = [
        'name' => crm_clean((string)($in['name'] ?? ''), 120) ?: 'Júlia Pamplona Fotografia',
        'email' => crm_clean((string)($in['email'] ?? ''), 160),
        'phone' => crm_clean((string)($in['phone'] ?? ''), 40),
        'nif' => crm_clean((string)($in['nif'] ?? ''), 20),
        'address' => crm_clean((string)($in['address'] ?? ''), 300, true),
        'terms' => crm_clean((string)($in['terms'] ?? ''), 6000, true),
        'vatNote' => crm_clean((string)($in['vatNote'] ?? ''), 200),
    ];
    if ($b['email'] !== '' && !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) return 'Este email não parece certo.';
    if ($b['phone'] !== '' && !preg_match('/^[0-9 +().-]{6,40}$/', $b['phone'])) return 'Este telefone não parece certo.';
    settings_set('business', $b);
    return null;
}

/** Reply templates per service. {nome} {negocio} {servico} {referencia} are filled in by the Painel. */
function crm_templates_default(): array {
    $sign = "\n\nAté breve,\nJúlia Pamplona\njuliapamplonaphoto.com";
    return [
        'restaurantes' => ['subject' => 'Fotografia para {negocio} — Júlia Pamplona', 'body' => "Olá {nome},\n\nObrigada pelo seu pedido ({referencia})! Fico muito contente por pensar em mim para fotografar {negocio}.\n\nPara preparar uma proposta à medida, pode dizer-me:\n— quantos pratos quer fotografar, mais ou menos;\n— se precisa também de fotos do espaço e da equipa;\n— onde vão ser usadas (menu, apps de entrega, Google, redes sociais).\n\nSe preferir, combinamos uma visita rápida ao espaço antes da sessão." . $sign],
        'casais' => ['subject' => 'A vossa sessão — Júlia Pamplona', 'body' => "Olá {nome},\n\nObrigada pela mensagem ({referencia})! Adorei saber um pouco mais sobre vocês.\n\nPara preparar tudo, podem contar-me a data (ou a época) que têm em mente, o local e o que gostavam de guardar destas fotografias?\n\nDepois envio uma proposta com tudo explicado." . $sign],
        'retratos' => ['subject' => 'A sua sessão de retrato — Júlia Pamplona', 'body' => "Olá {nome},\n\nObrigada pelo seu pedido ({referencia})!\n\nPara preparar a sessão, conte-me para que vão servir as fotografias (pessoal, site, LinkedIn, imprensa…) e se já tem um local em mente.\n\nDepois envio uma proposta à medida." . $sign],
        'visual' => ['subject' => 'Imagens para {negocio} — Júlia Pamplona', 'body' => "Olá {nome},\n\nObrigada pelo seu pedido ({referencia})!\n\nPara perceber melhor o projeto, pode contar-me um pouco sobre a marca, onde vão ser usadas as imagens e se há uma data para o lançamento?\n\nCom isso preparo uma proposta à medida." . $sign],
        'outro' => ['subject' => 'O seu pedido — Júlia Pamplona', 'body' => "Olá {nome},\n\nObrigada pela sua mensagem ({referencia})!\n\nConte-me um pouco mais sobre o que procura, para eu preparar uma proposta à medida." . $sign],
    ];
}

function crm_templates(): array {
    $saved = (array)settings_get('templates', []);
    $out = [];
    foreach (crm_templates_default() as $k => $def) {
        $t = is_array($saved[$k] ?? null) ? $saved[$k] : [];
        $out[$k] = ['subject' => (string)($t['subject'] ?? '') ?: $def['subject'], 'body' => (string)($t['body'] ?? '') ?: $def['body'], 'custom' => !empty($t)];
    }
    return $out;
}

function crm_set_template(string $key, string $subject, string $body): bool {
    if (!isset(crm_templates_default()[$key])) return false;
    $saved = (array)settings_get('templates', []);
    $subject = crm_clean($subject, 200);
    $body = crm_clean($body, 6000, true);
    if ($subject === '' && $body === '') unset($saved[$key]);
    else $saved[$key] = ['subject' => $subject, 'body' => $body];
    settings_set('templates', $saved);
    return true;
}
