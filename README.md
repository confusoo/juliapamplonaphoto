# Júlia Pamplona — Fotografia

Portefólio responsivo para alojamento PHP da Hostinger, sem Node.js nem comandos de build. O `index.html` está na raiz e mostra a galeria a partir do conteúdo gerido no **Painel**. Os pedidos, clientes, propostas, galerias de clientes e números ficam numa base de dados MySQL da Hostinger.

## Painel

Abre `https://juliapamplonaphoto.com/admin` no telemóvel ou no computador. No telemóvel instala-se como aplicação (Partilhar → Adicionar ao ecrã principal).

- **Entrar:** escolhe o teu nome e escreve a palavra-passe. Com "Manter sessão iniciada", ficas com sessão aberta 30 dias nesse aparelho.
- **Início:** o que há para fazer hoje (pedidos por responder, lembretes, propostas por abrir, seleções de clientes), os últimos 30 dias em números e sugestões para o site.
- **Pedidos, Clientes e Propostas:** os pedidos do formulário num quadro por fase (novo, respondido, proposta, marcado, concluído), notas e lembretes, a ficha de cada cliente e propostas com link próprio que o cliente abre, aceita ou recusa.
- **Galerias:** entregar as fotografias de uma sessão num link privado. O cliente marca favoritas, envia a seleção e descarrega (se o permitires); a galeria expira na data escolhida.
- **Site:** Fotografias (enviar, descrever, ordenar, esconder, apagar com "Anular"), Histórias, Textos e cores da página inicial, páginas de Serviços, Testemunhos e Preços.
- **Números, Atividade e Definições:** visitas e pedidos, quem mudou o quê, o email para os avisos, os dados do negócio, modelos de resposta, cópias de segurança e o estado do sistema.
- **Procurar:** ⌘K (ou Ctrl K) procura pedidos, clientes, propostas, galerias, fotografias e histórias, abre qualquer secção e faz as ações mais comuns; `?` mostra os atalhos.
- As fotografias e os textos da página inicial guardam-se na hora. Nos outros editores há um botão Guardar, e o Painel avisa antes de sair sem guardar.
- As fotografias são reduzidas no aparelho (2000 px, sem localização GPS) antes de enviar; o original fica guardado à parte.

### Onde fica o conteúdo

- **Base de dados MySQL** (hPanel → Bases de dados, a que acaba em `_painel`): pedidos, clientes, propostas, galerias de clientes, visitas, atividade e definições.
- **`painel-data/`**, no servidor e **fora** de `public_html`: as fotografias, o conteúdo do site (`portfolio.json`), as cópias de segurança e os segredos (hashes das palavras-passe, sessões, convites e as definições da ligação ao MySQL em `db.json`). Os deploys do GitHub nunca lhe tocam e nada disto vai para o Git.
- O `portfolio.json` do repositório serve só como ponto de partida (na primeira vez) e como reserva se `content.php` falhar.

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

### Base de dados

- A ligação ao MySQL faz-se uma vez, no servidor: `php cron.php --mysql <base de dados> <utilizador> <palavra-passe>` (por SSH, ou numa tarefa cron de uso único no hPanel, apagada a seguir). Primeiro experimenta a ligação; só se funcionar guarda as definições em `painel-data/db.json` (só o dono as lê) e copia os dados que já existiam. Com dados errados, nada muda.
- Se mudares a palavra-passe da base de dados no hPanel, corre o mesmo comando com a nova. Por SSH, na pasta `public_html`, assim a palavra-passe não aparece no ecrã nem fica no histórico:

  ```
  read -rsp 'Palavra-passe: ' P; echo; php cron.php --mysql <base de dados> <utilizador> "$P"; unset P
  ```
- Sem definições (no computador, nos testes) as mesmas tabelas ficam num ficheiro SQLite em `painel-data/painel.sqlite`.
- `php cron.php --estado` mostra a base de dados em uso e quantos registos tem, sem mudar nada.

### Tarefa diária

hPanel → Avançado → Cron Jobs, todos os dias às 06:31 (hora do servidor, UTC: 06:31 em Lisboa no inverno, 07:31 no verão):

```
/usr/bin/php /home/<utilizador>/domains/juliapamplonaphoto.com/public_html/cron.php
```

`<utilizador>` é o nome da conta na Hostinger (começa por `u` e aparece no caminho dos ficheiros no hPanel).

Apaga o que a política de privacidade manda apagar, faz uma cópia de segurança (ficam as 14 últimas, em **Definições → Sistema e cópias**) e envia o resumo por email, no máximo um por dia. O resultado da última execução aparece no mesmo sítio do Painel.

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
- Os textos de cada página (título, introdução, o que inclui, como funciona, preparação, o que recebe, perguntas) mudam-se em **Site → Serviços**; em branco volta o texto original.
- Preços "a partir de": no Painel, **Site → Preços**. Em branco aparece "Preço sob orçamento".
- Calculadora na página de restaurantes (`estimativa.js`): no mesmo sítio, um valor base, o preço por prato e os extras (espaço, equipa). Só aparece com preço por prato. O cliente escolhe os pratos, vê o valor "a partir de" e o pedido de orçamento já chega com o número de pratos. Sem JavaScript continua a abrir o pedido.
- Testemunhos: **Site → Testemunhos** (só com autorização do cliente). Aparecem nas páginas de serviço, primeiro os desse serviço e depois os gerais.
- Formulário: `/pedir-orcamento` (`orcamento.php`). Os pedidos ficam na base de dados e aparecem no Painel em **Pedidos**. Para os receber também por email, escreve o endereço em **Definições → Email para os avisos**. Se a base de dados falhar nesse momento, o pedido fica guardado num ficheiro e a tarefa diária junta-o depois.
- Proteção contra spam: campo escondido, tempo mínimo de preenchimento e limite de 5 pedidos por hora por endereço (o endereço IP não é guardado).

## Versão em inglês

- Todas as páginas públicas têm versão em inglês em `/en/`: `/en/` (início), `/en/restaurant-photography-lisbon`, `/en/wedding-photographer-lisbon`, `/en/portrait-photographer-lisbon`, `/en/brand-photography-lisbon`, `/en/about`, `/en/contact` e `/en/quote` (formulário). O botão PT/EN no menu troca de língua na mesma página.
- Os textos em inglês estão em `admin/lib/i18n.php` (a página inicial usa o mesmo `index.html` com uma tabela de traduções; `tests/test_i18n.php` avisa se uma alteração ao `index.html` deixar texto por traduzir). Os textos mudados no Painel são os portugueses; os preços e a calculadora valem para as duas línguas.
- Fotografias: no editor de cada foto há Título, Legenda e Descrição **em inglês**. Em branco, a página inglesa mostra o texto português (as legendas simples, como "Casais · Lisboa", são traduzidas sozinhas).
- Os pedidos feitos em inglês chegam ao Painel com a origem a começar por `en:` (ou `/en/…`), para responder em inglês.
- Cada página aponta para a sua tradução (`hreflang`) e o `sitemap.xml` lista os pares.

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

- Em **Números**: páginas vistas, formulário aberto, pedidos enviados e marcados, de onde chegam as visitas e em que aparelho, por períodos de 7 dias a um ano. Só totais por dia, sem cookies e sem guardar IP (`admin/lib/stats.php`, tabela `hits`).
- Para medir uma publicação, usa um link marcado, por exemplo `https://juliapamplonaphoto.com/?ref=instagram-bio`.
- Em cada pedido podes registar o valor orçado; a origem e a história de referência ficam guardadas automaticamente.
