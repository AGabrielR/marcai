---
paths:
  - "**/*Audit*"
  - "**/*ErrorReport*"
  - "**/*ErrorMonitoring*"
  - "**/*BrowserError*"
  - "**/ErrorScrubber*"
  - "resources/js/error-*.js"
  - "**/*SystemHealth*"
  - "bootstrap/app.php"
  - "scripts/health-alert.sh"
---

## Auditoria (histórico de alterações)

Todo `created`, `updated`, `deleted` e `restored` de model é gravado em `audit_logs` por um listener curinga
(`eloquent.*: *`, no `AppServiceProvider`) que chama `AuditService::handle()`. Não há trait nem observer por model: model
novo já entra sozinho. Fora da auditoria só o que é dado operacional (`AuditRules::EXCLUDED`: registro de acesso, erros,
avisos do Telegram, funil, aberturas da demonstração, push, aparelho lembrado, leitura de comunicado).

| Quem fez (`AuditActor`) | Como é reconhecido |
|---|---|
| Pessoa | usuário logado (`actor_id` e o nome no momento) |
| Suporte | usuário logado com `impersonator` na sessão: grava o **administrador**, não o dono |
| Site | requisição sem login (quem agenda, pede ou monta a página grátis) |
| Automático | job da fila (`Queue::before`) ou comando (`CommandStarting`, com rótulo em `AuditService::COMMANDS`) |

Regras:

- **Gravar nunca derruba a ação**: `try/catch`, guarda contra recursão e insert com `DB::table`.
- **Alteração** guarda só os campos que mudaram, com antes e depois já legíveis (enum pelo `label()`, data em `d/m/Y`, id de
  `BelongsTo` pelo nome do registro). Campos de ruído (`AuditRules::IGNORED`: `last_seen_at`, aberturas da demonstração,
  `reminded_at`…) não geram linha. Remover (soft) é `Removeu`; `forceDelete` é `ApagouDeVez`.
- **Senha e segredos** viram "(oculto)"; **dado pessoal** (`AuditRules::PERSONAL`, e o `Customer` inteiro) vira "(dado
  pessoal)", só marcando que mudou. Assim o histórico não guarda o nome nem o telefone de quem agenda e não fura a
  exclusão de 90 dias. O rótulo do cliente é "#id", e o do agendamento é a data e a hora.
- **O dono vê** `/painel/historico` (grupo `tenant.owner`, item "Histórico" do menu): só o próprio `tenant_id`, só os tipos de
  `AuditRules::OWNER_TYPES` (nada de assinatura, mensalidade, repasse ou prospecção), sem IP, e quem é da equipe do
  Marcaí aparece como "Equipe do Marcaí" ou "Suporte do Marcaí". **O administrador vê** tudo em Acessos → Alterações, com
  negócio, IP e o nome de quem do suporte entrou.
- **Acessos → Alterações esconde as páginas de demonstração da prospecção por padrão** (filtro `escopo`: Clientes e administração,
  Páginas de demonstração, Tudo). Em 24/10/2026, 58 dos 63 negócios eram páginas de prospecção e cada uma grava cerca de 25 linhas
  ao nascer (horários e serviços de exemplo): 80% da lista. É página de prospecção o tenant com `demo_expires_on` (some ao virar
  cliente). O filtro `situacao` (Ativos e inativos, só ativos, só inativos; negócio apagado conta como inativo) entra junto. Escolher um negócio específico ignora os dois. A gravação continua; só a lista filtra.
- **Retenção de 12 meses** (`RETENTION_MONTHS`), apagada pelo `marcai:saude --limpar`. A política de privacidade (seções 2 e 5)
  diz isso.
- Mudança feita com `->update()` em query (sem model) **não** passa por evento e não aparece. Para algo que precisa de
  histórico, altere pelo model. O `DatabaseSeeder` desliga a auditoria (`AuditService::disable()`).
- Teste que precisa do nome do comando usa o trait `WithConsoleEvents`: sem ele o Laravel não dispara `CommandStarting` em teste.

## Monitoramento de erros (interno)

O Marcaí registra os próprios erros **no MySQL que já existe**, sem serviço de fora. O Sentry
chegou a ser integrado e foi removido por ser externo; não proponha outro SaaS, conta ou container.

| Peça | Papel |
|---|---|
| `bootstrap/app.php` → `withExceptions()` | todo erro **reportado** vai para `ErrorReportService::recordException()` |
| `resources/js/error-reporter.js` | `window` `error`/`unhandledrejection` e `app.config.errorHandler`, **antes** do `mount` |
| `POST /erros-do-navegador` | `BrowserErrorController`, nos dois domínios, sem login, `throttle:browser-errors` (10/min por IP) |
| `error_reports` | um registro **por grupo**, com contagem, primeira e última ocorrência |
| `/admin/saude` | `Admin\SystemHealthController`: grupos de 24h e 7 dias, detalhe com stack, resolver, jobs que falharam |
| `marcai:saude` | `--novos` para o Telegram (host), `--limpar` para a retenção (scheduler, 03:45) |

### Agrupamento

A impressão digital é `sha1(origem + classe + arquivo + linha)`. O arquivo e a linha são os do
**primeiro frame fora de `vendor/`** (e fora de `artisan` e `public/index.php`): toda
`QueryException` nasce na mesma linha do `Connection.php`, e agrupar por ela juntaria erros que não
têm nada a ver. Só quando o stack inteiro é do framework o local fica o do framework. No navegador,
sem arquivo no stack, a mensagem entra na impressão digital.

