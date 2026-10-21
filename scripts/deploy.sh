#!/usr/bin/env bash
set -euo pipefail

MAX_ATTEMPTS=3
STEP_FILE="/tmp/marcai-deploy-step"
STATUS_KEY_FILE="/tmp/marcai-deploy-status-key"
WINDOW_TZ="${DEPLOY_WINDOW_TZ:-America/Manaus}"
WINDOW_HOUR="${DEPLOY_WINDOW_HOUR:-23}"
REQUEST_PATH="storage/app/private/deploy/request"

in_window() {
    [ "$(TZ="$WINDOW_TZ" date +%-H)" -eq "$WINDOW_HOUR" ]
}

read_request() {
    $1 exec -T app sh -c "cat $REQUEST_PATH 2>/dev/null" 2>/dev/null | head -n 1 || true
}

clear_request() {
    $1 exec -T app sh -c "rm -f $REQUEST_PATH" >/dev/null 2>&1 || true
}

publish_status() {
    local compose="$1" deployed="$2" remote="$3" force="${4:-0}" key at

    at="$(cat "$ROOT/.git/marcai-deployed-at" 2>/dev/null || echo '')"
    key="$deployed $remote $at"

    if [ "$force" -eq 0 ] && [ "$(cat "$STATUS_KEY_FILE" 2>/dev/null)" = "$key" ] && [ -n "$(find "$STATUS_KEY_FILE" -mmin -30 2>/dev/null)" ]; then
        return 0
    fi

    if {
        printf 'deployed\t%s\t%s\n' "$deployed" "$(git log --format=%s -1 "$deployed" 2>/dev/null)"
        git log --format='pending%x09%H%x09%s' "$deployed..$remote" 2>/dev/null | head -n 30
    } | $compose exec -T app php artisan marcai:deploy-status ${at:+--deployed-at="$at"} >/dev/null 2>&1; then
        echo "$key" > "$STATUS_KEY_FILE"
    fi
}

wait_reverb() {
    local compose="$1"

    for _ in $(seq 1 30); do
        if $compose exec -T reverb php -r 'exit(@fsockopen("127.0.0.1", 8080) ? 0 : 1);' 2>/dev/null; then
            return 0
        fi
        sleep 1
    done

    echo "[$(date -Is)] reverb nao aceitou conexao em 30 s"
    return 1
}

rollout_app() {
    local compose="$1" old new ready=0

    old="$($compose ps -q app | head -n 1)"

    if [ -z "$old" ]; then
        $compose up -d --no-deps app
        return
    fi

    $compose up -d --no-deps --no-recreate --scale app=2 app || return 1
    new="$($compose ps -q app | grep -vxF "$old" | head -n 1)"

    if [ -z "$new" ]; then
        echo "o container novo do app nao apareceu"
        return 1
    fi

    for _ in $(seq 1 120); do
        if [ "$(docker inspect -f '{{.State.Running}}' "$new" 2>/dev/null)" != "true" ]; then
            break
        fi

        if docker exec "$new" php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);' 2>/dev/null; then
            ready=1
            break
        fi

        sleep 1
    done

    if [ "$ready" -ne 1 ]; then
        echo "o app novo nao ficou pronto; o antigo continua atendendo"
        docker logs --tail 40 "$new" 2>&1 || true
        docker rm -f "$new" >/dev/null 2>&1 || true
        return 1
    fi

    docker stop -t 30 "$old" >/dev/null
    docker rm "$old" >/dev/null
    $compose up -d --no-deps --no-recreate --scale app=1 app
}

