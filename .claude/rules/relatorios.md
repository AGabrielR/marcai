---
paths:
  - "**/*Report*"
  - "**/*Review*"
  - "**/*Onboarding*"
  - "**/WeekSummary*"
  - "**/Promote.vue"
  - "**/QrCode*"
  - "resources/js/Pages/Panel/Dashboard.vue"
---

## Relatórios

**No painel** (desde 22/11/2026) a tela mostra **um período por vez** (`?periodo=`, `ReportService::PANEL_PERIODS`: `hoje`, `7-dias`,
`mes` (padrão) e `mes-passado`). `forTenant($tenant, $key)` devolve `summary` (marcados, concluídos, cancelados e a taxa, faturamento,
mensalidades, ticket médio = faturamento dos concluídos ÷ concluídos, e o previsto), `previous` (a mesma conta no período anterior: ontem,
os 7 dias anteriores, o mês anterior; **em "Este mês" vai só até hoje e compara com os mesmos dias do mês anterior**, senão um mês pela
metade sempre perdia), `series` (dia a dia; em "Este mês" até o fim do mês, para mostrar o que já está marcado; vazio em "Hoje"),
`by_item` (por serviço, ou por produto pelos itens), `by_professional` (só com profissionais ligados) e `by_method` (concluídos e
mensalidades pela forma de pagamento, "Não informado" quando ninguém marcou). O previsto aparece só em "Este mês". As avaliações saíram
desta tela: elas já estão em Avaliações.

O admin continua com três janelas fixas (hoje, últimos 7 dias e mês atual, `periods()`) e uma série de 14 dias.

| Métrica | O que conta |
|---|---|
| `appointments` | tudo que não foi cancelado |
| `cancellations` | só cancelados |
| `revenue` | soma do preço dos **concluídos** — dinheiro que entrou |
| `expected` | soma do preço dos não cancelados — dinheiro previsto |

`forTenant()` para o painel e `forPlatform()` para o admin, que ainda devolve `by_tenant` com as
três janelas por cliente. Toda consulta usa `withoutGlobalScope('tenant')` com `where('tenant_id')`
explícito — o relatório do admin cruza clientes de propósito, então não pode depender do scope.

## Exportação para a contabilidade

Desde 22/11/2026, o bloco **Para a contabilidade** em Relatórios (só o dono) escolhe um período de `AccountingExportService::periods()`
(os últimos 12 meses, o anterior selecionado, e o ano atual e o anterior) e oferece:

| Saída | Rota | O que é |
|---|---|---|
| Planilha | `GET /painel/relatorios/planilha?periodo=AAAA-MM` ou `AAAA` | CSV com `;`, vírgula decimal e BOM UTF-8 (abre certo no Excel em português): data, tipo, descrição, valor, forma, pago em, código e a linha de total |
| Relatório mensal (MEI) | `GET /painel/relatorios/receitas-do-mes?mes=AAAA-MM` | `Panel/Reports/Monthly.vue`, no modelo do Relatório Mensal das Receitas Brutas do MEI (I revenda, II industrializados, III serviços, IV total), impresso pelo navegador (`@media print` só do `#monthly-report`) |

- **Mesma conta do faturamento**: atendimento **concluído** com `scheduled_date` no período, pelo `amountDue()` (o que a assinatura cobre
  não entra), mais mensalidade de assinatura **paga** no período (`paid_at` no fuso do negócio). Assim a assinatura não conta duas vezes.
- **Sem dado de cliente**: nem nome nem telefone, porque o contador não precisa (minimização da LGPD). Descrição que começa com `= + - @`
  ganha um `'` na frente (`safeCell()`), para o Excel não executar fórmula escrita no nome de um serviço.
- Serviços caem na seção III. Em modo produtos o total vai para a II ("Feitos por você", padrão) ou para a I ("Comprados para revender"),
  escolha só da tela. As linhas "com/sem documento fiscal" ficam em branco: o Marcaí não emite nota.
- O período vem só da lista (`Rule::in`), então não dá para pedir um intervalo arbitrário. `AccountingExportTest` cobre.

## Avaliações (eNPS)

Duas fontes, mesma tabela, separadas por `reviews.author`:

- `ReviewAuthor::Cliente` — quem agendou, convidado na tela de confirmação (`/avaliacao/{code}`),
  sempre opcional e no máximo uma por agendamento
- `ReviewAuthor::Tenant` — o dono do negócio avaliando o sistema, pelo próprio painel

Cada resposta tem a nota eNPS (0–10) e três notas opcionais: praticidade, sistema e funcionalidades.

eNPS = `%promotores (9–10) − %detratores (0–6)`. A conta vive em `ReviewService::summary()` e é
replicada no front só para a pré-visualização; **a fonte de verdade é o back**.

O convite some se o cliente desligar `reviews_enabled`.

## Página inicial do dono: primeiros passos, sua semana e Divulgar

A Agenda do dia (`Panel\DashboardController`) leva duas props que **só o dono** recebe (funcionário: `null`):

| Prop | De onde | O que mostra |
|---|---|---|
| `onboarding` | `OnboardingService::forPanel()` | lista de primeiros passos com progresso; some quando tudo está feito ou quando o dono clica em "Esconder" (`tenants.onboarding_dismissed_at`) |
| `weekSummary` | `ReportService::weekSummary()` | últimos 7 dias contra os 7 anteriores: recebidos (por `created_at`), pelo link (`channel = Site`), quanto entrou (`amountDue()` dos concluídos + mensalidades pagas), clientes novos, cancelamentos e o mais pedido |

Os passos são calculados na hora, a partir do que já existe — não há tabela de progresso: serviço ativo,
horário cadastrado, logo, telefone, push do usuário (só quando `webpush.enabled`), `tenants.link_shared_at`
(marcado ao copiar o link, imprimir o cartaz ou baixar o QR em `/painel/divulgar`) e o primeiro agendamento
pelo site. Cada passo aponta para a tela certa; as abas de Configurações aceitam `?aba=` (`hours`,
`schedule`, `whatsapp`, `appearance`, `password`).

`/painel/divulgar` (`OnboardingController::promote`, só o dono) mostra o link, textos prontos e um cartaz A4
com logo, cor e QR code. O QR é **gerado no servidor** (`App\Support\QrCode`, biblioteca `bacon/bacon-qr-code`),
nada sai para serviço de fora. O cartaz imprime pelo próprio navegador (`@media print` em `Promote.vue`, com
`print-color-adjust: exact`); "Salvar como PDF" é o caminho no celular. O `v-html` do SVG é aceitável aqui
porque o conteúdo é nosso, não do usuário.

### De onde veio o agendamento: `appointments.channel`

`BookingChannel` (`Site`, `Painel`), gravado em todo caminho de criação: `AppointmentService::book()` é o site,
`RecurrenceService::create()` é o painel, e `OrderService::place()` decide por `$fromPanel` (pedido fixo do
clube entra como painel). Agendamento anterior à coluna fica nulo. Caminho novo de criação grava o canal.
