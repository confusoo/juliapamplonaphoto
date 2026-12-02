<?php
header('Cache-Control: no-store');
if (empty($_SERVER['REMOTE_USER']) && empty($_SERVER['REDIRECT_REMOTE_USER'])) {
    http_response_code(403);
    exit('No hPanel, protege a pasta public_html/admin com uma palavra-passe para ativar o editor.');
}

header('Content-Type: application/json; charset=utf-8');
function failEdit($code, $message) {
    http_response_code($code);
    exit(json_encode(['error' => $message]));
}
$root = dirname(__DIR__);
$path = $root . '/portfolio.json';
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $raw = file_get_contents($path);
    exit(json_encode(['revision' => hash('sha256', $raw), 'portfolio' => json_decode($raw)]));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_PORTFOLIO_EDIT'] ?? '') !== '1') failEdit(403, 'Pedido inválido.');
$lock = fopen(__DIR__ . '/.publish.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) failEdit(503, 'Tenta novamente.');
if (empty($_POST['revision'])) failEdit(413, 'O envio é demasiado grande. Envia menos imagens de cada vez.');
if ($_POST['revision'] !== hash_file('sha256', $path)) failEdit(409, 'O site mudou noutra janela. Recarrega antes de voltar a editar.');
$data = json_decode($_POST['portfolio'] ?? '', true);
if (empty($data['projects']) || !is_array($data['projects']) || !is_array($data['categories'] ?? null)) failEdit(422, 'Galeria inválida.');
if ((int)($_POST['uploads'] ?? -1) !== count($_FILES)) failEdit(413, 'Envia menos fotografias de cada vez.');
$created = [];
$published = false;
register_shutdown_function(function() use (&$created, &$published) {
    if (!$published) foreach ($created as $file) if (is_file($file)) unlink($file);
});
foreach ($data['projects'] as &$project) {
    $upload = $_FILES['photo_' . $project['id']] ?? null;
    if ($upload) {
        if ($upload['error'] !== UPLOAD_ERR_OK) failEdit(422, 'Não foi possível carregar a imagem.');
        $type = @getimagesize($upload['tmp_name'])['mime'] ?? '';
        $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        if (!isset($extensions[$type])) failEdit(422, 'Formato de imagem inválido.');
        $relative = 'assets/' . bin2hex(random_bytes(16)) . '.' . $extensions[$type];
        if (!move_uploaded_file($upload['tmp_name'], $root . '/' . $relative)) failEdit(500, 'Falha ao guardar a fotografia.');
        $created[] = $root . '/' . $relative;
        $project['image'] = $relative;
    }
    foreach (['hero','about'] as $name) {
        if ($project['id'] === ($_POST[$name] ?? null)) {
            $data[$name . 'Image'] = $project['image'];
            $data[$name . 'Alt'] = $project['alt'] ?? '';
        }
    }
}
unset($project);
$tmp = tempnam($root, '.portfolio-');
if (!$tmp) failEdit(500,'Falha ao criar o ficheiro.');
$created[] = $tmp;
$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false || file_put_contents($tmp, $json) === false || !chmod($tmp, 0644) || !rename($tmp, $path)) failEdit(500,'Falha ao publicar.');
$published = true;
echo '{"ok":true}';
