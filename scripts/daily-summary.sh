#!/usr/bin/env bash
set -euo pipefail

main() {
    export TZ="America/Sao_Paulo"
    local root compose summary latest backup_line files files_part disk_used disk_line
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    compose="docker compose -f docker-compose.prod.yml"

    cd "$root"

    if ! summary="$($compose exec -T app php artisan marcai:telegram --resumo 2>/dev/null)"; then
        summary="Marcaí · resumo do dia: não consegui falar com a aplicação (container fora ou deploy em andamento)."
    fi

    latest="$(ls -t backups/marcai-2*.sql.gz 2>/dev/null | head -n 1 || true)"

    if [ -z "$latest" ]; then
        backup_line="Backup: ATENÇÃO, nenhum dump encontrado em backups/."
    elif [ -n "$(find "$latest" -mmin +1560)" ]; then
        backup_line="Backup: ATENÇÃO, o último é de $(date -r "$latest" '+%d/%m %H:%M'), mais de 26 horas atrás."
    else
        files="$(ls -t backups/marcai-arquivos-*.tar.gz 2>/dev/null | head -n 1 || true)"
        files_part=""
        if [ -n "$files" ]; then
            files_part=", $(du -h "$files" | cut -f1) de arquivos"
        fi
        backup_line="Backup: ok, $(date -r "$latest" '+%d/%m às %H:%M') ($(du -h "$latest" | cut -f1) de banco${files_part})."
    fi

    disk_used="$(df -P / | awk 'NR==2 {print $5}' | tr -d '%')"
    disk_line="Disco: ${disk_used}% usado ($(df -h / | awk 'NR==2 {print $4}') livres)."
    if [ "${disk_used:-0}" -ge 85 ]; then
        disk_line="Disco: ATENÇÃO, ${disk_used}% usado. Rode docker system df no servidor."
    fi

    summary="$(printf '%s\n%s\n%s' "$summary" "$backup_line" "$disk_line")"
    echo "$summary"
    "$root/scripts/notify.sh" "$summary" || true
}

main "$@"
