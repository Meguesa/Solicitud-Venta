#!/usr/bin/env bash
# Idempotent preflight: this folder can already exist after an interrupted run.
# Run from _deploy. Do not alter or delete any other folder.
set -euo pipefail
: "${FTP_SERVER:?FTP_SERVER no configurado}"
: "${FTP_USERNAME:?FTP_USERNAME no configurado}"
: "${FTP_PASSWORD:?FTP_PASSWORD no configurado}"
folder=solicitud-venta/ayuda/media
guard="$folder/.htaccess"
test -f "$guard"
grep -Fxq 'Require all denied' "$guard"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
common="$tmp/common.lftp"
cat > "$common" <<'LFTP'
set cmd:fail-exit true
set ftp:passive-mode true
set ftp:ssl-force true
set ftp:ssl-protect-data true
set ftp:ssl-auth TLS
set ssl:verify-certificate true
set ssl:check-hostname true
set ftp:sync-mode true
set net:timeout 20
set net:max-retries 1
set net:reconnect-interval-base 2
set xfer:timeout 25
set xfer:use-temp-file true
set xfer:temp-file-name .sv-help-upload-*
set xfer:clobber true
set xfer:make-backup false
set xfer:keep-backup false
LFTP
remote(){
    { cat "$common"; printf '%s\n' "$1" bye; } |
        timeout --kill-after=5s 60s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21"
}
ensure_folder(){
    local attempt
    for attempt in 1 2 3; do
        if remote "cd '$folder'"; then
            echo "CARPETA_VERIFICADA: $folder"
            return 0
        fi
        echo "Preparando carpeta de Ayuda ($attempt/3)"
        # Some cPanel FTP servers answer 550 even to mkdir -p when a
        # directory exists. Never count mkdir itself as proof of success.
        if ! remote "mkdir -p '$folder'"; then
            echo "mkdir no confirmado; se verificara acceso con CWD"
        fi
        if remote "cd '$folder'"; then
            echo "CARPETA_VERIFICADA: $folder"
            return 0
        fi
        if [[ "$attempt" -lt 3 ]]; then sleep "$attempt"; fi
    done
    echo "ERROR: no es posible acceder a la carpeta de Ayuda" >&2
    return 1
}
put_verify(){
    local source="$1" target="$2" attempt
    local dest="$tmp/readback"
    for attempt in 1 2 3; do
        rm -f "$dest"
        if remote "get '$target' -o '$dest'" && cmp -s "$source" "$dest"; then
            echo "PROTECCION_VERIFICADA sin cambios: $target"
            return 0
        fi
        rm -f "$dest"
        if remote "$(printf "put '%s' -o '%s'\nget '%s' -o '%s'" "$source" "$target" "$target" "$dest")" && cmp -s "$source" "$dest"; then
            echo "PROTECCION_VERIFICADA publicada: $target"
            return 0
        fi
        if [[ "$attempt" -lt 3 ]]; then sleep "$attempt"; fi
    done
    echo "ERROR: no se verifico proteccion $target" >&2
    return 1
}
ensure_folder
put_verify "$guard" "$guard"
printf '%s' '<?php http_response_code(403); exit; __halt_compiler();SV_AYUDA_PROBE_NO_PUBLICAR' > "$tmp/probe.php"
put_verify "$tmp/probe.php" "$folder/probe.php"
echo "PREFLIGHT_AYUDA_OK"
