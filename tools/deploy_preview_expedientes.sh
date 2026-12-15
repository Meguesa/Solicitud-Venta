#!/usr/bin/env bash
set -euo pipefail
root='solicitud-venta-qa/preview-expedientes-aprobados-20261215'
cd _preview
files=(lib/.htaccess lib/contratos-plantillas-v3.txt lib/importes-venta.php lib/contratos-corrida.php lib/contratos-procap.php lib/historial-correcciones.php lib/consulta-aprobadas.php lib/fondos.json inicio.css visor-sobreimpresion.css visor-sobreimpresion.mjs visor-sobreimpresion.php pdfjs/pdf.min.mjs pdfjs/pdf.worker.min.mjs pdfjs/LICENSE fondo.php)
shopt -s nullglob
fonts=("$root"/pdfjs/standard_fonts/*)
test "${#fonts[@]}" -gt 0
for f in "${fonts[@]}"; do
  n="${f##*/}"
  [[ "$n" =~ ^[a-zA-Z0-9_.-]+$ && "$n" != .* ]]
  test -f "$f" && test ! -L "$f"
  files+=("pdfjs/standard_fonts/$n")
done
# Entry point is published last, after all its dependencies.
files+=(expedientes-aprobados.php)
for f in "${files[@]}"; do
  [[ "$f" =~ ^[a-zA-Z0-9_./-]+$ && "$f" != *..* && "$f" != /* ]]
  test -s "$root/$f" && test ! -L "$root/$f"
  printf 'PLAN %s/%s\n' "$root" "$f"
done
if [[ "${PREVIEW_DRY_RUN:-0}" == 1 ]]; then
  echo 'DRY RUN: rutas QA verificadas; sin conexion a cPanel.'
  exit 0
fi
: "${FTP_SERVER:?}" "${FTP_USERNAME:?}" "${FTP_PASSWORD:?}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
ftps() {
  {
    printf '%s\n' 'set cmd:fail-exit true' 'set ftp:passive-mode true' 'set ftp:ssl-force true' 'set ftp:ssl-protect-data true' 'set ftp:ssl-auth TLS' 'set ftp:sync-mode true' 'set ssl:verify-certificate true' 'set ssl:check-hostname true' 'set net:timeout 20' 'set net:max-retries 1' 'set xfer:use-temp-file true' 'set xfer:temp-file-name .sv-preview-*'
    cat "$1"
    printf 'bye\n'
  } | timeout --kill-after=5s 240s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21"
}
batch="$tmp/deploy.lftp"
: > "$batch"
for d in "$root" "$root/lib" "$root/pdfjs" "$root/pdfjs/standard_fonts"; do
  printf "cls -d '%s' > /dev/null || mkdir -pf '%s'\ncls -d '%s' > /dev/null\n" "$d" "$d" "$d" >> "$batch"
done
i=0
for f in "${files[@]}"; do
  i=$((i+1))
  printf "put '%s' -o '%s'\nget '%s' -o '%s'\n" "$root/$f" "$root/$f" "$root/$f" "$tmp/$i" >> "$batch"
done
ftps "$batch"
i=0
for f in "${files[@]}"; do
  i=$((i+1))
  cmp -s "$root/$f" "$tmp/$i"
  printf 'VERIFICADO QA: %s/%s\n' "$root" "$f"
done
echo "VISTA_PREVIA_PUBLICADA: $i archivos QA verificados; ninguna ruta de produccion modificada."
