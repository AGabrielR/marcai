---
paths:
  - "docker/**"
  - "Dockerfile*"
  - "docker-compose*.yml"
  - "scripts/*.sh"
  - "docs/DEPLOY.md"
  - "**/DeployStatus.php"
  - "**/TelegramDigest.php"
  - "**/*Deploy*"
  - "**/*Telegram*"
  - "**/PlatformDigest*"
  - "config/**"
---

## Produção

`docker-compose.prod.yml` sobe a mesma aplicação com Caddy na frente. O guia completo está em
[docs/DEPLOY.md](docs/DEPLOY.md); o que precisa estar na cabeça de quem mexe no código:

- **O certificado de cada subdomínio é emitido sob demanda.** O Caddy consulta `GET /tls-check?domain=`
  antes de pedir o certificado ao Let's Encrypt, e a rota só responde 200 para o domínio central e
  para cliente **cadastrado e ativo**. Sem esse freio, qualquer um apontando um domínio para o IP
  queimaria a cota de emissão. Mexeu em ativação de cliente? Lembre que isso também mexe no HTTPS.
- **A imagem de produção não monta o código por volume.** Assets e `vendor` entram no build, e
  `opcache.validate_timestamps=0` faz o PHP nunca reler o disco — por isso todo deploy é
  `build` + `up -d`, nunca só um `git pull`.
- **Arquivo do build tem cache de um ano** (`/build/assets/`, nome com hash, `immutable` no `prod.conf`) e `/brand/` de 7 dias.
  O `app.js` carrega cada tela sob demanda (`import.meta.glob` sem `eager`): antes a página pública baixava o sistema inteiro,
  1,2 MB de JavaScript (352 KB comprimidos); hoje fica em torno de 350 KB (120 KB). Não volte o `eager: true`.
- **`prod.conf` e `Caddyfile` são montados como arquivo único**, e montagem de arquivo único fica presa ao arquivo antigo quando o
  `git` troca o arquivo: o `reload` relia a versão velha. Assim o `robots.txt` novo e o cache dos assets (19/10) não entraram no
  ar. O deploy compara o arquivo do disco com o de dentro do container (`config_changed()`) e, se mudou, recria o container
  em vez de só recarregar. O próprio `deploy.sh` só vale a partir do deploy seguinte: o bash já leu o script antes do `git merge`.
- **A versão do PHP é fixa no `FROM` dos dois Dockerfiles** (`php:8.4.27-fpm-alpine`). O deploy não faz `--pull`, então com a
  tag solta (`8.4-fpm-alpine`) o servidor seguia com a imagem que já tinha em cache: em 21/10/2026 estava em 8.4.26, vulnerável
  a CVE-2026-109618 e CVE-2026-109619 (RCE, corrigidas na 8.4.27). Correção de segurança do PHP = trocar o número nos dois e publicar.
- **`APP_TENANT_SCHEME=https` em produção.** `Tenant::getUrlAttribute()` monta os links do painel do
  administrador a partir dele; sem isso o admin abre os clientes em `http://` e toma redirect.
- **`public/` é volume nomeado, e volume nomeado não se atualiza sozinho.** O Docker só copia da
  imagem quando o volume está vazio; depois disso, assets novos na imagem nunca chegam ao nginx. O
  backend sobe novo e o frontend fica congelado no primeiro deploy, **sem erro nenhum**. A imagem
  guarda `public-dist`, o entrypoint sincroniza a cada subida, e o deploy compara o `manifest.json`
  servido com o da imagem antes de dar o deploy por bom.
- **`SESSION_DOMAIN` fica vazio.** Cookie por host: o painel de cada cliente tem a própria sessão.
  Com `.marcaionline.com.br` o cookie do administrador era enviado em toda requisição de **todo**
  subdomínio de cliente — e não habilitava nada, porque o `LoginController` já recusa as duas
  combinações cruzadas (usuário de cliente no domínio central, e administrador no subdomínio).
  O efeito visível era o administrador ver "Meu painel" na página de um cliente e cair num 403.
  Mudar isso **desconecta todo mundo uma vez**, porque o cookie antigo não casa com o novo escopo.
