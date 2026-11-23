# Agenda Multi — Guia de Desenvolvimento

Plataforma de agendamentos multi-cliente. Cada cliente (barbearia, manicure, personal trainer, etc)
tem seu próprio subdomínio, sua identidade visual, seus serviços e sua agenda. O visitante agenda
sem criar conta.

## Como este guia está dividido

Este arquivo tem só o que vale para qualquer mudança. O detalhe de cada assunto mora em `.claude/rules/`, e cada
arquivo de lá declara em `paths:` os arquivos do código a que se refere: ele entra no contexto sozinho quando um desses
arquivos é aberto ou editado. Antes de mexer num assunto pelo terminal (`grep`, `sed`), leia a regra dele com o Read.

| Regra | Assunto |
|---|---|
| [`backend.md`](.claude/rules/backend.md) | Padrões de backend e mapa dos módulos |
| [`frontend.md`](.claude/rules/frontend.md) | Padrões de frontend: superfícies, tema, cores da marca, contraste, telas públicas, celular, formulários |
| [`agenda.md`](.claude/rules/agenda.md) | Motor de disponibilidade, unidades, profissionais, turmas, recorrência, bloqueios e domicílio |
| [`tempo-real.md`](.claude/rules/tempo-real.md) | Reverb, lembretes, notificações e Web Push |
| [`whatsapp.md`](.claude/rules/whatsapp.md) | Mensagem pronta do WhatsApp (wa.me) |
| [`modo-produtos.md`](.claude/rules/modo-produtos.md) | Modo serviços × produtos, pedidos e foto de produto |
| [`relatorios.md`](.claude/rules/relatorios.md) | Relatórios, avaliações, primeiros passos, sua semana e Divulgar |
| [`financeiro.md`](.claude/rules/financeiro.md) | Financeiro do administrador, vendedores, planos, limites e A receber do negócio |
| [`pix-online.md`](.claude/rules/pix-online.md) | Pix pelo site (Mercado Pago, API de Orders) |
| [`equipe.md`](.claude/rules/equipe.md) | Acesso do dono, equipe, login de funcionário e foto de perfil |
| [`clientes.md`](.claude/rules/clientes.md) | Clientes de cada negócio, família no mesmo telefone e o de sempre |
| [`clube.md`](.claude/rules/clube.md) | Clube, pedido fixo, promoções e módulos do negócio |
| [`orcamentos.md`](.claude/rules/orcamentos.md) | Orçamentos, sinal e rascunho (tatuagem) |
| [`comunicados.md`](.claude/rules/comunicados.md) | Comunicados, avisos e materiais do vendedor |
| [`prospeccao.md`](.claude/rules/prospeccao.md) | Prospecção, páginas de demonstração e página grátis |
| [`limites-acessos.md`](.claude/rules/limites-acessos.md) | Limites contra abuso, acessos, online e funil da landing |
| [`erros-auditoria.md`](.claude/rules/erros-auditoria.md) | Monitoramento de erros interno e histórico de alterações |
| [`landing.md`](.claude/rules/landing.md) | Landing comercial e agenda de apresentação |
| [`lgpd.md`](.claude/rules/lgpd.md) | Páginas legais, LGPD e exclusão definitiva |
| [`material-comercial.md`](.claude/rules/material-comercial.md) | Prints, apresentações e vitrine local |
| [`guias.md`](.claude/rules/guias.md) | Guias na web (Guia do Marcaí e do vendedor), Ajuda do painel |
| [`testes.md`](.claude/rules/testes.md) | Suíte PHP e teste de fumaça no navegador |
| [`producao.md`](.claude/rules/producao.md) | Produção, deploy, Telegram, backup e Docker |
| [`pwa.md`](.claude/rules/pwa.md) | Aplicativo instalável, manifest e ícones |
| [`telefone.md`](.claude/rules/telefone.md) | PhoneInput, BrazilianPhone e Phone::normalize (nono dígito) |
| [`ia.md`](.claude/rules/ia.md) | Marcaí IA (Claude): módulo de chat que monta a configuração e importa a agenda, sempre com confirmação |

**Regra nova ou mudança de regra vai para o arquivo do assunto**, com o `paths:` cobrindo os arquivos que ela governa.
Só entra aqui o que vale para o projeto inteiro. Assunto novo ganha arquivo novo em `.claude/rules/` e uma linha na tabela.

