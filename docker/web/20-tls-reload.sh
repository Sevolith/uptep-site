#!/bin/sh
# Si UPTEP_TLS_RELOAD_INTERVAL > 0, recharge nginx périodiquement pour
# prendre en compte le renouvellement d'un certificat externe (Let's Encrypt).
set -e
interval=${UPTEP_TLS_RELOAD_INTERVAL:-0}
case "$interval" in
    ''|0|*[!0-9]*) exit 0 ;;
esac
nohup sh -c "while :; do sleep $interval; nginx -s reload; done" >/dev/null 2>&1 &
