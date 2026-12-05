# Júlia Pamplona — Fotografia

Portefólio responsivo para alojamento PHP da Hostinger, sem Node.js, base de dados nem comandos de build. O `index.html` está na raiz e mostra a galeria a partir do conteúdo gerido no **Painel**.

## Painel (gestão das fotografias)

Abre `https://juliapamplonaphoto.com/admin` no telemóvel.

- **Entrar:** escolhe o teu nome e escreve a palavra-passe. Com "Manter sessão iniciada", ficas com sessão aberta 30 dias nesse telemóvel.
- **Adicionar fotos:** escolhe várias do rolo da câmara. São reduzidas no telemóvel (2000 px, sem localização GPS) antes de enviar.
- **Em cada cartão:** ↑ ↓ mudam a ordem, 👁 esconde ou mostra no site e 🗑 apaga (há 6 segundos para "Anular"). Toca na fotografia para mudar o título, a legenda, a categoria e a descrição.
- Tudo é guardado na hora. Não há botão Guardar.
- **Separador "Textos e cores":** todos os textos do site (menu, capa, galeria, manifesto, Sobre, processo, contacto, rodapé) e os endereços do Instagram e do Behance. Cada texto tem a sua cor e, se tiver palavras em *itálico* (entre asteriscos), a cor do itálico. "Repor original" volta ao texto e às cores do `index.html`. A lista de campos está em `page-copy.js`.
- **Menu ⋯:** ver o site, gerar um link novo para a outra pessoa (por exemplo, se esqueceu a palavra-passe), mudar a tua palavra-passe, descarregar uma cópia de segurança e terminar sessão.

### Onde fica o conteúdo

As fotografias e a lista de cartões ficam no servidor em `painel-data/`, **fora** de `public_html`. Por isso os deploys do GitHub nunca as apagam. O `portfolio.json` do repositório serve só como ponto de partida (na primeira vez) e como reserva se `content.php` falhar.

Os segredos (hashes das palavras-passe, sessões e convites) também ficam em `painel-data/` e nunca vão para o Git.

- `content.php`: conteúdo atual da galeria (lido pelo `script.js`).
- `photo.php?f=…`: fotografias enviadas pelo Painel.
- `admin/`: o Painel. `index.php` (a página), `js/` (a aplicação em módulos: `main.js` com a navegação, `core.js`, `charts.js`, `palette.js` e uma vista por secção em `js/views/`), `app.css`, `api.php` e `lib/` (o servidor).
  Os módulos são servidos num caminho com versão (`/admin/js/v<hash>/…`, regra em `admin/.htaccess`), por isso cada publicação chega inteira ao navegador.
- O Painel instala-se como aplicação no telemóvel (Partilhar, Adicionar ao ecrã principal): `admin/manifest.webmanifest`, `admin/sw.js` (guarda só os ficheiros da aplicação, nunca os dados) e `admin/offline.html`.

### Primeiras palavras-passe

Cada pessoa recebe um link de convite de uso único, válido 72 horas: `/admin/?convite=…`. Ao abri-lo, escolhe a palavra-passe e entra logo.

Para criar convites novos sem acesso ao Painel, gera-os no servidor com:

```
php -r 'require "admin/lib/auth.php"; echo auth_create_invite("julia");'
```

## Para motores de pesquisa e agentes de IA

- Páginas: `/sobre` e `/contacto` (feitas a partir das secções da página inicial, com os textos do Painel, em `pagina.php`) e `/termos` (`termos.html`).
- `sitemap.xml`, `robots.txt` (com `Sitemap:` e `Content-Signal: search=yes, ai-input=yes, ai-train=no`) e `llms.txt`.
- JSON-LD na página inicial (negócio, pessoa, site, página, galeria) e `<link rel="canonical">`.
- Markdown: `/index.md`, ou `/` com `Accept: text/markdown` (`markdown.php`). A página inicial anuncia-o no cabeçalho `Link`.
- Servidor MCP só de leitura em `/mcp` (`mcp.php`) e o cartão em `/.well-known/mcp/server-card.json`.
- WebMCP: `agent-tools.js` regista ferramentas em `navigator.modelContext` quando o navegador as suporta.
- Tudo usa `admin/lib/site.php`. Para testar localmente com as regras do `.htaccess`: `PAINEL_DATA=/tmp/painel php -S localhost:8000 tests/router.php`.

## Publicar na Hostinger

