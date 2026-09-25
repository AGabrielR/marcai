#!/usr/bin/env bash
set -euo pipefail

MAX_ATTEMPTS=3

main() {
    local root branch compose lock deployed_file failed_file
    root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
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

    local forced=0
    if [ "${1:-}" = "--force" ]; then
        forced=1
    fi

    if [ "$remote" = "$deployed" ] && [ "$forced" -eq 0 ]; then
        exit 0
    fi

    local attempts=0

    if [ "${failed%% *}" = "$remote" ]; then
        attempts="${failed##* }"

        if [ "$attempts" -ge "$MAX_ATTEMPTS" ] && [ "$forced" -eq 0 ]; then
            echo "[$(date -Is)] ${remote:0:7} falhou $attempts vezes, aguardando commit novo"
            exit 0
        fi
    fi

    echo "[$(date -Is)] deploy ${deployed:0:7} -> ${remote:0:7} (tentativa $((attempts + 1)) de $MAX_ATTEMPTS)"

    if ! deploy "$branch" "$compose"; then
        attempts=$((attempts + 1))
        echo "$remote $attempts" > "$failed_file"

        if [ "$attempts" -lt "$MAX_ATTEMPTS" ]; then
            echo "[$(date -Is)] FALHOU em ${remote:0:7} (tentativa $attempts) — tenta de novo no proximo ciclo"
        else
            echo "[$(date -Is)] FALHOU em ${remote:0:7} $attempts vezes — desistindo ate vir commit novo"
        fi

        echo "[$(date -Is)] a versao anterior continua no ar"
        exit 1
    fi

    echo "$remote" > "$deployed_file"
    rm -f "$failed_file"
    echo "[$(date -Is)] no ar: $(git log --oneline -1)"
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

deploy() {
    local branch="$1" compose="$2"

    stash_local_changes || return 1
    git merge --ff-only "origin/$branch" || return 1

    echo "[$(date -Is)] rodando a suite de testes"
    docker build --target test -f docker/php/Dockerfile.prod . || return 1

    $compose build app || return 1
    $compose up -d || return 1
    $compose restart queue scheduler reverb || return 1

    assets_match "$compose" || return 1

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