## O essencial de cada camada

- **Arquitetura:** Route → Controller fino → Service (toda a regra) → Model. Resposta sempre `Inertia::render()`, nunca
  `view()`. Validação em Form Request (`Store` e `Update` separados). Rotas em português, *names* em inglês. Ver `backend.md`.
- **Agenda:** mudou horário, serviço ou configuração de um negócio → `AvailabilityService::bumpVersion($tenant)`; mudou um
  agendamento → `forgetDate()`. Agendamento só nasce por `AppointmentService::book()`, `OrderService::place()` ou
  `RecurrenceService::create()`, que travam o dia e reconferem a vaga. Ver `agenda.md`.
- **Dado de quem agenda é do negócio:** a página pública nunca busca cliente pelo telefone, e dado pessoal nunca vai para
  log, registro de erro, auditoria ou Telegram. Ver `clientes.md` e `erros-auditoria.md`.
- **Frontend:** nunca `<table>` (listagem é `surface-row`); nunca `type="number"` (`MoneyInput`/`NumberInput`); superfície
  sem borda; no painel e na página pública a cor é `brand-*` (o admin usa teal fixo) e `brand-solid` nunca leva `text-white`;
  telefone é `PhoneInput`, senha é `PasswordInput`, foto exibida em quadrado passa pelo `ImageCropper`; botão tem fundo ou
  borda; dado principal quebra linha em vez de `truncate`; tudo tem que caber em 320px sem rolar para o lado. Ver `frontend.md`.
- **Testes:** `docker compose exec app php artisan test`; no navegador, `npm run test:smoke` com o stack de pé. Senha local
  de todo usuário é `password` (não redefina). Ver `testes.md`.
- **Produção:** o `main` só entra no ar às 23h do Amazonas; de dia, só com "Publicar agora" ou `scripts/deploy.sh --now`.
  Migration precisa ser compatível com o código anterior (acrescentar, nunca renomear ou apagar no mesmo deploy). Ver
  `producao.md`.
- **Material comercial** (`docs/`, prints, apresentações) não é versionado: o git guarda os geradores em `scripts/`. Ver
  `material-comercial.md`. Os **guias** (Guia do Marcaí e do vendedor) são páginas do sistema, versionadas: ver `guias.md`.

> **Nunca edite um `.vue` substituindo um intervalo entre dois trechos de texto.** Uma troca
> "de `function x(` até `watch(`" apagou `navigation`, `brandStyle`, `isActive` e `logout` do
> `PanelLayout` de uma vez: o painel de **todos** os clientes ficou sem menu e sem a cor da marca,
> e a suíte inteira continuou verde, porque nada disso é testado no backend. Substitua trechos
> exatos e confira a contagem de linhas do arquivo depois.

---

## Stack

- **Backend:** Laravel 12, PHP 8.4
- **Frontend:** Vue 3 (Composition API, `<script setup>`), Inertia.js, Tailwind CSS 4, Vite 7
- **Banco:** MySQL 8
- **Cache / sessão / fila:** Valkey 8 (fork BSD do Redis; o `phpredis` fala com ele sem mudança)
- **Ambiente:** Docker Compose (`app`, `nginx`, `mysql`, `redis`, `queue`, `node`)

Tudo roda em container. Nunca rode `php`/`composer`/`npm` direto no host:

```bash
docker compose exec app php artisan test
```

---

## Multi-tenancy — as regras que não podem ser quebradas

### 1. `ResolveTenant` é o PRIMEIRO middleware do grupo `web`

Em `bootstrap/app.php` ele é registrado com `prepend:`, nunca com `append:`.

```php
$middleware->web(
    prepend: [ResolveTenant::class],
    append: [HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class],
);
```

O motivo é concreto: `SubstituteBindings` faz parte do grupo `web`. Se o tenant for resolvido depois
dele, o *route model binding* acontece **sem** o global scope e um cliente consegue abrir o registro
de outro pela URL. Já aconteceu; o teste `PanelTest::test_owner_cannot_edit_service_from_another_tenant`
existe exatamente para travar isso.

### 2. Todo model com `tenant_id` usa o trait `BelongsToTenant`

