#!/usr/bin/env bash
set -euo pipefail
# Repair partial deployments with bounded, individual transfers. No remote deletes.
DEPLOY_SCOPE="${SOLICITUD_DEPLOY_SCOPE:-completo}"
DRY_RUN="${SOLICITUD_DEPLOY_DRY_RUN:-0}"
case "$DEPLOY_SCOPE" in
  interfaz|ui) DEPLOY_SCOPE=ui ;;
  ayuda) DEPLOY_SCOPE=ayuda ;;
  correccion|correction) DEPLOY_SCOPE=correction ;;
  seguimiento_correcciones) DEPLOY_SCOPE=correction_tracking ;;
  vobo_importes) DEPLOY_SCOPE=vobo_importes ;;
  modalidad_pago) DEPLOY_SCOPE=modalidad_pago ;;
  urna_cremacion) DEPLOY_SCOPE=urna_cremacion ;;
  referencias_contrato) DEPLOY_SCOPE=referencias_contrato ;;
  historial_seguimiento) DEPLOY_SCOPE=historial_seguimiento ;;
  expedientes_aprobados) DEPLOY_SCOPE=expedientes_aprobados ;;
  af_apodaca) DEPLOY_SCOPE=af_apodaca ;;
  fondo_apodaca) DEPLOY_SCOPE=fondo_apodaca ;;
  contratos_calibrados) DEPLOY_SCOPE=contratos_calibrados ;;
  actualizacion_version) DEPLOY_SCOPE=actualizacion_version ;;
  submenus) DEPLOY_SCOPE=submenus ;;
  estatus_cierre) DEPLOY_SCOPE=estatus_cierre ;;
  sesion|session) DEPLOY_SCOPE=session ;;
  completo|full) DEPLOY_SCOPE=full ;;
  *) echo "Alcance invalido: $DEPLOY_SCOPE" >&2; exit 2 ;;
