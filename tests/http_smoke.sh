#!/usr/bin/env bash
# End-to-end check of the Painel API against `php -S`. Usage: bash tests/http_smoke.sh
set -u
cd "$(dirname "$0")/.."
export PAINEL_DATA="$(mktemp -d)"
PORT=8123
# tests/router.php plays the part of .htaccess (clean URLs, private paths).
php -S "localhost:$PORT" tests/router.php >/dev/null 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null; rm -rf "$PAINEL_DATA"' EXIT
sleep 1
JAR="$(mktemp)"
BASE="http://localhost:$PORT/admin/api.php"
FAIL=0
check() { # name expected actual
  if [ "$2" = "$3" ]; then echo "  ok   $1"; else echo "  FAIL $1 — expected $2, got $3"; FAIL=1; fi
}
post() { # action json [extra curl args]
  curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H 'Content-Type: application/json' "$@"
}

check "content.php is never cached by LiteSpeed" "no-cache" "$(curl -s -D - -o /dev/null "http://localhost:$PORT/content.php" | tr -d "\r" | awk -F": " 'tolower($1)=="x-litespeed-cache-control"{print $2}')"
check "dashboard is never cached by LiteSpeed" "no-cache" "$(curl -s -D - -o /dev/null "http://localhost:$PORT/admin/" | tr -d "\r" | awk -F": " 'tolower($1)=="x-litespeed-cache-control"{print $2}')"

TOKEN=$(php -r 'require "admin/lib/auth.php"; echo auth_create_invite("julia");')

check "list without session is 401" 401 "$(post -X POST "$BASE?a=list" -d '{}')"
check "invite_check names the user" 200 "$(post -X POST "$BASE?a=invite_check" -d "{\"token\":\"$TOKEN\"}")"
check "weak password refused" 422 "$(post -X POST "$BASE?a=invite_accept" -d "{\"token\":\"$TOKEN\",\"password\":\"curta\"}")"
check "invite accepted" 200 "$(post -X POST "$BASE?a=invite_accept" -d "{\"token\":\"$TOKEN\",\"password\":\"luz-do-fim-de-tarde\"}")"
CSRF=$(php -r 'echo json_decode(file_get_contents("/tmp/smoke.json"), true)["csrf"];')
check "invite reuse refused" 404 "$(post -X POST "$BASE?a=invite_accept" -d "{\"token\":\"$TOKEN\",\"password\":\"luz-do-fim-de-tarde\"}")"
check "list with session" 200 "$(post -X POST "$BASE?a=list" -d '{}')"
check "write without CSRF is 403" 403 "$(post -X POST "$BASE?a=toggle" -d '{"id":"onde-a-luz"}')"
check "write with CSRF" 200 "$(post -X POST "$BASE?a=toggle" -H "X-CSRF-Token: $CSRF" -d '{"id":"onde-a-luz"}')"
check "page text saved" 200 "$(post -X POST "$BASE?a=copy" -H "X-CSRF-Token: $CSRF" -d '{"key":"#hero-title","text":"Olá\\n*mundo*","color":"#ffffff"}')"
check "page text is public" '"#ffffff"' "$(curl -s "http://localhost:$PORT/content.php" | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN), true)["pageCopy"]["#hero-title"]["color"]);')"
check "bad colour refused" 422 "$(post -X POST "$BASE?a=copy" -H "X-CSRF-Token: $CSRF" -d '{"key":"#hero-title","color":"red"}')"
check "prices saved" 200 "$(post -X POST "$BASE?a=prices" -H "X-CSRF-Token: $CSRF" -d '{"prices":{"restaurantes-menu":"250"}}')"
check "price shown on service page" 1 "$(curl -s "http://localhost:$PORT/servico.php?s=restaurantes" | grep -c '250 €')"
SVC="http://localhost:$PORT/servico.php?s=restaurantes"
check "preparation guide on the restaurant page" 1 "$(curl -s "$SVC" | grep -c 'id="preparar"')"
check "no calculator before a price per dish" 0 "$(curl -s "$SVC" | grep -c 'id="estimativa"')"
check "service text edited" 200 "$(post -X POST "$BASE?a=service_copy" -H "X-CSRF-Token: $CSRF" -d '{"service":"restaurantes","fields":{"lead":"Texto novo escrito no Painel."}}')"
check "edited text on the public page" 1 "$(curl -s "$SVC" | grep -c 'Texto novo escrito no Painel.')"
check "calculator saved" 200 "$(post -X POST "$BASE?a=service_copy" -H "X-CSRF-Token: $CSRF" -d '{"service":"restaurantes","fields":{"estimator":{"base":"150","perDish":"20","space":"120","team":"0"}}}')"
check "calculator shows 12 dishes" 1 "$(curl -s "$SVC" | grep -c '<output for="est-pratos est-espaco" aria-live="polite">390')"
check "calculator loads its script" 1 "$(curl -s "$SVC" | grep -c 'src="/estimativa.js?v=')"
check "testimonials saved" 200 "$(post -X POST "$BASE?a=testimonials" -H "X-CSRF-Token: $CSRF" -d '{"testimonials":[{"quote":"As fotografias encheram a sala logo na primeira semana.","name":"Rita","role":"Tasca","service":"restaurantes"}]}')"
check "testimonial on its service page" 1 "$(curl -s "$SVC" | grep -c 'encheram a sala')"
check "testimonial not on another service" 0 "$(curl -s "http://localhost:$PORT/servico.php?s=casais" | grep -c 'encheram a sala')"
check "quote form takes the dishes from the calculator" 2 "$(curl -s "http://localhost:$PORT/orcamento.php?servico=restaurantes&pratos=15&espaco=1" | grep -o -e 'name="pratos" inputmode="numeric" value="15"' -e 'cerca de 15 pratos, com fotografias do espaço.' | wc -l | tr -d ' ')"
check "quote form ignores a bad dish count" 0 "$(curl -s "http://localhost:$PORT/orcamento.php?pratos=99999" | grep -c 'cerca de')"
check "leads list needs CSRF" 403 "$(post -X POST "$BASE?a=leads" -d '{}')"
check "leads list" 200 "$(post -X POST "$BASE?a=leads" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "leads email refused when invalid" 422 "$(post -X POST "$BASE?a=leads_email" -H "X-CSRF-Token: $CSRF" -d '{"email":"nope"}')"
check "leads email saved" 200 "$(post -X POST "$BASE?a=leads_email" -H "X-CSRF-Token: $CSRF" -d '{"email":"julia@example.pt"}')"
check "leads email not public" 0 "$(curl -s "http://localhost:$PORT/content.php" | grep -c 'julia@example.pt')"
check "quote form renders" 200 "$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:$PORT/orcamento.php")"
check "public content reflects change" "false" "$(curl -s "http://localhost:$PORT/content.php" | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN), true)["projects"][0]["visible"]);')"