O grupo guarda a **última** mensagem, URL, cliente (slug), id e papel do usuário, e também o aparelho (`device`, de
`UserAgent::describe()`, mais o `user_agent` cru), o tamanho da tela (`viewport`) e se a página estava traduzida (`translated`, do
navegador: classe `translated-ltr` do Google Tradutor ou `lang` que não é português). Erro do Vue como `Symbol(_vei)` ou `insertBefore`
de null costuma ser tradução ou extensão mexendo no DOM; olhe esses campos antes de caçar no código. **Resolvido que volta
a acontecer reabre**: `resolved_at` vai para nulo, `reopened_at` é preenchido e `notified_at` zera,
para o Telegram avisar de novo.

### Gravar erro nunca pode gerar outro erro

- `recordException()` e `recordBrowser()` têm `try/catch` em volta de tudo e devolvem `null`.
- Um guarda estático (`$recording`) impede que um erro dentro da gravação seja gravado de novo.
- Se a exceção é de **conexão perdida** com o banco (`DetectsLostConnections`), nem tenta: o banco
  está fora e a tentativa só somaria outro timeout. O log em arquivo do Laravel continua valendo,
  porque o `report()` do `withExceptions` não chama `stop()`.
- `ErrorMonitoringTest::test_a_failing_write_never_breaks_the_request_or_the_report` apaga a
  tabela e confere que a requisição continua respondendo o 500 normal.

### Dado pessoal não entra

O dado de quem agenda é do negócio (ver *Paginas legais e LGPD*), e erro não é lugar para ele. A
limpeza existe **nos dois lados**, com a mesma regra, e tem teste nos dois:

| Onde | Arquivo | Teste |
|---|---|---|
| PHP | `App\Support\ErrorScrubber` | `ErrorMonitoringTest` |
| navegador | `resources/js/error-scrub.js` | `npm run test:scrub`, **no build de produção** ao lado do `test:contrast` |

- **Nunca** grava corpo da requisição nem query string: não existe coluna para corpo, e a URL passa
  por `withoutQuery()`.
- `QueryException` traz o SQL com os valores: o trecho `, SQL: ...)` vira `, SQL: [removido])`, e
  `Duplicate entry '...'` perde o valor. **A regex é `, SQL: .*\)$`, não `Connection: x, SQL:`** — o
  Laravel 12 põe `Host`, `Port` e `Database` entre os dois, e a versão antiga (do Sentry) não casava
  com o MySQL real.
- E-mail, telefone e número de 8+ dígitos viram `[e-mail]`, `[telefone]` e `[número]` na mensagem e
  no stack.
- O stack do PHP é montado frame a frame, **sem argumentos**, com caminho relativo.
- No navegador, rejeição com objeto vira `[object Object]`: nunca serializa o objeto.

Nome digitado **não** é pego pela máscara — não há regex para nome. Por isso a mensagem **não vai
para o Telegram**: o resumo leva origem, classe, contagem, slug do cliente e arquivo:linha. A
mensagem fica só no banco, na tela do administrador. A política de privacidade não mudou: tudo fica
no servidor no Brasil, e para o Telegram não sai dado pessoal.

### Navegador

- `installErrorReporter()` roda **antes** do `createInertiaApp`, e `attachErrorReporter(app)` antes do
  `mount`. O erro da primeira renderização é o que mais importa: foi o caso da tela preta do vendedor.
- O `errorHandler` do Vue **continua chamando `console.error`**. Sem isso o Vue deixaria de
  imprimir o erro, e o `watchForErrors()` do teste de fumaça ficaria cego para quebra de render.
- Não repete em laço: o mesmo erro (nome + mensagem + arquivo + linha) sai uma vez por carga de página,
  e no máximo 10 por carga. Falha no envio é engolida e nunca vira outro relatório.
- O endpoint fica fora do CSRF (`validateCsrfTokens(except:)`): erro costuma vir junto de sessão
  vencida, e um 419 ali esconderia exatamente o erro que interessa. O tenant vem do host
  (`TenantContext`), nunca do payload — `tenant_slug` enviado é ignorado.
- "Script error." (script de outra origem, sem detalhe nenhum) é descartado.
- Falha de rede (`AxiosError`, sem resposta) de **recarga parcial** do Inertia (`only`, cabeçalho
  `X-Inertia-Partial-Data`) é descartada em `ignoreBackgroundNetworkFailures()`: é a lista de online ou a
  agenda se atualizando sozinha quando o Mac dorme ou o Wi-Fi cai, e o próximo aviso recarrega de novo.
  Navegação normal com falha de rede **continua** sendo reportada — é assim que um CORS quebrado aparece.

### Telegram: o aviso sai do host

O token mora só no `.env.deploy`, que nenhum container vê. Então a aplicação só **imprime**:
`marcai:saude --novos` lista os grupos abertos com `notified_at` nulo e os marca como avisados, e o
`scripts/health-alert.sh` (timer `marcai-health.timer`, 15 min) manda pelo `notify.sh`. Sem nada
novo, o comando não imprime nada e o script não manda nada. Instalação em
[docs/DEPLOY.md](docs/DEPLOY.md).

### Retenção

`marcai:saude --limpar` roda às 03:45 no `scheduler` e apaga grupos **resolvidos há mais de 30 dias
ou sem ocorrência há mais de 30 dias** (`ErrorReportService::RETENTION_DAYS`). É apagamento de
verdade, por isso o model não tem `SoftDeletes`.