esac
case "$DRY_RUN" in 0|1) ;; *) exit 2 ;; esac

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT
declare -a FILES=()
declare -A SEEN=()
assert_allowed() {
  local file="$1"
  case "$file" in
    solicitud-venta/*|api/solicitud-venta/*|firma/*) ;;
    *) echo "Destino prohibido: $file" >&2; return 1 ;;
  esac
  if [[ "$file" == *".."* || "$file" == *"//"* || ! "$file" =~ ^[a-zA-Z0-9_./-]+$ ]]; then
    echo "Ruta invalida: $file" >&2; return 1
  fi
}
add_file() {
  local file="$1"
  assert_allowed "$file"
  [[ -f "$file" && -s "$file" && ! -L "$file" ]] || { echo "Archivo invalido: $file" >&2; return 1; }
  if [[ -z "${SEEN[$file]+present}" ]]; then
    FILES+=("$file"); SEEN["$file"]=1
  fi
}
add_tree() {
  local folder="$1" file
  [[ -d "$folder" && ! -L "$folder" ]]
  if [[ -n "$(find "$folder" -type l -print -quit)" ]]; then
    echo "Paquete contiene enlaces simbolicos: $folder" >&2; return 1
  fi
  while IFS= read -r -d '' file; do
    add_file "$file"
  done < <(find "$folder" -type f -print0 | sort -z)
}
add_backend() {
  local helper
  # Install dependencies before endpoints that require them.
  for helper in evidencias-venta.php importes-venta.php _common.php pdf-final-lib.php notificaciones-flujo.php; do
    add_file "api/solicitud-venta/$helper"
  done
  add_tree api/solicitud-venta
}
case "$DEPLOY_SCOPE" in
  estatus_cierre)
    add_file api/solicitud-venta/cierre-operativo.php
    add_file solicitud-venta/inicio/expedientes-aprobados.php
    ;;
  submenus)
    add_file solicitud-venta/inicio/expedientes-aprobados.php
    add_file solicitud-venta/inicio/cierre-operativo.php
    add_file solicitud-venta/ayuda/index.php
    ;;
  actualizacion_version)
    add_file api/solicitud-venta/version-herramienta.php
    add_file solicitud-venta/inicio/index.php
    add_file solicitud-venta/vobo/index.php
    add_file solicitud-venta/index.php
    ;;
  contratos_calibrados)
    add_file api/solicitud-venta/contratos-plantillas-v3.txt
    add_file api/solicitud-venta/contratos-procap.php
    add_file solicitud-venta/inicio/expedientes-aprobados.php
    ;;
  fondo_apodaca)
    add_file solicitud-venta/inicio/expedientes-aprobados.php
    ;;
  af_apodaca)
    add_file api/solicitud-venta/contratos-plantillas-v3.txt
    add_file api/solicitud-venta/contratos-procap.php
    ;;
  full)
    add_backend
    add_tree firma
    add_tree solicitud-venta
    ;;
  session) add_backend ;;
  ui) add_tree solicitud-venta ;;
  ayuda)
    # Protección antes de publicar vídeos; los enlaces se publican al final.
    add_file solicitud-venta/ayuda/media/.htaccess
    add_tree solicitud-venta/ayuda/media
    add_tree solicitud-venta/ayuda
    add_file solicitud-venta/index.php
    add_file solicitud-venta/inicio/index.php
    add_file solicitud-venta/vobo/index.php
    ;;
  historial_seguimiento)
    # Solo evidencia histórica y consulta gerencial. Dependencias primero, UI al final.
    add_file api/solicitud-venta/historial-correcciones.php
    add_file api/solicitud-venta/autorizacion.php
    add_file api/solicitud-venta/historial-archivo.php
    add_file api/solicitud-venta/vobo.php
    add_file solicitud-venta/vobo/vobo.css
    add_file solicitud-venta/vobo/vobo.js
    add_file solicitud-venta/vobo/index.php
    ;;
  expedientes_aprobados)
    # Nuevo modulo independiente; menu de inicio al final.
    add_file api/solicitud-venta/consulta-aprobadas.php
    add_file solicitud-venta/inicio/fondo.php
    add_file solicitud-venta/inicio/expedientes-aprobados.php
    add_file api/solicitud-venta/contratos-procap.php
    add_file solicitud-venta/inicio/index.php
    ;;
  referencias_contrato)
    # Clave de lujo y referencia aprobada en sobreimpresion. Sin calibracion de papel.
    add_file api/solicitud-venta/componentes.php
    add_file api/solicitud-venta/servicios.php
    add_file api/solicitud-venta/contratos-procap.php
    add_file solicitud-venta/config.js
    ;;
  urna_cremacion)
    # Solo la regla de captura y la normalizacion al guardar una urna.
    add_file api/solicitud-venta/componentes.php
    add_file solicitud-venta/config.js
    ;;
  modalidad_pago)
    # Solo presentacion de modalidad y recursos de revision; dependencia primero.
    add_file api/solicitud-venta/importes-venta.php
    add_file api/solicitud-venta/vobo.php
    add_file api/solicitud-venta/pdf-final-layout-v3.php
    add_file api/solicitud-venta/notificaciones-flujo.php
    add_file api/solicitud-venta/notificar-cobranza.php
    add_file api/solicitud-venta/notificar-expediente-final.php
    add_file solicitud-venta/vobo/vobo.js
    add_file solicitud-venta/vobo/index.php
    add_file solicitud-venta/financiamiento-integracion.js
    ;;
  vobo_importes)
    # Actualizacion de lectura financiera, sin tocar la captura ni los contratos.
    add_file api/solicitud-venta/vobo.php
    add_file solicitud-venta/vobo/vobo.js
    add_file solicitud-venta/vobo/index.php
    ;;
  correction_tracking)
    # Alcance exclusivo de la incidencia; dependencias primero.
    add_file api/solicitud-venta/_borrador-cancelacion.php
    add_file api/solicitud-venta/correcciones-seguimiento.php
    add_file api/solicitud-venta/correccion-estado.php
    add_file api/solicitud-venta/reabrir-correccion.php
    add_file api/solicitud-venta/vobo.php
    add_file solicitud-venta/vobo/vobo.js
    add_file solicitud-venta/vobo/index.php
    add_file solicitud-venta/app.js
    add_file solicitud-venta/persistencia.js
    add_file solicitud-venta/sucursales-componentes.js
    add_file solicitud-venta/correccion-validacion.js
    add_file solicitud-venta/correccion.js
    add_file api/solicitud-venta/componentes.php
    add_file api/solicitud-venta/validar.php
    add_file api/solicitud-venta/iniciar-firma-remota.php
    add_file api/solicitud-venta/cancelar-borrador.php
    add_file api/solicitud-venta/mis-solicitudes.php
    add_file solicitud-venta/inicio/inicio.css
    add_file solicitud-venta/inicio/inicio.js
    add_file solicitud-venta/inicio/index.php
    add_file api/solicitud-venta/contratos-plantillas-v3.txt
    add_file api/solicitud-venta/contratos-corrida.php
    add_file api/solicitud-venta/contratos-procap.php
    add_file api/solicitud-venta/notificar-expediente-final.php
    ;;
  correction)
    add_file api/solicitud-venta/reabrir-correccion.php
    add_file solicitud-venta/correccion-validacion.js
    add_file solicitud-venta/correccion.js
    add_file solicitud-venta/index.html
    ;;
esac
COUNT="${#FILES[@]}"
[[ "$COUNT" -gt 0 ]]
echo "Alcance: $DEPLOY_SCOPE; archivos autorizados: $COUNT"
echo "Solo solicitud-venta/, api/solicitud-venta/ y firma/. Sin borrado remoto."
if [[ "$DRY_RUN" == 1 ]]; then
  printf 'PLAN %s\n' "${FILES[@]}"
  exit 0
fi

: "${FTP_SERVER:?FTP_SERVER no configurado}"
: "${FTP_USERNAME:?FTP_USERNAME no configurado}"
: "${FTP_PASSWORD:?FTP_PASSWORD no configurado}"

COMMON="$TMP_DIR/common.lftp"
cat > "$COMMON" <<'LFTP'
set cmd:fail-exit true
set ftp:passive-mode true
set ftp:ssl-force true
set ftp:ssl-protect-data true
set ftp:ssl-auth TLS
set ftp:sync-mode true
set ssl:verify-certificate true
set ssl:check-hostname true
set net:timeout 15
set net:max-retries 1
set net:reconnect-interval-base 2
set net:reconnect-interval-max 5
set xfer:timeout 20
set xfer:clobber true
set xfer:make-backup false
set xfer:keep-backup false
set xfer:use-temp-file true
set xfer:temp-file-name .sv-upload-*
LFTP

remote_op() {
  local commands="$1"
  {
    cat "$COMMON"
    printf '%s\n' "$commands" 'bye'
  } | timeout --kill-after=5s 45s lftp -u "$FTP_USERNAME","$FTP_PASSWORD" "ftp://$FTP_SERVER:21"
}
VERIFIED=0
UPLOADED=0
MATCHED=0
download="$TMP_DIR/verify.bin"
verify_existing() {
  local file="$1"
  rm -f "$download" "$TMP_DIR/.sv-upload-verify.bin"
  remote_op "get '$file' -o '$download'" && cmp -s "$file" "$download"
}
publish_file() {
  local file="$1" attempt rc
  echo "[$((VERIFIED+1))/$COUNT] $file"
  if verify_existing "$file"; then
    MATCHED=$((MATCHED+1))
    VERIFIED=$((VERIFIED+1))
    echo "VERIFICADO sin cambios: $file"
    return 0
  fi
  for attempt in 1 2 3; do
    rm -f "$download" "$TMP_DIR/.sv-upload-verify.bin"
    echo "Transferencia $attempt/3: $file"
    # Temporary remote file and rename are handled by lftp. Do not remove originals.
    if remote_op "$(printf "put '%s' -o '%s'\nget '%s' -o '%s'" "$file" "$file" "$file" "$download")"; then
      if cmp -s "$file" "$download"; then
        UPLOADED=$((UPLOADED+1))
        VERIFIED=$((VERIFIED+1))
        echo "VERIFICADO publicado: $file"
        return 0
      fi
      echo "ERROR contenido remoto distinto: $file" >&2
    else
      rc=$?
      echo "ERROR FTPS codigo $rc: $file" >&2
    fi
    # If put succeeded but the readback failed, resume by checking current bytes.
    if verify_existing "$file"; then
      UPLOADED=$((UPLOADED+1))
      VERIFIED=$((VERIFIED+1))
      echo "VERIFICADO tras reconexion: $file"
      return 0
    fi
    if [[ "$attempt" -lt 3 ]]; then sleep "$((attempt*2))"; fi
  done
  echo "PUBLICACION INCOMPLETA: $file; verificados=$VERIFIED/$COUNT" >&2
  return 1
}
if [[ "$DEPLOY_SCOPE" == submenus || "$DEPLOY_SCOPE" == estatus_cierre ]]; then
  # Los dos alcances reutilizan el CSS vigente. No actualizar archivos desconocidos.
  if [[ "$DEPLOY_SCOPE" == submenus ]]; then [[ "$COUNT" == 3 ]]; else [[ "$COUNT" == 2 ]]; fi
  verify_existing solicitud-venta/inicio/inicio.css || { echo "PREVUELO BLOQUEADO: CSS de inicio distinto" >&2; exit 1; }
  mkdir -p "$TMP_DIR/submenus-backup"
  for file in "${FILES[@]}"; do
    case "$file" in
      api/solicitud-venta/cierre-operativo.php) previous=3c673260eb207fff410d9f8f8f6207e46615c8cf ;;
      solicitud-venta/inicio/expedientes-aprobados.php)
        if [[ "$DEPLOY_SCOPE" == estatus_cierre ]]; then previous=e13d1264c888b2de193cb26fdd226cbaac97f422; else previous=467fac8ec4c331b8ef63596813258cdb8e1cd8bb; fi
        ;;
      solicitud-venta/inicio/cierre-operativo.php) previous=5c8350febedae8a61478343747609c3e381c6463 ;;
      solicitud-venta/ayuda/index.php) previous=ffb5faf3331f9d7ec141d414d02d13930b79b3cb ;;
      *) exit 1 ;;
    esac
    rm -f "$download"
    remote_op "get '$file' -o '$download'"
    if [[ "$(git hash-object --no-filters "$download")" != "$previous" ]] && ! cmp -s "$file" "$download"; then
      echo "PREVUELO BLOQUEADO: versión remota desconocida: $file" >&2; exit 1
    fi
    mkdir -p "$TMP_DIR/submenus-backup/$(dirname "$file")"
    cp "$download" "$TMP_DIR/submenus-backup/$file"
    echo "PREVUELO respaldo verificado: $file"
  done
  complete=1
  attempted=()
  for file in "${FILES[@]}"; do
    attempted+=("$file")
    if ! publish_file "$file"; then complete=0; break; fi
  done
  if [[ "$complete" == 1 ]]; then
    for file in "${FILES[@]}"; do
      verify_existing "$file" || complete=0
    done
    verify_existing solicitud-venta/inicio/inicio.css || complete=0
  fi
  if [[ "$complete" != 1 ]]; then
    restored=1
    for file in "${attempted[@]}"; do
      rm -f "$download"
      if ! remote_op "get '$file' -o '$download'"; then restored=0; continue; fi
      if cmp -s "$TMP_DIR/submenus-backup/$file" "$download"; then continue; fi
      # No sustituir una edición concurrente desconocida.
      if ! cmp -s "$file" "$download"; then
        echo "REVERSION REQUIERE REVISION: contenido no reconocido $file" >&2; restored=0; continue
      fi
      rm -f "$download"
      if ! remote_op "put '$TMP_DIR/submenus-backup/$file' -o '$file'" || ! remote_op "get '$file' -o '$download'" || ! cmp -s "$TMP_DIR/submenus-backup/$file" "$download"; then
        echo "REVERSION INCOMPLETA: $file" >&2; restored=0
      fi
    done
    [[ "$restored" == 1 ]] && echo "REVERSIÓN VERIFICADA" >&2
    exit 1
  fi
  echo "PUBLICACION_VERIFICADA total=$COUNT verificados=$COUNT $DEPLOY_SCOPE"
  exit 0
fi
if [[ "$DEPLOY_SCOPE" == fondo_apodaca ]]; then
  # Verificar que el motor y el mapa exacto aprobado permanezcan en producción.
  for dep in api/solicitud-venta/contratos-plantillas-v3.txt api/solicitud-venta/contratos-procap.php solicitud-venta/inicio/fondo.php; do
    if ! verify_existing "$dep"; then
      echo "PREVUELO BLOQUEADO: dependencia remota diferente: $dep" >&2; exit 1
    fi
    echo "PREVUELO dependencia verificada: $dep"
  done
  file=solicitud-venta/inicio/expedientes-aprobados.php
  rm -f "$download"
  remote_op "get '$file' -o '$download'"
  actual="$(git hash-object --no-filters "$download")"
  if [[ "$actual" != "4b9b712913046474de1945881c9dabfcc6ce701c" ]] && ! cmp -s "$file" "$download"; then
    echo "PREVUELO BLOQUEADO: versión remota desconocida del visor" >&2; exit 1
  fi
  echo "PREVUELO visor anterior o candidato verificado"
fi
if [[ "$DEPLOY_SCOPE" == contratos_calibrados ]]; then
  [[ "$COUNT" == 3 ]]
  deps=(api/solicitud-venta/importes-venta.php api/solicitud-venta/contratos-corrida.php api/solicitud-venta/consulta-aprobadas.php api/solicitud-venta/notificar-expediente-final.php solicitud-venta/inicio/fondo.php)
  for dep in "${deps[@]}"; do
    if ! verify_existing "$dep"; then
      echo "PREVUELO BLOQUEADO: dependencia remota diferente: $dep" >&2; exit 1
    fi
    echo "PREVUELO dependencia verificada: $dep"
  done
  batch=''
  for file in "${FILES[@]}"; do
    case "$file" in
      api/solicitud-venta/contratos-plantillas-v3.txt) previous=d27fc17fa6c189c9ca6d187fece0465c14b6ef8c ;;
      api/solicitud-venta/contratos-procap.php) previous=883b35feac91db7b212738572f0ad1d92f6afdb0 ;;
      solicitud-venta/inicio/expedientes-aprobados.php) previous=2fb488049de56fa86ecce6c990a4f06b3b1a84cc ;;
      *) exit 1 ;;
    esac
    rm -f "$download" "$TMP_DIR/.sv-upload-verify.bin"
    remote_op "get '$file' -o '$download'"
    if [[ "$(git hash-object --no-filters "$download")" != "$previous" ]] && ! cmp -s "$file" "$download"; then
      echo "PREVUELO BLOQUEADO: versión remota desconocida: $file" >&2; exit 1
    fi
    cp "$download" "$TMP_DIR/${file##*/}"
    batch+="put '$file' -o '$file'"$'\n'
    echo "PREVUELO respaldo verificado: $file"
  done
  complete=1
  if ! remote_op "$batch"; then complete=0; fi
  for file in "${FILES[@]}" "${deps[@]}"; do
    if ! verify_existing "$file"; then complete=0; else echo "VERIFICADO: $file"; fi
  done
  if [[ "$complete" != 1 ]]; then
    restored=1
    for file in "${FILES[@]}"; do
      rm -f "$download" "$TMP_DIR/.sv-upload-verify.bin"
      if ! remote_op "put '$TMP_DIR/${file##*/}' -o '$file'" || ! remote_op "get '$file' -o '$download'" || ! cmp -s "$TMP_DIR/${file##*/}" "$download"; then
        echo "REVERSION INCOMPLETA: $file" >&2; restored=0
      else
        echo "REVERTIDO: $file"
      fi
    done
    [[ "$restored" == 1 ]] && echo "REVERSIÓN VERIFICADA" >&2
    exit 1
  fi
  echo "PUBLICACION_VERIFICADA total=3 verificados=3 contratos_calibrados"
  exit 0