php -r '$im = imagecreatetruecolor(60, 90); imagejpeg($im, "/tmp/smoke.jpg");'
check "upload adds card" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -F id=foto-smoke -F layout=tall -F 'file=@/tmp/smoke.jpg;type=image/jpeg' "$BASE?a=upload")"
IMG=$(php -r 'echo json_decode(file_get_contents("/tmp/smoke.json"), true)["portfolio"]["projects"][0]["image"];')
check "uploaded photo served" 200 "$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:$PORT/$IMG")"
php -r '$i = new Imagick(); $i->newPseudoImage(6000, 4000, "gradient:#c87a5a-#3c78a0"); $i->setImageFormat("jpeg"); $i->setImageCompressionQuality(95); $i->writeImage("/tmp/smoke-big.jpg");'
check "full-size original uploads" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -F id=foto-grande -F 'file=@/tmp/smoke-big.jpg;type=image/jpeg' "$BASE?a=upload")"
BIG=$(php -r '$p = json_decode(file_get_contents("/tmp/smoke.json"), true)["portfolio"]["projects"][0]; echo $p["imageLarge"];')
check "3200 px version served" "3200" "$(curl -s "http://localhost:$PORT/$BIG" -o /tmp/smoke-out.jpg && php -r 'echo getimagesize("/tmp/smoke-out.jpg")[0];')"
check "upload retry is idempotent" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -F id=foto-grande -F 'file=@/tmp/smoke-big.jpg;type=image/jpeg' "$BASE?a=upload")"
check "still one card" "1" "$(php -r '$p = json_decode(file_get_contents("/tmp/smoke.json"), true)["portfolio"]["projects"]; echo count(array_filter($p, fn($c) => $c["id"] === "foto-grande"));')"
check "replace photo" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -F id=onde-a-luz -F 'file=@/tmp/smoke-big.jpg;type=image/jpeg' "$BASE?a=replace")"
check "set as cover" 200 "$(post -X POST "$BASE?a=set_feature" -H "X-CSRF-Token: $CSRF" -d '{"id":"onde-a-luz","which":"hero"}')"
check "cover is the new 3200 photo" "1" "$(curl -s "http://localhost:$PORT/content.php" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo (int)preg_match("/-3200\\.jpg$/", $d["heroImage"]);')"
check "originals not public" 404 "$(curl -s -o /dev/null -w "%{http_code}" "http://localhost:$PORT/photo.php?f=../originals/x.jpg")"
check "backup downloads" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$BASE?a=backup")"
J() { php -r '$d = json_decode(file_get_contents("/tmp/smoke.json"), true); foreach (explode(".", $argv[1]) as $k) $d = $d[$k] ?? null; echo is_scalar($d) ? $d : json_encode($d);' "$1"; }
SITE="http://localhost:$PORT"

