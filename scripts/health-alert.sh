#!/usr/bin/env bash
set -euo pipefail

MAX_CHARS=3500

send() {
    local root="$1" text="$2"
    text="$(printf '%s' "$text" | sed -E 's/[[:space:]]+$//')"

    if [ -z "$text" ]; then
        return 0
    fi

    echo "$text"
    "$root/scripts/notify.sh" "$(printf '%s' "$text" | head -c "$MAX_CHARS")" || true
}

main() {
    local root compose lock summary alerts
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    compose="docker compose -f docker-compose.prod.yml"
    lock="/tmp/marcai-health.lock"

    cd "$root"

    exec 9>"$lock"
    if ! flock -n 9; then
        echo "[$(date -Is)] outra checagem em andamento, saindo"
        return 0
    fi

    if summary="$($compose exec -T app php artisan marcai:saude --novos 2>/dev/null)"; then
        send "$root" "$summary"
    else
        echo "[$(date -Is)] nao consegui rodar o marcai:saude (container fora ou deploy em andamento); tenta de novo no proximo ciclo"
    fi

    if alerts="$($compose exec -T app php artisan marcai:telegram --alertas 2>/dev/null)"; then
        send "$root" "$alerts"
    else
        echo "[$(date -Is)] nao consegui rodar o marcai:telegram --alertas; tenta de novo no proximo ciclo"
    fi
}

main "$@"
