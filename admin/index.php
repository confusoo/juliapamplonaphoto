<?php
header('Cache-Control: no-store');
if (empty($_SERVER['REMOTE_USER']) && empty($_SERVER['REDIRECT_REMOTE_USER'])) {
    http_response_code(403);
    exit('No hPanel, protege a pasta public_html/admin com uma palavra-passe para ativar o editor.');
}
?>
<!doctype html>
<html lang="pt-PT">
<head>
  <base href="../">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101c1b">
  <title>Editar portefólio — Júlia Pamplona</title>
  <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="manage.css">
  <script defer src="page-copy.js"></script>
  <script defer src="admin/editor.js"></script>
<style>#page-copy{margin:2rem 0}#page-copy details{border-bottom:1px solid #acb6aa;padding:.8rem 0}#page-copy summary{cursor:pointer;font-weight:600}#page-copy label{display:grid;gap:.4rem;margin:.75rem 0;max-width:45rem}#page-copy textarea,#page-copy select{font:inherit;padding:.6rem}#page-copy textarea{resize:vertical;min-height:4rem}</style></head>
<body>
  <header class="manager-header"><a class="brand" href="index.html">j<span>/</span>p<span class="brand-dot">.</span></a><span>ÁREA DE EDIÇÃO</span><a class="back-link" href="index.html">Voltar ao portefólio <span>↗</span></a></header>
  <main class="manager-shell">
    <section class="manager-intro">
      <p class="eyebrow">JÚLIA PAMPLONA · CONTEÚDO DO SITE</p>
      <h1>O portefólio<br>é <em>teu para compor.</em></h1>
      <p class="intro-copy">Escolhe as imagens e ajusta o texto. Guardar publica as alterações no site.</p>
    </section>

    

    <div class="manager-toolbar">
      <div><p class="eyebrow">02 / GALERIA</p><h2>As tuas fotografias <span id="project-count">—</span></h2></div>
      <div class="toolbar-actions"><label class="button button-light" for="add-images">＋ Adicionar fotografias</label><input id="add-images" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden><button class="button button-green" id="save-project" disabled>Guardar alterações</button></div>
    </div>

    <section id="page-copy" hidden><h2>Texto e alinhamento</h2><p>Escolhe uma secção. Usa uma nova linha para quebrar o texto e *asteriscos* para dar ênfase.</p><div id="copy-fields"></div></section>
    <div class="manager-grid">
      <section class="project-list" id="project-list" aria-label="Lista de fotografias"></section>
      <aside class="settings-panel">
        <p class="eyebrow">03 / DESTAQUES</p>
        <h2>Imagens principais</h2>
        <p>Escolhe uma fotografia da galeria para a capa e outra para a secção sobre.</p>
        <label for="hero-image">Capa do site</label><select id="hero-image" disabled></select>
        <label for="about-image">Secção “Sobre”</label><select id="about-image" disabled></select>
        <button class="text-button" id="add-category" disabled>＋ Adicionar categoria</button>
        <div class="category-list" id="category-list"></div>
        <div class="tip-card"><span>✳</span><p>Arrasta os cartões para mudar a ordem. Também podes usar os botões de subir e descer.</p></div>
      </aside>
    </div>
    <p class="save-status" id="save-status" role="status" aria-live="polite">A carregar…</p>
    
  </main>
  <footer class="manager-footer"><span>Júlia Pamplona · Edição do site</span><a href="index.html">Ver o site ↗</a></footer>
</body>
</html>