- **O deploy é automático, à noite.** Um timer do systemd roda `scripts/deploy.sh` a cada 2 minutos, mas commit novo no `main`
  só entra no ar **entre 23:00 e 23:59 do horário do Amazonas** (`DEPLOY_WINDOW_TZ`/`DEPLOY_WINDOW_HOUR`), para a troca de
  containers não oscilar o sistema durante o dia. Fora da janela publica só: com o botão **Publicar agora** em `/admin/saude`
  (o app grava `storage/app/private/deploy/request`, o script lê e apaga com `docker compose exec`, e o Telegram diz quem pediu),
  com `scripts/deploy.sh --now` no servidor, ou numa nova tentativa de um deploy que falhou. `--force` refaz mesmo sem commit novo.
  A cada ciclo em que algo mudou o script manda o que está no ar e o que espera a janela para `marcai:deploy-status` (pela entrada
  padrão), e a tela de Saúde mostra isso (`DeployService`). Build quebrado **não** sobe — o `up -d` só roda depois do
  `build`, e o health check bate no nginx (`/login` = 200), nunca no Caddy, que travaria no
  on-demand TLS enquanto o certificado não existisse. Commit que falhou fica em `.git/marcai-failed`
  e não é retentado até vir commit novo, senão o servidor rebuildaria em laço. Antes de mexer na mão
  no servidor, `sudo systemctl stop marcai-deploy.timer`.
- **O deploy avisa no Telegram**, em sucesso e em falha. `scripts/notify.sh` lê
  `TELEGRAM_BOT_TOKEN` e `TELEGRAM_CHAT_ID` de `.env.deploy` — arquivo que existe **só no
  servidor**, não é versionado e **não entra em container nenhum**: quem lê é o script no host.
  Sem o arquivo o deploy roda igual e não avisa ninguém, então nada quebra em clone novo nem
  no build. O aviso é de propósito **fora da aplicação**: reaproveitar o Web Push faria o aviso
  de falha depender do container que acabou de falhar ao subir. Passo a passo de configuração
  em [docs/DEPLOY.md](docs/DEPLOY.md).
- **O aviso de sucesso traz o relatório do deploy.** `deploy_report()` junta duas coisas depois do
  health check: as migrations que rodaram (da saída do `migrate --force` no log do container, desde
  o início daquele deploy) e o conteúdo de `storage/logs/deploy-report.log`, que ele esvazia depois
  de ler. **Migration que mexe em dado existente escreve o resumo no canal `deploy`**:

  ```php
  Log::channel('deploy')->info('Clientes ligados aos agendamentos existentes.', $result);
  ```

  É assim que o resultado de um backfill em produção chega ao Telegram sem ninguém precisar ler o
  banco de produção. O canal grava uma linha por registro (`mensagem {contexto}`), e o formato tem
  teste (`DeployReportLogTest`) porque o `deploy.sh` depende dele. O token continua só no host: a
  aplicação escreve num arquivo, quem envia é o script.
- **O bot também manda o resumo do dia e alertas de negócio.** `marcai:telegram --resumo` imprime o resumo de
  ontem (negócios no ar e pagando, agendamentos e pedidos, receita mensal e comissões, clubes, aprovações
  pendentes, erros abertos — sem negócio de demonstração e sem dado de cliente final), e o
  `scripts/daily-summary.sh` (timer `marcai-daily.timer`, 08:00 de Brasília) acrescenta a situação do backup e
  envia. `marcai:telegram --alertas` imprime o que é novo — cliente cadastrado, pedido de aprovação de
  vendedor, negócio ativo há 7 dias sem agendamento ou pedido (`PlatformDigestService::IDLE_DAYS`) — e grava a
  chave em `telegram_notices` para não repetir; roda no mesmo `health-alert.sh` dos erros, a cada 15 minutos.
  **A primeira execução só registra o que já existe** e manda uma linha dizendo que os alertas foram ligados:
  sem isso, o primeiro ciclo anunciaria todo cliente dos últimos 30 dias como novo.