O site está ligado ao GitHub (`confusoo/juliapamplonaphoto`, branch `main`, raiz do repositório em `public_html`). Cada push publica automaticamente e não altera o conteúdo do Painel.

## Desenvolvimento e testes

```
php tests/run.php            # testes PHP (store, auth, pedidos, propostas, galerias, uploads)
bash tests/http_smoke.sh     # API de ponta a ponta com php -S
node tests/e2e_phone.js      # telemóvel 390×844 num navegador a sério (Playwright + Chromium; CHROME=/caminho para outro)
```

O teste no telemóvel percorre o Painel como a Júlia: convite, fotografias (enviar, descrever, trocar, capa, ordenar, esconder, apagar e anular, sem internet), um pedido do site respondido com proposta e aceite pelo cliente, uma galeria publicada com a seleção do cliente, e o Painel instalado a abrir sem internet.

Para ver o Painel com dados de exemplo (nomes inventados): `PAINEL_DATA=/tmp/demo php tests/seed_demo.php` e depois `PAINEL_DATA=/tmp/demo php -S localhost:8000 tests/router.php`.

Pré-visualizar localmente: `PAINEL_DATA=/tmp/painel php -S localhost:8000 tests/router.php` e abre `http://localhost:8000` (o `router.php` faz o papel do `.htaccess`).

## Serviços e pedidos de orçamento

- Páginas de serviço: `/fotografia-restaurantes`, `/casamentos-e-casais`, `/retratos`, `/identidade-visual` (`servico.php`). Textos, pacotes e perguntas estão em `admin/lib/services.php`; as fotografias vêm da categoria correspondente do portefólio.
- Preços "a partir de": no Painel, separador **Pedidos → Preços dos pacotes**. Em branco aparece "Preço sob orçamento".
- Formulário: `/pedir-orcamento` (`orcamento.php`). Os pedidos ficam em `painel-data/leads.json` (fora do site público) e aparecem no Painel em **Pedidos**. Para os receber também por email, escreve o endereço em **Pedidos → Email para os pedidos**.
- Proteção contra spam: campo escondido, tempo mínimo de preenchimento e limite de 5 pedidos por hora por endereço (o endereço IP não é guardado).

## Símbolo

- O pequeno símbolo do site (✳) é desenhado (`marks.css`), não é um carácter: assim fica igual em iPhone e Android, que mostravam ✳ como emoji, cada um à sua maneira.
- No Painel, **Textos → Símbolo**: escolher a forma (asterisco, brilho, estrela, flor, coração, círculo, onda ou nenhum) e a cor. Sem cor escolhida, cada sítio mantém a sua cor original.
- Escrever ✳ em qualquer texto do Painel põe lá o símbolo, com a forma e a cor escolhidas.

## Histórias

- Uma história junta várias fotografias do portefólio numa sessão com link próprio: `/historias/{endereço}` (`historia.php`), com o índice em `/historias`.
- No Painel, separador **Histórias**: título, endereço, serviço, local, texto, nota em destaque e as fotografias pela ordem (a primeira é a capa). Só aparece no site quando está marcada como publicada.
- No site, as fotografias de uma história publicada abrem-na, com uma transição em que a foto cresce até à capa (onde o navegador suporta; com "reduzir movimento" o link abre normalmente). O botão "Quero uma sessão assim" leva a história como referência para o pedido de orçamento.
- **Mais fotografias**: no editor da história, "＋ Enviar fotografias" junta fotos que aparecem só nessa história (não entram na galeria da página inicial). ↑ passa uma foto para a sequência principal, × tira-a. No site aparecem numa grelha "Mais fotografias" (com mais de 15, mostra 12 e um botão "Ver todas"), e qualquer foto da história abre um visualizador em ecrã inteiro (setas, teclado, deslizar no telemóvel). Apagar a história envia para o lixo as fotos que eram só dela.
- O menu e o botão "Ver histórias" da capa só aparecem quando existe pelo menos uma história publicada.

## Números

- Em **Pedidos → Números**: páginas vistas, formulário aberto, pedidos enviados e marcados nos últimos 30 dias, e de onde chegam as visitas. Só totais, sem cookies e sem guardar IP (`admin/lib/stats.php`, ficheiro `painel-data/stats.json`).
- Para medir uma publicação, usa um link marcado, por exemplo `https://juliapamplonaphoto.com/?ref=instagram-bio`.
- Em cada pedido podes registar o valor orçado; a origem e a história de referência ficam guardadas automaticamente.
