#!/usr/bin/env bash
set -euo pipefail

main() {
    local root env_file message
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    env_file="${DEPLOY_NOTIFY_ENV:-$root/.env.deploy}"
    message="${1:-}"

    if [ -z "$message" ]; then
        echo "uso: $0 \"mensagem\"" >&2
        return 2
    fi

    if [ ! -f "$env_file" ]; then
        return 0
    fi

    set +u
    # shellcheck disable=SC1090
    . "$env_file"
    set -u

    if [ -z "${TELEGRAM_BOT_TOKEN:-}" ] || [ -z "${TELEGRAM_CHAT_ID:-}" ]; then
        return 0
    fi

    local code
    code="$(curl -sS -m 10 -o /dev/null -w '%{http_code}' \
        --data-urlencode "chat_id=${TELEGRAM_CHAT_ID}" \
        --data-urlencode "text=${message}" \
        --data-urlencode "disable_web_page_preview=true" \
        "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/sendMessage" 2>/dev/null || echo 000)"

    if [ "$code" != "200" ]; then
        echo "[$(date +%FT%T%z)] aviso do Telegram falhou (HTTP ${code}) — o deploy nao e afetado" >&2
        return 1
    fi

    echo "[$(date +%FT%T%z)] aviso enviado ao Telegram"
}

main "$@"
