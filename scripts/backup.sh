#!/usr/bin/env bash
set -Eeuo pipefail

KEEP_DAYS=14
CHECK_DB="marcai_restore_check"

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
compose="docker compose -f docker-compose.prod.yml"
step="inicio"

log() {
    echo "[$(date -Is)] $*"
}

sql() {
    $compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root -N -B "$@"' sh "$@"
}

fail() {
    local message="Backup do Marcai FALHOU na etapa: ${step}. Os backups anteriores continuam em ~/app/backups."
    log "$message"
    sql -e "DROP DATABASE IF EXISTS ${CHECK_DB}" >/dev/null 2>&1 || true
    "$root/scripts/notify.sh" "$message" || true
}

main() {
    cd "$root"

    exec 9>/tmp/marcai-backup.lock
    if ! flock -n 9; then
        log "outro backup em andamento, saindo"
        return 0
    fi

    trap fail ERR

    local stamp database dump files tables live_tables tenants live_tenants appointments live_appointments
    stamp="$(date +%Y%m%d-%H%M)"
    dump="backups/marcai-${stamp}.sql.gz"
    files="backups/marcai-arquivos-${stamp}.tar.gz"
    mkdir -p backups

    step="dump do banco"
    database="$($compose exec -T mysql sh -c 'printf %s "$MYSQL_DATABASE"')"
    $compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -u root --single-transaction --routines --triggers --no-tablespaces "$MYSQL_DATABASE"' \
        | gzip > "${dump}.partial"

    step="conferencia do dump"
    gzip -t "${dump}.partial"
    zcat "${dump}.partial" | tail -n 1 | grep -q "Dump completed"
    mv "${dump}.partial" "$dump"

    step="copia das fotos, logos e anexos"
    docker run --rm --volumes-from "$($compose ps -q app | head -n 1)":ro -v "$root/backups:/out" alpine \
        tar czf "/out/marcai-arquivos-${stamp}.tar.gz.partial" --exclude=app/private/materiais -C /var/www/html/storage app
    gzip -t "${files}.partial"
    mv "${files}.partial" "$files"

    step="restauracao de teste"
    sql -e "DROP DATABASE IF EXISTS ${CHECK_DB}; CREATE DATABASE ${CHECK_DB}"
    zcat "$dump" | $compose exec -T mysql sh -c "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -u root ${CHECK_DB}"

    step="comparacao com o banco em uso"
    tables="$(sql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${CHECK_DB}'")"
    live_tables="$(sql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${database}'")"
    tenants="$(sql -e "SELECT COUNT(*) FROM ${CHECK_DB}.tenants")"
    live_tenants="$(sql -e "SELECT COUNT(*) FROM \`${database}\`.tenants")"
    appointments="$(sql -e "SELECT COUNT(*) FROM ${CHECK_DB}.appointments")"
    live_appointments="$(sql -e "SELECT COUNT(*) FROM \`${database}\`.appointments")"
    sql -e "DROP DATABASE ${CHECK_DB}"

    test "$tables" -gt 0
    test "$tables" = "$live_tables"
    test "$tenants" -gt 0
    test "$tenants" -le "$live_tenants"
    test "$appointments" -le "$live_appointments"

    step="limpeza dos antigos"
    find backups -name 'marcai-*.gz' -mtime +"$KEEP_DAYS" -delete
    find backups -name '*.partial' -delete

    trap - ERR

    local summary
    summary="Backup do Marcai ok: ${tables} tabelas, ${tenants} negocios e ${appointments} agendamentos restaurados num banco de teste; $(du -h "$dump" | cut -f1) de banco e $(du -h "$files" | cut -f1) de arquivos. Guardando ${KEEP_DAYS} dias, $(ls backups/marcai-2*.sql.gz | wc -l | tr -d ' ') copias hoje."
    log "$summary"

    if [ "$(date +%u)" = "1" ] || [ "${BACKUP_NOTIFY:-}" = "sempre" ]; then
        "$root/scripts/notify.sh" "$summary" || true
    fi
}

main "$@"
