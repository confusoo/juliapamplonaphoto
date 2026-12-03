#!/usr/bin/env bash
# End-to-end check of the Painel API against `php -S`. Usage: bash tests/http_smoke.sh
set -u
cd "$(dirname "$0")/.."
export PAINEL_DATA="$(mktemp -d)"
PORT=8123
php -S "localhost:$PORT" >/dev/null 2>&1 &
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
check "wrong password 401" 401 "$(post -X POST "$BASE?a=login" -d '{"user":"julia","password":"errado-errado"}')"

# remember-me survives a lost session cookie
REM="$(mktemp)"
curl -s -o /dev/null -c "$REM" -H 'Content-Type: application/json' -X POST "$BASE?a=login" -d '{"user":"Julia","password":"luz-do-fim-de-tarde","remember":true}'
grep -v painel$'\t' "$REM" | grep -v $'\tpainel\t' > "$REM.only"
check "remember cookie signs in" 200 "$(curl -s -o /dev/null -w "%{http_code}" -b "$REM.only" -X POST -H 'Content-Type: application/json' -d '{}' "$BASE?a=me")"

check "logout" 200 "$(post -X POST "$BASE?a=logout" -H "X-CSRF-Token: $CSRF" -d '{}')"
check "list after logout is 401" 401 "$(post -X POST "$BASE?a=list" -d '{}')"
exit $FAIL