`App\Models\Concerns\BelongsToTenant` aplica um global scope chamado `tenant` e preenche o `tenant_id`
na criação. Hoje usam o trait: `Service`, `BusinessHour`, `Appointment`.

Consequência prática: dentro do contexto de um cliente, `Service::all()` já vem filtrado. **Nunca**
adicione `where('tenant_id', ...)` manualmente em código de painel — é redundante e esconde bugs de escopo.

Para consultas administrativas que precisam cruzar clientes, use explicitamente:

```php
Appointment::withoutGlobalScope('tenant')->where(...)
```

### 3. O tenant vem do `TenantContext`, nunca do request

```php
$tenant = app(TenantContext::class)->currentOrFail();
```

`currentOrFail()` aborta com 404 se não houver cliente no contexto. Nunca aceite `tenant_id` vindo
do formulário.

### 4. Separação de contexto nas rotas

| Middleware | Efeito |
|---|---|
| `central` | 404 se houver tenant no contexto (área do administrador) |
| `tenant` | 404 se NÃO houver tenant (página pública e painel) |
| `admin` | exige usuário autenticado com `UserRole::Admin` e ativo |
| `tenant.user` | exige usuário autenticado, ativo e pertencente ao tenant atual |
| `tenant.owner` | exige que o usuário do tenant seja o **dono** (`UserRole::Cliente`); funcionário toma 403 |

`GET /` é a única rota compartilhada: `HomeController` decide entre a landing central e a página
pública de agendamento.

---

## Fuso horário: guardar num só, mostrar no da máquina

O negócio tem `tenants.timezone` (vários em produção estão em `America/Manaus`). Três regras:

1. **O PHP nunca troca de fuso por negócio.** O `ResolveTenant` fazia `date_default_timezone_set($tenant->timezone)`
   e cada tela de negócio gravava `created_at`, `paid_at` e afins no fuso dele, enquanto o domínio central gravava
   em Brasília — o registro de acessos ficava fora de ordem. Hoje tudo é gravado em `config('app.timezone')`.
2. **"Hoje" do negócio é sempre explícito:** `now($tenant->timezone)` / `CarbonImmutable::now($tenant->timezone)`,
   nunca `now()` nem `'after_or_equal:today'` (os Form Requests de agendamento e pedido montam a data do negócio).
   `Appointment::scopeUpcoming()` usa o fuso do `TenantContext`.
3. **Data e hora mostradas vão para o fuso de quem está vendo.** O `app.blade.php` grava o fuso do navegador no
   cookie `marcai_tz` (fora da criptografia de cookies), e `BrazilianDate::dateTime()` converte com
   `DisplayTimezone::current()`: cookie válido, senão o fuso do negócio, senão o do app. `BrazilianDate::date()`
   não converte — é usada em coluna `date`, que não tem fuso.

Dados gravados antes dessa correção, em negócio fora de Brasília, ficaram com a hora local do negócio.

**Intervalo contra coluna `datetime` se converte para o fuso do app, nunca para UTC.** O banco guarda a hora de parede de
`config('app.timezone')`, então o início e o fim do dia do negócio viram `->setTimezone(config('app.timezone'))` antes do
`whereBetween`. Com `->utc()` a janela andava 3 horas: mensalidade do clube paga entre meia-noite e 3h caía no dia errado do
faturamento, e o mesmo valia para "Sua semana" e o resumo do Telegram. Quem pegou foi o build noturno, que roda às 23h de Manaus
(meia-noite em Brasília); `ClubTest::test_a_fee_paid_just_after_midnight_counts_on_that_day` trava o caso.

---

## Integrações externas: sempre com log

Toda integração com serviço de fora (gateway de pagamento, push, Telegram e o que vier) registra **cada chamada** (o quê, status,
tempo, ids), **cada aviso recebido** e **cada decisão** (pago, cancelado, liberado, recusado e por quê), num canal próprio quando o
volume pedir (`payments`). Nunca token, chave, copia e cola ou dado pessoal. Integração nova sem isso não está pronta.

---

## Tela nova ou mudada: avaliação de UX/UI antes e depois

Vale para toda mudança que alguém vê (painel, admin, página pública, landing, guias):