main() {
    local branch compose lock deployed_file failed_file
    ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
    local root="$ROOT"
    branch="${DEPLOY_BRANCH:-main}"
    compose="docker compose -f docker-compose.prod.yml"
    lock="/tmp/marcai-deploy.lock"
    deployed_file="$root/.git/marcai-deployed"
    failed_file="$root/.git/marcai-failed"

    cd "$root"

    exec 9>"$lock"
    if ! flock -n 9; then
        echo "[$(date -Is)] outro deploy em andamento, saindo"
        exit 0
    fi

    git fetch --quiet origin "$branch"

    local remote deployed failed
    remote="$(git rev-parse "origin/$branch")"
    deployed="$(cat "$deployed_file" 2>/dev/null || echo '')"
    failed="$(cat "$failed_file" 2>/dev/null || echo '')"

    if [ -z "$deployed" ]; then
        deployed="$(git rev-parse HEAD)"
        echo "$deployed" > "$deployed_file"
    fi

    local forced=0 now=0
    case "${1:-}" in
        --force) forced=1 ;;
        --now) now=1 ;;
    esac

    publish_status "$compose" "$deployed" "$remote"

    local request
    request="$(read_request "$compose")"

    if [ "$remote" = "$deployed" ] && [ "$forced" -eq 0 ]; then
        if [ -n "$request" ]; then
            clear_request "$compose"
            notify "ℹ️ Deploy pedido por ${request%%|*}: nada novo para publicar, o Marcaí já está na última versão."
        fi
        exit 0
    fi

    local attempts=0

    if [ "${failed%% *}" = "$remote" ]; then
        attempts="${failed##* }"

        if [ "$attempts" -ge "$MAX_ATTEMPTS" ] && [ "$forced" -eq 0 ]; then
            if [ -n "$request" ]; then
                clear_request "$compose"
                notify "⛔ Deploy pedido por ${request%%|*}, mas ${remote:0:7} já falhou $attempts vezes. Só tenta de novo com commit novo ou com deploy.sh --force no servidor."
            fi
            echo "[$(date -Is)] ${remote:0:7} falhou $attempts vezes, aguardando commit novo"
            exit 0
        fi
    fi

    local reason
    if [ "$forced" -eq 1 ]; then
        reason="forçado no servidor"
    elif [ "$now" -eq 1 ]; then
        reason="pedido no servidor"
    elif [ -n "$request" ]; then
        reason="pedido por ${request%%|*} no painel"
    elif [ "$attempts" -gt 0 ]; then
        reason="nova tentativa"
    elif in_window; then
        reason="janela da noite"
    else
        exit 0
    fi

    if [ -n "$request" ]; then
        clear_request "$compose"
    fi

    echo "[$(date -Is)] deploy ${deployed:0:7} -> ${remote:0:7} (tentativa $((attempts + 1)) de $MAX_ATTEMPTS)"

    if [ "$attempts" -eq 0 ]; then
        notify "🚀 Deploy iniciado ($reason) — $(count_pending "$deployed" "$remote")

$(list_pending "$deployed" "$remote")"
    fi

    local log="/tmp/marcai-deploy-last.log" started_at
    : > "$log"
    : > "$STEP_FILE"
    started_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

    if ! deploy "$branch" "$compose" 2>&1 | tee "$log"; then
        attempts=$((attempts + 1))
        echo "$remote $attempts" > "$failed_file"

        if [ "$attempts" -lt "$MAX_ATTEMPTS" ]; then
            echo "[$(date -Is)] FALHOU em ${remote:0:7} (tentativa $attempts) — tenta de novo no proximo ciclo"
            notify "⚠️ Deploy falhou na etapa: $(failed_step)

$(subject "$remote")

Tentativa $attempts de $MAX_ATTEMPTS. A versao anterior continua no ar, tenta de novo em 2 minutos.

$(log_tail "$log")"
        else
            echo "[$(date -Is)] FALHOU em ${remote:0:7} $attempts vezes — desistindo ate vir commit novo"
            notify "⛔ Deploy falhou $attempts vezes na etapa: $(failed_step) — desisti

$(subject "$remote")

A versao anterior continua no ar. So tenta de novo quando chegar commit novo.

$(log_tail "$log")

Log completo:
journalctl -u marcai-deploy.service -n 80"
        fi

        echo "[$(date -Is)] a versao anterior continua no ar"
        exit 1
    fi

    echo "$remote" > "$deployed_file"
    date -u +%Y-%m-%dT%H:%M:%SZ > "$root/.git/marcai-deployed-at"
    rm -f "$failed_file"
    publish_status "$compose" "$remote" "$remote" 1
    echo "[$(date -Is)] no ar: $(git log --oneline -1)"
    notify "✅ Marcai no ar — $(count_pending "$deployed" "$remote")

$(list_pending "$deployed" "$remote")$(deploy_report "$compose" "$started_at")"

    cleanup_docker
}

cleanup_docker() {
    local freed

    freed="$(docker image prune -f 2>/dev/null | tail -n 1)" || true
    docker builder prune -a -f --reserved-space "${DEPLOY_BUILD_CACHE:-4GB}" >/dev/null 2>&1 || true

    echo "[$(date -Is)] limpeza do docker: ${freed:-nada a apagar}; disco em $(df -h / | awk 'NR==2 {print $5}')"
}

count_pending() {
    local n
    n="$(git rev-list --count "$1..$2" 2>/dev/null || echo 0)"

    if [ "$n" -le 0 ]; then
        echo "1 commit"
    elif [ "$n" -eq 1 ]; then
        echo "1 commit"
    else
        echo "$n commits"
    fi
}

list_pending() {
    local list extra
    list="$(git log --format='• %s' "$1..$2" 2>/dev/null | head -10)"

    if [ -z "$list" ]; then
        echo "• $(subject "$2")"
        return 0
    fi

    extra="$(git rev-list --count "$1..$2" 2>/dev/null || echo 0)"

    echo "$list"

    if [ "$extra" -gt 10 ]; then
        echo "… e mais $((extra - 10))"
    fi
}

