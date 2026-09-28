#!/usr/bin/env bash
set -euo pipefail

MAX_CHARS=3500

main() {
    local root compose lock summary
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    compose="docker compose -f docker-compose.prod.yml"
    lock="/tmp/marcai-health.lock"

    cd "$root"

    exec 9>"$lock"
    if ! flock -n 9; then
        echo "[$(date -Is)] outra checagem em andamento, saindo"
        return 0
    fi

    if ! summary="$($compose exec -T app php artisan marcai:saude --novos 2>/dev/null)"; then
        echo "[$(date -Is)] nao consegui rodar o marcai:saude (container fora ou deploy em andamento); tenta de novo no proximo ciclo"
        return 0
    fi

    summary="$(printf '%s' "$summary" | sed -E 's/[[:space:]]+$//')"

    if [ -z "$summary" ]; then
        echo "[$(date -Is)] nenhum erro novo"
        return 0
    fi

    echo "$summary"
    "$root/scripts/notify.sh" "$(printf '%s' "$summary" | head -c "$MAX_CHARS")" || true
}

main "$@"