1. **Antes de desenvolver**, avalie o pedido com a skill `ux-ui-expert` e diga se faz sentido do jeito pedido. Se a tela atual
   precisar ser refatorada para a mudança caber bem, **proponha a refatoração e espere o ok do dono do projeto** antes de fazer.
2. **Antes de publicar e antes de dizer que está pronto**, passe a tela pela `unslop-ui` (texto e enfeites com cara de IA) e de
   novo pela `ux-ui-expert` (revisão do resultado), corrija o que elas apontarem e só então teste, faça o deploy e avise.
3. **Mande os prints** da tela real (celular e computador) ao dono do projeto, com `SendUserFile`, junto do aviso de que está pronto.

## Feature nova: o que acompanha o código

Feature pronta não é só código no ar. Toda feature nova que muda o que o dono, a equipe, o cliente final ou o
vendedor veem leva junto:

1. **Guias.** Atualizar o Guia do Marcaí (`resources/js/guides/owner.js`, com a versão de agendamentos e de pedidos
   quando couber) e, se muda a venda, o Guia do vendedor (`seller.js`), no mesmo commit; print novo ou refeito passa por
   `scripts/guia/imagens.py`. Eles vão ao ar no deploy (ver `guias.md`). As apresentações (`scripts/apresentacoes/`) entram
   quando a feature muda o argumento de venda.
2. **Landing page**, quando for um argumento de venda útil (não toda melhoria interna). Preço só pela seção de planos,
   que lê o Financeiro.
3. **Comunicado no sistema**, sempre, para os **vendedores** (público Vendedores) e para os **gestores** (Donos,
   filtrando por `TenantMode` quando a feature for de um modo só). O texto é escrito para quem lê: o que muda no dia
   a dia, onde fica, e — para o vendedor — como usar na venda. **Mostre o rascunho ao dono do projeto e só publique
   depois do ok dele**: comunicado sai por push e abre sozinho, não tem volta.

Correção de defeito e mudança interna não precisam de nada disso, a não ser que mudem o que alguém vê.

---

## Regras Gerais

- **Data é sempre `d/m/Y`, e com hora é `d/m/Y H:i:s`.** Use `App\Support\BrazilianDate::date()`
  e `::dateTime()` em vez de espalhar `->format('d/m/Y')` pelo código — quando o padrão mudar, muda
  num lugar só. Campo que guarda `datetime` (`paid_at`, `charged_at`, `created_at`) mostra a hora;
  campo que guarda `date` (`scheduled_date`, `started_on`) não inventa `00:00:00`.
  No front, o mesmo papel é de `resources/js/format.js` — **não** reescreva o formatador na tela:
  `formatDate` já esteve copiado em seis arquivos e `formatMoney` em onze.

| Helper | Devolve |
|---|---|
| `formatDate` | `22/09/2026`, tolerando nulo e data com hora junto |
| `formatDateTime` | `22/09/2026 14:30:00` |
| `formatMoney` | `R$ 89,00`, com nulo virando `R$ 0,00` |
| `formatPrice` | igual ao anterior, mas nulo vira **`Sob consulta`** |

  `formatMoney` e `formatPrice` existem separados de propósito: no catálogo, serviço sem preço
  mostra "Sob consulta"; num total de relatório, o certo é `R$ 0,00`.
  **Valor que vai para consulta continua `Y-m-d`.** Em `ReportService` o `from`/`to` alimenta o
  `whereDate` e o `from_label`/`to_label` é o que a tela mostra. Formatar o campo que a query usa
  quebra o relatório sem erro nenhum — só devolve zero.
- **Nunca adicionar comentários inline no código** (`// comentário` ou `/* */`)
- **Tudo que a pessoa lê é PT-BR**: labels, placeholders, botões, títulos, flash messages,
  mensagens de validação e os `reason` de horário indisponível. Quem usa é brasileiro.
- **Só o código é em inglês**: nomes de classes, métodos, variáveis, colunas, rotas nomeadas e
  chaves de regra de validação
- Regras sem `messages()` caem em `lang/pt_BR/validation.php`. Ao criar um campo novo, adicione o
  nome dele em `attributes` lá para a mensagem padrão sair legível
- Nunca usar `view()` no backend — sempre `Inertia::render()`
- Slugs são sempre gerados pelo backend