failed_step() {
    cat "$STEP_FILE" 2>/dev/null || echo "desconhecida"
}

step() {
    echo "$1" > "$STEP_FILE"
}

log_tail() {
    local body
    body="$(tail -n 12 "$1" 2>/dev/null | cut -c1-200)"

    if [ -z "$body" ]; then
        return 0
    fi

    printf 'Ultimas linhas:\n%s' "$body"
}

deploy_report() {
    local compose="$1" since="$2" migrations report

    migrations="$($compose logs --no-log-prefix --since "$since" app 2>/dev/null \
        | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+ .*DONE' \
        | sed -E 's/^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_([0-9]{6}_[a-z0-9_]+) .*/• \1/' || true)"

    report="$($compose exec -T app sh -c 'f=storage/logs/deploy-report.log; [ -s "$f" ] || exit 0; cat "$f"; : > "$f"' 2>/dev/null \
        | sed -E 's/[[:space:]]+$//' | head -c 1500 || true)"

    if [ -n "$migrations" ]; then
        printf '\n\nMigrations:\n%s' "$migrations"
    fi

    if [ -n "$report" ]; then
        printf '\n\n%s' "$report"
    fi
}

subject() {
    git log --format='%h %s' -1 "$1" 2>/dev/null || echo "${1:0:7}"
}

notify() {
    "$ROOT/scripts/notify.sh" "$1" || true
}

stash_local_changes() {
    if [ -z "$(git status --porcelain)" ]; then
        return 0
    fi

    local label
    label="deploy automatico $(date -Is)"

    echo "[$(date -Is)] ATENCAO: havia alteracao local no servidor. Guardando no stash."
    git --no-pager status --short
    git stash push --include-untracked --message "$label" || return 1
    echo "[$(date -Is)] recupere com: git stash list / git stash show -p stash@{0}"
}

assets_match() {
    local compose="$1" served built

    served="$($compose exec -T app sh -c 'cat public/build/manifest.json' 2>/dev/null | md5sum | cut -d' ' -f1)"
    built="$($compose exec -T app sh -c 'cat public-dist/build/manifest.json' 2>/dev/null | md5sum | cut -d' ' -f1)"

    if [ -z "$served" ] || [ "$served" != "$built" ]; then
        echo "os assets servidos nao batem com os da imagem (volume app_public desatualizado)"
        return 1
    fi
}

config_changed() {
    local compose="$1" service="$2" source="$3" target="$4"
    [ "$(md5sum < "$source" | cut -d' ' -f1)" != "$($compose exec -T "$service" cat "$target" 2>/dev/null | md5sum | cut -d' ' -f1)" ]
}

deploy() {
    local branch="$1" compose="$2"

    step "guardar alteracoes locais do servidor"
    stash_local_changes || return 1

    step "atualizar o codigo (git merge)"
    git merge --ff-only "origin/$branch" || return 1

    step "suite de testes"
    echo "[$(date -Is)] rodando a suite de testes"
    docker build --target test -f docker/php/Dockerfile.prod . || return 1

    step "build da imagem de producao"
    $compose build app || return 1

    step "subir o app novo ao lado do antigo"
    rollout_app "$compose" || return 1

    step "trocar o reverb com a fila parada"
    $compose stop queue || return 1
    $compose up -d --no-deps --force-recreate reverb || return 1
    wait_reverb "$compose" || return 1

    step "subir os demais containers"
    $compose up -d || return 1

    step "recarregar nginx e caddy"
    if config_changed "$compose" nginx docker/nginx/prod.conf /etc/nginx/conf.d/default.conf; then
        $compose up -d --no-deps --force-recreate nginx || return 1
    else
        $compose exec -T nginx nginx -s reload || return 1
    fi
    if config_changed "$compose" caddy docker/caddy/Caddyfile /etc/caddy/Caddyfile; then
        $compose up -d --no-deps --force-recreate caddy || return 1
    else
        $compose exec -T caddy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile || return 1
    fi

    step "reiniciar queue e scheduler"
    $compose restart queue scheduler || return 1

    step "sincronizar os assets (volume app_public)"
    assets_match "$compose" || return 1

    step "health check do /login"

    local code
    for _ in $(seq 1 12); do
        sleep 5
        code="$($compose exec -T nginx curl -s -o /dev/null -w '%{http_code}' \
            -H 'Host: marcaionline.com.br' http://localhost/login 2>/dev/null || echo 000)"
        if [ "$code" = "200" ]; then
            return 0
        fi
    done

    echo "sem resposta 200 do /login depois de 60s (último: ${code:-000})"
    return 1
}

main "$@"
