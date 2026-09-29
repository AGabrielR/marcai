#!/usr/bin/env bash
set -euo pipefail

main() {
    export TZ="America/Sao_Paulo"
    local root compose code kernel when
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    compose="docker compose -f docker-compose.prod.yml"
    kernel="$(uname -r)"
    when="$(date '+%d/%m/%Y %H:%M')"

    cd "$root"

    code="000"
    for _ in $(seq 1 60); do
        code="$($compose exec -T nginx curl -s -o /dev/null -w '%{http_code}' \
            -H 'Host: marcaionline.com.br' http://localhost/login 2>/dev/null || echo 000)"
        if [ "$code" = "200" ]; then
            break
        fi
        sleep 5
    done

    if [ "$code" = "200" ]; then
        "$root/scripts/notify.sh" "Marcaí · servidor reiniciado em ${when} (kernel ${kernel}). Sistema no ar: /login respondeu 200."
    else
        "$root/scripts/notify.sh" "Marcaí · ATENÇÃO: servidor reiniciado em ${when}, mas o /login não respondeu 200 em 5 minutos (último: ${code}). Confira com ssh marcai."
    fi
}

main "$@"
