# Júlia Pamplona — Fotografia

Portefólio responsivo para alojamento PHP da Hostinger, sem Node.js, base de dados nem comandos de build. O `index.html` está na raiz e mostra a galeria a partir do conteúdo gerido no **Painel**.

## Painel (gestão das fotografias)

Abre `https://juliapamplonaphoto.com/admin` no telemóvel.

- **Entrar:** escolhe o teu nome e escreve a palavra-passe. Com "Manter sessão iniciada", ficas com sessão aberta 30 dias nesse telemóvel.
- **Adicionar fotos:** escolhe várias do rolo da câmara. São reduzidas no telemóvel (2000 px, sem localização GPS) antes de enviar.
- **Em cada cartão:** ↑ ↓ mudam a ordem, 👁 esconde ou mostra no site e 🗑 apaga (há 6 segundos para "Anular"). Toca na fotografia para mudar o título, a legenda, a categoria e a descrição.
- Tudo é guardado na hora. Não há botão Guardar.
- **Menu ⋯:** ver o site, gerar um link novo para a outra pessoa (por exemplo, se esqueceu a palavra-passe), mudar a tua palavra-passe, descarregar uma cópia de segurança e terminar sessão.

### Onde fica o conteúdo

As fotografias, os originais e a lista de cartões ficam no servidor em `~/painel-data/juliapamplonaphoto/` (pasta pessoal da conta de alojamento), **fora** de qualquer pasta de deploy. Por isso os deploys do GitHub nunca as apagam. Na primeira execução, o Painel copia para lá os dados que encontrar em pastas de versões anteriores. O `portfolio.json` do repositório serve só como ponto de partida (na primeira vez) e como reserva se `content.php` falhar.

Os segredos (hashes das palavras-passe, sessões e convites) também ficam nessa pasta e nunca vão para o Git.

- `content.php`: conteúdo atual da galeria (lido pelo `script.js`).
- `photo.php?f=…`: fotografias enviadas pelo Painel.
- `admin/`: o Painel (`index.php`, `app.js`, `app.css`, `api.php`, `lib/`).

### Primeiras palavras-passe

Cada pessoa recebe um link de convite de uso único, válido 72 horas: `/admin/?convite=…`. Ao abri-lo, escolhe a palavra-passe e entra logo.

Para criar convites novos sem acesso ao Painel, gera-os no servidor com:

```
php -r 'require "admin/lib/auth.php"; echo auth_create_invite("julia");'
```

## Publicar na Hostinger

O site está ligado ao GitHub (`confusoo/juliapamplonaphoto`, branch `main`, raiz do repositório em `public_html`). Cada push publica automaticamente e não altera o conteúdo do Painel.

## Desenvolvimento e testes

```
php tests/run.php            # testes PHP (store, auth, endpoints, uploads)
bash tests/http_smoke.sh     # API de ponta a ponta com php -S
python3 tests/e2e_phone.py   # telemóvel 390×844 com Playwright (CHROME=/caminho/para/chrome)
```

Pré-visualizar localmente: `PAINEL_DATA=/tmp/painel php -S localhost:8000` e abre `http://localhost:8000`.