fi
if [[ "$DEPLOY_SCOPE" == af_apodaca ]]; then
  [[ "$COUNT" == 2 ]]
  batch=''
  for file in "${FILES[@]}"; do
    case "$file" in
      api/solicitud-venta/contratos-plantillas-v3.txt) previous=ccf1309357ee138b11a05b1dbe0030c653fcb3b8 ;;
      api/solicitud-venta/contratos-procap.php) previous=daadc5dc606064bcce727404dd35efdeb272e6fe ;;
      *) exit 1 ;;
    esac
    rm -f "$download"
    remote_op "get '$file' -o '$download'"
    [[ "$(git hash-object --no-filters "$download")" == "$previous" ]] || cmp -s "$file" "$download" || exit 1
    cp "$download" "$TMP_DIR/${file##*/}"
    batch+="put '$file' -o '$file'"$'\n'
  done
  if ! remote_op "$batch" || ! verify_existing "${FILES[0]}" || ! verify_existing "${FILES[1]}"; then
    for file in "${FILES[@]}"; do
      remote_op "put '$TMP_DIR/${file##*/}' -o '$file'"
    done
    exit 1
  fi
  echo "PUBLICACION_VERIFICADA total=2 verificados=2 af_apodaca"
  exit 0
fi
if [[ "$DEPLOY_SCOPE" == expedientes_aprobados ]]; then
  # Comprobar las dependencias ya instaladas y los dos archivos existentes.
  for dep in api/solicitud-venta/autorizacion.php api/solicitud-venta/historial-correcciones.php api/solicitud-venta/importes-venta.php api/solicitud-venta/contratos-corrida.php api/solicitud-venta/contratos-plantillas-v3.txt; do
    if ! verify_existing "$dep"; then
      echo "PREVUELO BLOQUEADO: dependencia remota diferente: $dep" >&2; exit 1
    fi
    echo "PREVUELO dependencia verificada: $dep"
  done
  for file in api/solicitud-venta/contratos-procap.php solicitud-venta/inicio/index.php; do
    case "$file" in
      api/solicitud-venta/contratos-procap.php) previous=02aea06809892cbfece0528df29c56b47f612f8f ;;
      solicitud-venta/inicio/index.php) previous=b9bbc06d302117e9d9b00b269e340e4332907f3f ;;
    esac
    rm -f "$download" "$TMP_DIR/.sv-upload-verify.bin"
    remote_op "get '$file' -o '$download'"
    actual="$(git hash-object --no-filters "$download")"
    if [[ "$actual" != "$previous" ]] && ! cmp -s "$file" "$download"; then
      echo "PREVUELO BLOQUEADO: versión remota no reconocida de $file" >&2; exit 1
    fi
    echo "PREVUELO versión anterior o candidato verificados: $file"
  done
fi
for file in "${FILES[@]}"; do
  publish_file "$file" || exit 1
done
[[ "$VERIFIED" -eq "$COUNT" ]]
if [[ "$DEPLOY_SCOPE" == fondo_apodaca ]]; then
  for dep in api/solicitud-venta/contratos-plantillas-v3.txt api/solicitud-venta/contratos-procap.php solicitud-venta/inicio/fondo.php; do
    verify_existing "$dep" || exit 1
    echo "POSTVUELO dependencia sin cambios: $dep"
  done
fi
echo "PUBLICACION_VERIFICADA total=$COUNT verificados=$VERIFIED actualizados=$UPLOADED coincidentes=$MATCHED"

