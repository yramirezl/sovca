#!/bin/bash
# Ejecuta diariamente el análisis productivo y registra la salida del proceso.
set -uo pipefail

APP="${SOVCA_APP_DIR:-/var/www/html/sovca}"
PHP="${SOVCA_PHP:-/usr/bin/php}"
LOG="${SOVCA_ANALISIS_PRODUCTIVO_LOG:-/opt/logs/analisis_productivo.log}"
ARGS=()

for ARG in "$@"; do
  case "$ARG" in
    --dry-run|--html|--help|--ayuda)
      ARGS+=("$ARG")
      ;;
    *)
      echo "Opción no reconocida: $ARG" >&2
      exit 2
      ;;
  esac
done

mkdir -p "$(dirname "$LOG")" 2>/dev/null || {
  echo "No se pudo crear $(dirname "$LOG")" >&2
  exit 1
}

if [[ ! -x "$PHP" ]]; then
  echo "No se encontró php ejecutable en '$PHP'" >> "$LOG"
  exit 1
fi

CONTROLADOR="$APP/alertas/controlador_analisis_productivo.php"
if [[ ! -f "$CONTROLADOR" ]]; then
  echo "No existe $CONTROLADOR" >> "$LOG"
  exit 1
fi

{
  echo "===== $(date '+%F %T') análisis productivo: inicio ${ARGS[*]:-} ====="
  cd "$APP/alertas" || exit 1
  "$PHP" -f "$CONTROLADOR" -- "${ARGS[@]}"
  ESTADO=$?
  echo "===== $(date '+%F %T') análisis productivo: fin (salida $ESTADO) ====="
  exit "$ESTADO"
} >> "$LOG" 2>&1