# ---- dashboard, search, numbers, settings, system ----
check "dashboard" 200 "$(post -X POST "$BASE?a=dashboard" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "dashboard has the to-do list" "[]" "$(J todo)"
check "numbers" 200 "$(post -X POST "$BASE?a=analytics" -H "X-CSRF-Token: $CSRF" -d '{"days":30}')"
check "numbers: 30 days" 30 "$(php -r 'echo count(json_decode(file_get_contents("/tmp/smoke.json"), true)["series"]);')"
check "settings saved" 200 "$(post -X POST "$BASE?a=settings_save" -H "X-CSRF-Token: $CSRF" -d '{"digest":{"daily":true,"weekly":false},"business":{"name":"Júlia Pamplona Fotografia","vatNote":"IVA incluído"}}')"
check "settings kept" "IVA incluído" "$(J business.vatNote)"
check "system status" 200 "$(post -X POST "$BASE?a=system" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "system: database driver" sqlite "$(J db.driver)"
check "backup made on the server" 200 "$(post -X POST "$BASE?a=backup_now" -H "X-CSRF-Token: $CSRF" -d '{}')"
BNAME=$(J backup.name)
check "stored backup downloads" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$BASE?a=backup_file&name=$BNAME")"
check "backup path tricks refused" 404 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$BASE?a=backup_file&name=../users.json")"
check "data export" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$BASE?a=export")"
check "export needs a session" 401 "$(curl -s -o /dev/null -w "%{http_code}" "$BASE?a=export")"

# ---- clients and proposals ----
check "client saved" 200 "$(post -X POST "$BASE?a=client_save" -H "X-CSRF-Token: $CSRF" -d '{"name":"Rita Sousa","business":"Tasca da Rita","email":"rita@example.pt"}')"
CID=$(J client.id)
check "search finds the client" "cliente" "$(post -X POST "$BASE?a=search" -H "X-CSRF-Token: $CSRF" -d '{"q":"tasca"}' >/dev/null; J results.0.type)"
check "proposal draft from a package" 200 "$(post -X POST "$BASE?a=proposal_draft" -H "X-CSRF-Token: $CSRF" -d "{\"clientId\":$CID,\"package\":\"restaurantes-menu\"}")"
check "draft priced from the package" 250 "$(J draft.items.0.price)"
check "proposal saved" 200 "$(post -X POST "$BASE?a=proposal_save" -H "X-CSRF-Token: $CSRF" -d "{\"clientId\":$CID,\"clientName\":\"Tasca da Rita\",\"title\":\"Menu de outono\",\"items\":[{\"name\":\"Sessão de pratos\",\"price\":450},{\"name\":\"Fotos extra\",\"qty\":2,\"price\":25}],\"discount\":20}")"
PTOKEN=$(J proposal.token)
PID=$(J proposal.id)
check "proposal total" 480 "$(J proposal.total)"
check "draft hidden from clients" 404 "$(curl -s -o /dev/null -w "%{http_code}" "$SITE/proposta.php?t=$PTOKEN")"
check "draft previewed from the Painel" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$SITE/proposta.php?t=$PTOKEN")"
check "proposal sent" 200 "$(post -X POST "$BASE?a=proposal_sent" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$PID}")"
check "link preview not counted" 200 "$(curl -s -o /dev/null -w "%{http_code}" -A 'WhatsApp/2.24.1 A' "$SITE/proposta.php?t=$PTOKEN")"
check "client opens the proposal" 200 "$(curl -s -D /tmp/smoke-h.txt -o /tmp/smoke-prop.html -w "%{http_code}" -A 'Mozilla/5.0 (iPhone)' "$SITE/proposta.php?t=$PTOKEN")"
check "proposal never indexed" 1 "$(grep -ci '^x-robots-tag: noindex' /tmp/smoke-h.txt)"
check "proposal shows the total" 1 "$(grep -c '480' /tmp/smoke-prop.html)"
check "proposal seen once" 1 "$(post -X POST "$BASE?a=proposal_get" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$PID}" >/dev/null; J proposal.views)"
T2=$(grep -o 'name="t2" value="[^"]*"' /tmp/smoke-prop.html | sed 's/.*value="//;s/"$//')
sleep 3
check "client accepts" 303 "$(curl -s -o /dev/null -w "%{http_code}" -A 'Mozilla/5.0' --data-urlencode "t2=$T2" --data-urlencode "nome=Rita Sousa" --data-urlencode "answer=aceitar" "$SITE/proposta.php?t=$PTOKEN")"
check "accepted in the Painel" aceite "$(post -X POST "$BASE?a=proposal_get" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$PID}" >/dev/null; J proposal.status)"
check "answered proposal frozen" 409 "$(post -X POST "$BASE?a=proposal_save" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$PID,\"title\":\"Outra\"}")"
check "duplicate as a new draft" 200 "$(post -X POST "$BASE?a=proposal_duplicate" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$PID}")"