- **Deploy sem queda: o app novo sobe ao lado do antigo.** `rollout_app()` no `deploy.sh` faz
  `up -d --no-deps --no-recreate --scale app=2 app`, espera o container novo aceitar conexão na 9000 (o entrypoint
  já rodou migrations e caches), e só então para o antigo (`stop_signal: SIGQUIT`, encerramento gracioso de
  até 30 s) e volta para `--scale app=1`. Se o novo não fica pronto em 2 minutos, ele é removido e o antigo
  continua atendendo. Três peças sustentam isso:
  - o serviço `app` **não tem `container_name`** (escala exige). Script que precisa do container usa
    `docker compose ps -q app | head -n 1` (o backup faz assim), nunca `marcai_app`;
  - o nginx resolve `app` de novo a cada segundo (`resolver 127.0.0.11`, `upstream php` com `resolve` — exige
    nginx ≥ 1.27.3, por isso a imagem é fixa em `1.27.5-alpine`) e tenta o outro container em erro de conexão
    (`fastcgi_next_upstream`). O `fastcgi_connect_timeout 2s` é o que faz isso funcionar: o IP de um container
    removido não recusa a conexão, só não responde, e o padrão de 60 s deixava a requisição pendurada;
  - o deploy recarrega nginx e caddy no fim (`nginx -s reload`, `caddy reload`): arquivo de configuração montado
    por volume não recria container quando muda.
  O **reverb** é trocado com a fila parada (`stop queue`, `up --force-recreate reverb`, `wait_reverb` até a 8080 aceitar
  conexão) e só depois a fila volta: antes, a fila subia com o reverb ainda reiniciando e cada `PresenceChanged` do minuto
  virava job falho. Todo evento de tempo real usa `RetriesBroadcast` (4 tentativas, espera de 5, 15 e 30 s), que o
  `BroadcastEvent` copia do evento. Como os eventos definem `broadcastWith()`, essas propriedades não vão no payload; evento
  novo sem `broadcastWith()` mandaria `tries` e `backoff` para o navegador.
  Durante os poucos segundos com os dois no ar, as requisições se dividem entre o código velho e o novo — migration
  precisa ser compatível com o código anterior (acrescentar coluna, nunca renomear ou apagar no mesmo deploy).
- **Página de "atualizando" no lugar do 502.** Se mesmo assim o nginx responder 502/504 (ou estiver fora), o Caddy
  serve `docker/caddy/atualizando/index.html` com status 503: a página tenta de novo a cada 3 s e volta sozinha.
- **O servidor tem 2 GB de RAM, e o build do deploy disputa memória com o stack.** Em 24/10 e 29/10/2026 o
  `docker buildx` esgotou a memória e o kernel matou o `mysqld`: alguns segundos de "Connection refused", e os comandos agendados
  daquele minuto falharam (`marcai:pagamentos-online` foi para `/admin/saude`). Desde 30/10 o MySQL tem `oom_score_adj: -500` no
  compose: se faltar memória, o kernel mata outra coisa antes do banco. E o host tem **swap de 2 GB** desde 30/10 (`/swapfile`, no
  `/etc/fstab`, `vm.swappiness=10` em `/etc/sysctl.d/99-marcai.conf`). Não tire nenhum dos dois sem trocar de máquina.
- **O deploy limpa o Docker depois de dar certo.** `cleanup_docker()` apaga as imagens sem nome (cada
  build deixa a anterior órfã) e deixa o cache de build em até 4 GB (`DEPLOY_BUILD_CACHE`). Sem isso,
  66 imagens velhas e 16 GB de cache levaram o disco a 80% em uma semana. O resumo diário do Telegram
  mostra o uso do disco e avisa acima de 85%.
- **O backup também roda no host.** `marcai-backup.timer` chama `scripts/backup.sh` às 03:10 (Brasília):
  dump conferido, cópia de `storage/app` e **restauração de teste** num banco temporário, comparada com o
  banco em uso. Falha avisa no Telegram na hora; sucesso, só um resumo às segundas. Já foi um loop dentro de
  um container `backup` no compose, que gravava o dump mesmo quando o `mysqldump` falhava no meio, não
  copiava as fotos e nunca tinha sido restaurado. Detalhes em [docs/DEPLOY.md](docs/DEPLOY.md).
- **Erro novo também avisa no Telegram, pelo mesmo caminho.** O `marcai-health.timer` roda
  `scripts/health-alert.sh` a cada 15 minutos; o script chama `marcai:saude --novos` com
  `docker compose exec` e manda o que ele imprimir pelo `notify.sh`. Ver *Monitoramento de erros*.
