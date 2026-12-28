#!/usr/bin/env bash
# STARQE — pre-commit / CI checks. No dependencies beyond PHP and (optionally)
# node. Run from the project root:  bash tools/check.sh
#
# Catches the classes of bug that have actually bitten this project:
#   1. PHP syntax errors
#   2. syntax errors in the *inline* JS embedded in .php pages — these never
#      show up in `php -l`, and a single bad escape silently kills a whole
#      page's behaviour (this is how booking.php's Confirm button broke)
#   3. unescaped interpolation into innerHTML / bindPopup (stored XSS)
#   4. clean() applied to a value on its way into SQL (breaks search)
#   5. <label> elements with no `for=` (unlabelled form fields)
#   6. label for= pointing at an id that doesn't exist
set -uo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP_BIN:-php}"
command -v "$PHP" >/dev/null 2>&1 || {
  for c in /c/wamp64/bin/php/php8.2.29/php.exe /c/wamp64/bin/php/php8.3.28/php.exe; do
    [ -x "$c" ] && PHP="$c" && break
  done
}
fail=0
note() { printf '  %s\n' "$*"; }

echo "== 1. PHP syntax =="
while IFS= read -r f; do
  out=$("$PHP" -l "$f" 2>&1) || true
  case "$out" in *"No syntax errors"*) ;; *) note "FAIL $f: $out"; fail=1;; esac
done < <(find . -name '*.php' -not -path './vendor/*')
[ $fail -eq 0 ] && note "ok"

echo "== 2. inline JS syntax in .php pages =="
if command -v node >/dev/null 2>&1; then
  tmp=$(mktemp -d)
  while IFS= read -r f; do
    # strip PHP tags to a harmless literal, then parse each <script> block
    "$PHP" -r '
      $f=$argv[1]; $s=file_get_contents($f); $n=0;
      if (preg_match_all("#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#s",$s,$m)) {
        foreach ($m[1] as $i=>$js) {
          $js=preg_replace("/<\?(php|=).*?\?>/s","0",$js);
          file_put_contents($argv[2]."/".str_replace(["./","/"],["","_"],$f).".$i.js",$js); $n++;
        }
      }' "$f" "$tmp" 2>/dev/null
  done < <(find . -name '*.php' -not -path './vendor/*')
  for j in "$tmp"/*.js; do
    [ -e "$j" ] || continue
    if ! err=$(node --check "$j" 2>&1); then
      note "FAIL ${j##*/}: $(echo "$err" | sed -n '3p;4p' | tr '\n' ' ')"; fail=1
    fi
  done
  for j in assets/js/*.js; do
    if ! err=$(node --check "$j" 2>&1); then note "FAIL $j: $err"; fail=1; fi
  done
  rm -rf "$tmp"
  [ $fail -eq 0 ] && note "ok"
else
  note "skipped (node not installed)"
fi

echo "== 3. unescaped interpolation into HTML sinks =="
hits=$(grep -rnE '(innerHTML|insertAdjacentHTML|bindPopup)' --include='*.php' --include='*.js' . 2>/dev/null \
  | grep -E '\$\{[^}]*\}|\+ *[a-z_]+\.(station_name|city|address|operator|label|name|remarks|fullname)' \
  | grep -v 'APP.esc' | grep -v 'APP.escJs' || true)
if [ -n "$hits" ]; then
  echo "$hits" | while IFS= read -r l; do note "CHECK ${l:0:150}"; done
  note "(review each: values from the DB or a third-party API must go through APP.esc)"
else
  note "ok"
fi

echo "== 4. clean() on a value heading into SQL =="
hits=$(grep -rnE '\$[a-z_]+ *= *clean\(\$_(GET|POST)\[.(q|search|city|barangay|status)' --include='*.php' . 2>/dev/null || true)
if [ -n "$hits" ]; then
  echo "$hits" | while IFS= read -r l; do note "CHECK $l"; done
  note "(clean() HTML-escapes; use sanitize() for DB-bound values, clean() only at output)"
else
  note "ok"
fi

echo "== 5/6. form label associations =="
"$PHP" -r '
$bad=0; $checked=0; $unlabelled=0;
foreach (array_merge(glob("*.php"), glob("admin/*.php")) as $f) {
  $s=file_get_contents($f);
  preg_match_all("/\bid=\"([^\"]+)\"/",$s,$im); $ids=array_flip($im[1]);
  // A label that WRAPS its own control is associated without needing for=,
  // so only flag labels having neither for= nor a nested form control.
  preg_match_all("#<label(?![^>]*\bfor=)[^>]*>(.*?)</label>#s",$s,$nm);
  foreach ($nm[1] as $inner) {
    if (!preg_match("/<(input|select|textarea)\b/",$inner)) {
      printf("  FAIL %s: <label> with neither for= nor a nested control\n",$f);
      $unlabelled++;
    }
  }
  preg_match_all("/<label[^>]*\bfor=\"([^\"]+)\"/",$s,$fm);
  foreach ($fm[1] as $t) { $checked++; if (!isset($ids[$t])) { printf("  FAIL %s: for=\"%s\" matches no id\n",$f,$t); $bad++; } }
}
printf("  %d for= refs checked, %d dangling, %d unlabelled\n",$checked,$bad,$unlabelled);
exit(($bad+$unlabelled)>0?1:0);' || fail=1

echo
if [ $fail -eq 0 ]; then echo "All checks passed."; else echo "Some checks FAILED (see above)."; fi
exit $fail