# ---- client galleries ----
check "gallery saved" 200 "$(post -X POST "$BASE?a=gallery_save" -H "X-CSRF-Token: $CSRF" -d '{"title":"Sessão de outono","clientName":"Rita","password":"girassol","allowDownload":true,"allowFavorites":true}')"
GID=$(J gallery.id)
GTOKEN=$(J gallery.token)
check "gallery photo uploaded" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -F gallery=$GID -F 'file=@/tmp/smoke-big.jpg;type=image/jpeg' "$BASE?a=gallery_upload")"
GPID=$(J photo.id)
PHOTO="$SITE/galeria-foto.php?g=$GTOKEN&p=$GPID"
check "draft gallery hidden" 404 "$(curl -s -o /dev/null -w "%{http_code}" "$SITE/galeria.php?t=$GTOKEN")"
check "draft photo hidden" 403 "$(curl -s -o /dev/null -w "%{http_code}" "$PHOTO&s=t")"
check "Painel sees the draft photo" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$JAR" "$PHOTO&s=t")"
check "gallery published" 200 "$(post -X POST "$BASE?a=gallery_save" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$GID,\"status\":\"publicada\"}")"
check "password asked" 1 "$(curl -s "$SITE/galeria.php?t=$GTOKEN" | grep -c 'type="password"')"
check "photo locked without the password" 403 "$(curl -s -o /dev/null -w "%{http_code}" "$PHOTO&s=w")"
GJAR="$(mktemp)"
check "wrong password stays locked" 1 "$(curl -s -c "$GJAR" --data-urlencode 'palavra=errada' "$SITE/galeria.php?t=$GTOKEN&a=entrar" | grep -c 'Palavra-passe incorreta')"
check "right password unlocks" 303 "$(curl -s -o /dev/null -w "%{http_code}" -c "$GJAR" --data-urlencode 'palavra=girassol' "$SITE/galeria.php?t=$GTOKEN&a=entrar")"
check "gallery page" 200 "$(curl -s -o /tmp/smoke-gal.html -w "%{http_code}" -b "$GJAR" -A 'Mozilla/5.0' "$SITE/galeria.php?t=$GTOKEN")"
check "viewer size served" 2048 "$(curl -s -b "$GJAR" "$PHOTO&s=w" -o /tmp/smoke-w.jpg && php -r 'echo getimagesize("/tmp/smoke-w.jpg")[0];')"
check "favourite needs the page's header" 400 "$(curl -s -o /dev/null -w "%{http_code}" -b "$GJAR" -H 'Content-Type: application/json' -d "{\"photo\":$GPID,\"on\":true}" "$SITE/galeria.php?t=$GTOKEN&a=favorita")"
check "favourite saved" 200 "$(curl -s -o /tmp/smoke.json -w "%{http_code}" -b "$GJAR" -H 'Content-Type: application/json' -H 'X-Requested-With: galeria' -d "{\"photo\":$GPID,\"on\":true}" "$SITE/galeria.php?t=$GTOKEN&a=favorita")"
check "favourites counted" 1 "$(J favorites)"
check "selection sent" 1 "$(curl -s -o /tmp/smoke.json -b "$GJAR" -H 'Content-Type: application/json' -H 'X-Requested-With: galeria' -d '{"note":"Estas!"}' "$SITE/galeria.php?t=$GTOKEN&a=selecao"; J count)"
check "original downloads as a file" 1 "$(curl -s -D - -o /dev/null -b "$GJAR" "$PHOTO&s=o&dl=1" | grep -ci '^content-disposition: attachment')"
check "zip of the gallery" PK "$(curl -s -b "$GJAR" "$SITE/galeria.php?t=$GTOKEN&a=zip" | head -c 2)"
check "Painel sees views and downloads" 2 "$(post -X POST "$BASE?a=gallery_get" -H "X-CSRF-Token: $CSRF" -d "{\"id\":$GID}" >/dev/null; J gallery.downloads)"
check "activity log" 200 "$(post -X POST "$BASE?a=activity" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "client actions in the log" 1 "$(php -r '$a = json_decode(file_get_contents("/tmp/smoke.json"), true)["activity"]; echo (int)in_array("galeria_selecao", array_column($a, "action"), true);')"
check "daily job not on the web" 404 "$(curl -s -o /dev/null -w "%{http_code}" "$SITE/cron.php")"
check "README not on the web" 404 "$(curl -s -o /dev/null -w "%{http_code}" "$SITE/README.md")"
check "Markdown home still served" 200 "$(curl -s -o /dev/null -w "%{http_code}" "$SITE/index.md")"
check "wrong password 401" 401 "$(post -X POST "$BASE?a=login" -d '{"user":"julia","password":"errado-errado"}')"

# English version (/en/…)
for P in /en/ /en/restaurant-photography-lisbon /en/wedding-photographer-lisbon /en/portrait-photographer-lisbon /en/brand-photography-lisbon /en/about /en/contact /en/quote; do
  check "English page $P" "200 1" "$(curl -s -o /tmp/smoke-en.html -w "%{http_code}" "http://localhost:$PORT$P") $(grep -c '<html lang="en"' /tmp/smoke-en.html)"
done
check "Portuguese page points to its English twin" 1 "$(curl -s "http://localhost:$PORT/retratos" | grep -c 'hreflang="en" href="https://juliapamplonaphoto.com/en/portrait-photographer-lisbon"')"
curl -s "http://localhost:$PORT/sitemap.xml" > /tmp/smoke-sitemap.xml
check "sitemap lists English pages" 1 "$(grep -c '<loc>https://juliapamplonaphoto.com/en/about</loc>' /tmp/smoke-sitemap.xml)"
check "sitemap pairs the languages" 16 "$(grep -o 'hreflang="en"' /tmp/smoke-sitemap.xml | wc -l | tr -d ' ')"
check "English calculator prefill" 1 "$(curl -s "http://localhost:$PORT/en/quote?servico=restaurantes&pratos=8&equipa=1" | grep -c 'about 8 dishes, with team portraits.')"
EN_T=$(curl -s "http://localhost:$PORT/en/quote" | grep -o 'name="t" value="[^"]*"' | sed 's/.*value="//; s/"$//')
timeout 3.5 tail -f /dev/null
check "English request sent" "303 /en/quote?enviado=JP-" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "t=$EN_T" -d servico=casais -d nome=Ann -d email=ann@example.com -d 'mensagem=We are getting married in Sintra next June.' "http://localhost:$PORT/en/quote" | sed -E 's#http://localhost:[0-9]+##; s#(JP-)[A-Z0-9]+#\1#')"
post -X POST "$BASE?a=leads" -H "X-CSRF-Token: $CSRF" -d '{}' >/dev/null
check "English request marked in the Painel" "en:" "$(php -r '$l = json_decode(file_get_contents("/tmp/smoke.json"), true)["leads"] ?? []; foreach ($l as $x) if (($x["email"] ?? "") === "ann@example.com") echo substr((string)($x["source"] ?? ""), 0, 3);')"
check "English errors in English" 1 "$(curl -s -d servico=casais "http://localhost:$PORT/en/quote" | grep -c 'Please enter your name.')"

# remember-me survives a lost session cookie
REM="$(mktemp)"
curl -s -o /dev/null -c "$REM" -H 'Content-Type: application/json' -X POST "$BASE?a=login" -d '{"user":"Julia","password":"luz-do-fim-de-tarde","remember":true}'
grep -v painel$'\t' "$REM" | grep -v $'\tpainel\t' > "$REM.only"
check "remember cookie signs in" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$REM.only" -X POST -H 'Content-Type: application/json' -d '{}' "$BASE?a=me")"

check "logout" 200 "$(post -X POST "$BASE?a=logout" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "list after logout is 401" 401 "$(post -X POST "$BASE?a=list" -d '{}')"
exit $FAIL
