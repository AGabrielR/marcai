---
paths:
  - "**/*Club*"
  - "**/*StandingOrder*"
  - "**/*Promotion*"
  - "**/*Module*"
  - "**/clubSchedule.js"
---

## Clube (assinatura do cliente do negócio)

> **Na tela o nome é "Assinaturas"**, nunca "clube" (pedido do dono do projeto em 14/10/2026: clube não soa natural). O módulo é
> **Assinaturas**, cada `ClubPlan` é um **plano**, quem assina é **assinante** e a cobrança é a **mensalidade da assinatura**. O código
> (`Club*`, `club_*`), as rotas (`/painel/clube`, `/clube/mensalidade/{token}`) e os comandos (`clube:*`) continuam com o nome antigo.
> Texto novo segue o vocabulário da tela; os testes de navegador procuram "Assinaturas" no menu.

O negócio vende um plano mensal ao cliente dele: "4 manicures por R$ 120", "barba à vontade" ou, em modo
produtos, "4 bolos por mês" (ver *Clube em encomenda*). Quem inscreve é **o dono, pelo painel** (`/painel/clube` ou a ficha do cliente); a página pública só **apresenta** o clube.

| Peça | Papel |
|---|---|
| `club_plans` + `club_plan_service` | o plano: preço, `uses_per_cycle` (nulo = à vontade) e os serviços cobertos |
| `club_memberships` | cliente ↔ plano, `ClubMembershipStatus` (Ativa, Pausada, Cancelada), **preço congelado**, `started_on` |
| `club_charges` | uma mensalidade por mês do clube, `unique(membership, period_start)`, pago/forma/cobrado como no A receber |
| `appointments.club_membership_id` | o atendimento coberto |
| `ClubService` | período, uso, cobertura, inscrição, mensalidades, formatação |
| `clube:mensalidades` | scheduler às 06:00: cria a mensalidade do mês que começou |
| `club_standing_orders` | pedido fixo (produtos) ou horário fixo da assinante (serviços), ver abaixo |

### Limite por semana (modo serviços)

`club_plans.per_week` (só com limite e só em serviços; o controller grava falso no resto): "1 vez por semana" é o pacote semanal da
manicure. `used()` conta de domingo a sábado da semana da data em vez do mês do clube, então `cover()`, o horário fixo e a tela
("1 de 1 usos nesta semana") seguem sozinhos, e um mês de 5 quintas tem 5 horários. A mensalidade continua mensal. `usesLabel()`
escreve "N vezes por semana"; o formulário do plano mostra **Por mês / Por semana** quando há limite.

### Pacote de atendimentos (modo serviços)

`club_plans.per_package` (com limite, só serviços; o controller desliga `per_week` junto): "Pacote de 4 atendimentos". O ciclo não é
data: **cada `ClubCharge` é um pacote**, e cada atendimento coberto guarda o pacote que consome em `appointments.club_charge_id`.
`cover()` usa o primeiro pacote com vaga (`packageFor()`, contando os não cancelados); sem vaga, **cria a renovação** (mensalidade nova
com `period_start` = data do atendimento, ou o dia seguinte livre) e cobre com ela. `enroll()` cria o primeiro pacote no `started_on`;
`clube:mensalidades` não gera pacote por data e só avisa a renovação no dia em que ela começa. A carência de 5 dias conta do
`period_start`, então renovação futura (criada pelo horário fixo) não encerra ninguém antes da hora. No horário fixo, a semana nasce
Confirmada se o pacote dela já foi pago, e `confirmPaid()` confirma pelo `club_charge_id`. A tela mostra "2 de 4 atendimentos do pacote" e
"pacote desde dd/mm"; a mensalidade, "Pacote a partir de dd/mm". `ClubFixedSlotTest` cobre.

**Pagar para usar:** atendimento coberto por pacote **não pago** fica Pendente (`cover()` rebaixa o Confirmado) e o detalhe avisa
(`package_unpaid`); pagar o pacote (`confirmPaid()`) confirma **todos** os atendimentos dele. **Fim do pacote:** quando o último atendimento
é concluído (`AppointmentService::update()`) ou, sem marcar concluído, quando a data dele passa (`clube:mensalidades` de manhã),
`warnRenewal()` cria a renovação se ainda não existe e manda `ClubAlert` com `renewals` ("Pacote encerrado: cobre a renovação", link
para Mensalidades, onde está a cobrança pronta no WhatsApp). `club_charges.renewal_alerted_at` garante um aviso por pacote.

### O mês do clube conta do dia em que o cliente entrou

`periodFor()` usa `started_on` com `addMonthsNoOverflow` (entrou dia 31 → o mês seguinte começa dia 28/02).
"Usos do mês" são os atendimentos cobertos e não cancelados **dentro desse período**, inclusive os já
marcados para a frente. Cancelar devolve o uso sozinho, porque a contagem ignora cancelados.

### Renovação e falta de pagamento

O dono é avisado pelo mesmo caminho do pagamento em aberto: `clube:mensalidades` junta por negócio quem
**encerra amanhã** (último dia da carência), quem **foi encerrado** e quem ganhou **mensalidade nova**, e dispara
`ClubAlert` (canal do tenant, `.club.alert`, toast só para quem não é funcionário) e `SendClubAlertPush`
(`sendToOwners`). Sem nada a dizer, não dispara.

Não há ação de renovar: `clube:mensalidades` (06:00) cria a mensalidade quando começa um novo mês do
clube, e a cobertura segue. **Antes** disso, ele encerra (`Cancelada`, `cancellation_reason =
ClubService::UNPAID_REASON`) a assinatura ativa com mensalidade **sem pagamento registrado 5 dias depois
do início do mês** (`GRACE_DAYS`), liberando os atendimentos futuros. A lista de membros mostra os
encerrados dos últimos 30 dias com o motivo; a mensalidade continua em aberto para o dono cobrar.
Ativar de novo gera a mensalidade do mês e cobre os próximos atendimentos.

Editar a assinatura troca **clube e mensalidade combinada** — o valor novo atualiza também a mensalidade
em aberto, e trocar de clube recalcula a cobertura dos próximos atendimentos. A data de início não se
edita: mudaria os meses do clube e as mensalidades já geradas.

### Cobertura: automática, no servidor, e o preço não muda

`ClubService::cover()` roda em **todo** caminho de criação — `AppointmentService::book()` (dentro da
transação), `RecurrenceService::create()` (cada data) — e `reapply()` na remarcação. Caminho novo de
criação chama `cover()`. A inscrição cobre os agendamentos futuros já marcados; pausar ou cancelar os
**libera**; reativar cobre de novo. O dono ainda pode tirar ou pôr um atendimento no clube pelo detalhe.

O atendimento coberto **guarda o preço normal** e ganha `club_membership_id` e **`club_amount`**: quanto do
preço o clube pagou. No modo serviços é o preço inteiro; no pedido pode ser só uma parte. O que o cliente
paga é `Appointment::amountDue()` (`price − club_amount`), e no SQL `Appointment::DUE_SQL`. Quem desconta é
quem soma, e **todos usam esse valor** — nunca `whereNull('club_membership_id')`, que jogaria fora o resto de
um pedido coberto pela metade:

| Onde | Regra |
|---|---|
| `ReportService` | faturamento e previsto somam `amountDue()`; o painel soma as mensalidades pagas (`club_revenue`) e as do período |
| `PaymentService` (A receber) | só entra o que tem `DUE_SQL > 0`, com esse valor (`amount_due` na tela e na cobrança pelo WhatsApp) |
| `CustomerService::summary()` | total gasto = `DUE_SQL` dos concluídos + mensalidades pagas |

Cobrir grava `club_amount`; liberar (`clearCoverage()`, `releaseUpcoming()`) zera `club_amount`,
`club_membership_id` e o `club_quantity` dos itens. A migration 000051 preencheu `club_amount = price` nos
atendimentos que já estavam cobertos.

Guardar preço zero parecia mais simples e é o erro: a confirmação **pública** mostraria "Gratuito", e
qualquer um digitando o telefone de outra pessoa descobriria que ela é assinante. Por isso o `format()`
(público) não leva nada do clube, e o painel usa `formatForPanel()` (`club`, `can_use_club`).
`ClubTest::test_a_public_booking_by_a_member_is_covered_but_the_public_page_shows_nothing_of_it` trava isso.

### Dias e horários do clube

`club_plans.weekdays` (JSON, nulo = todos os dias) e `starts_at`/`ends_at` (nulos = o dia todo) limitam
**quando** o clube cobre — "barba à vontade de terça a quinta, das 09:00 às 16:00", para encher os
horários vazios. Quem decide é `ClubPlan::allows($data, $início, $fim)`: o dia da semana precisa estar
na lista e o atendimento precisa **começar e terminar** dentro da faixa.

- Fora da regra, o `cover()` pula o plano: o cliente agenda normalmente e paga avulso, e o uso do mês
  não é gasto. **Não existe bloqueio de agendamento para assinante** — isso exigiria a página pública
  reconhecer o assinante pelo telefone, que é justamente o vazamento que o clube evita.
- O dono ainda pode pôr à mão um atendimento fora da regra (`setCoverage()` chama
  `cover($appointment, anyTime: true)`). O detalhe do atendimento avisa (`club.outside_schedule`).
  Remarcar passa pelo `reapply()`, que volta a respeitar a regra.
- Mudar dias ou horários no `update()` recalcula os atendimentos futuros de quem está no clube
  (`recoverPlan()`), como a troca de clube de uma assinatura.
- O controller grava `weekdays` nulo quando os 7 dias vêm marcados; o Form Request recusa "restrito"
  com os 7 dias e sem horário, porque isso não restringe nada.
- `scheduleLabel()` escreve a regra do jeito falado ("Terça a quinta, das 09:00 às 16:00",
  "Segunda, quarta e sexta") e vai para a lista de clubes, a ficha do cliente e o convite público
  (`schedule_label`). A prévia do formulário usa `resources/js/clubSchedule.js`, com a mesma regra.

### Clube em encomenda (modo produtos)

O uso conta **itens**, não pedidos: "4 bolos por mês" são 4 unidades, em quantos pedidos forem.
`ClubService::cover()` desvia para `coverOrder()` quando o negócio vende produtos, e o `OrderService::place()`
chama `cover()` dentro da transação (site e painel).

| Regra | Como |
|---|---|
| uso do mês | soma de `appointment_items.club_quantity` dos pedidos não cancelados da assinatura no período |
| cobertura | item a item, na ordem do pedido, até acabar o saldo: `club_quantity = min(quantidade, restante)`; o excedente é pago |
| uma assinatura por pedido | a primeira (por `started_on`) que cobrir alguma coisa |
| taxa de entrega | entra no `club_amount` só se `club_plans.includes_delivery` e o pedido tiver ao menos um item coberto |
| promoção | vale só sobre a parte **não** coberta: `repriceOrder()` chama `PromotionService::best()` de novo com os itens restantes (e o mesmo cupom, se havia) |
| dias e horários | `ClubPlan::allows()` contra o início e o fim da janela do pedido |

O vocabulário do formulário e das listas vem de `tenant.labels.club` (`TenantMode::labels()`), e o rótulo de
uso de `usageLabel()` (`resources/js/clubSchedule.js`) e de `ClubPlan::usesLabel($itens)`.

### Pedido fixo (modo produtos)

"Toda sexta, 2 pães, entrega às 10:00": o membro do clube pode ter um ou mais `ClubStandingOrder` (dia da
semana, janela, retirada ou entrega, unidade, itens em `club_standing_order_items`). Só o dono mexe, pelo cartão
do membro em `/painel/clube?aba=membros` (`Panel\StandingOrderController`, `StandingOrderService`).

| Regra | Como |
|---|---|
| quando nasce o pedido | `clube:pedidos-fixos` (scheduler, 06:10, depois do `clube:mensalidades`) cria os pedidos dos próximos 7 dias (`DAYS_AHEAD`); criar, editar ou retomar um pedido fixo gera na hora |
| por onde passa | `OrderService::place($tenant, $data, fromPanel: true)`: mesmo lock, mesmo limite por janela, cliente pelo telefone, nasce **Confirmado**, coberto pelo clube como qualquer pedido |
| não duplica | `appointments.club_standing_order_id` + `unique(club_standing_order_id, scheduled_date)`; a checagem inclui pedidos cancelados e apagados, então semana cancelada pelo dono não volta |
| preço | o do dia em que o pedido é criado; produto inativo sai do pedido, e sem item nenhum a semana é pulada |
| não coube | janela cheia, dia fechado, bloqueio: a semana é pulada e o dono recebe `ClubAlert` com `skipped` (toast + push, link para a aba Membros) |
| quem gera | só assinatura `covering()` (ativa), pedido fixo ativo e negócio ativo em modo produtos; pausar a assinatura para de gerar, e os pedidos já criados seguem a regra de liberar cobertura |

Editar o pedido fixo **não** mexe nos pedidos já criados: o dono ajusta ou cancela esses na agenda, como qualquer
pedido.

### Horário fixo da assinante (modo serviços)

"Toda quinta, 14:00, Manicure": no modo serviços o mesmo `ClubStandingOrder` vira **horário fixo**, com `service_id` (um serviço
que o plano cobre), `professional_id` opcional, `location_id` e sem itens nem `fulfillment` (nulo). As rotas são
`/painel/clube/membros/{id}/horarios-fixos` e `/painel/clube/horarios-fixos/{id}` (mesmo `StandingOrderController`, tela
`Panel/Club/FixedSlot`); o cartão do membro mostra "+ Horário fixo". O horário fica **reservado até a assinatura acabar**, numa janela
que anda sozinha: de hoje até `max(FIXED_DAYS_AHEAD (90), tenants.max_advance_days)` dias, para a cliente que abre a agenda daqui a
60 dias nunca encontrar a quinta da assinante livre. A confirmação segue a **mensalidade** de cada mês do clube:

| Momento | O que acontece |
|---|---|
| criar, editar ou retomar o horário fixo | marca na hora todas as semanas da janela (hoje só se o horário ainda não passou), como **Pendente**, ou **Confirmado** nas semanas de um mês do clube já pago |
| todo dia | `clube:pedidos-fixos` (06:10, depois da mensalidade das 06:00) estende a janela pelos dias novos |
| mensalidade paga (`confirmCharge()`: "Marcar como paga" ou o Pix pelo site) | `StandingOrderService::confirmPaid()` passa os Pendentes **daquele mês do clube** para **Confirmado**; os meses seguintes continuam Pendentes, segurando o horário |
| sem pagamento em 5 dias, ou assinatura cancelada | a assinatura encerra (`cancelOverdue()` ou o dono → `changeStatus(Cancelada)`) e `releasePending()` **cancela** todos os Pendentes de hoje em diante, soltando o `club_standing_order_id` deles para poderem voltar se a assinatura for reativada |
| reativar | `changeStatus(Ativa)` chama `generateForMembership()` de novo |
| desfazer o pagamento | não mexe em nada |

- **Por onde passa:** `bookFixed()` pega o mesmo `Cache::lock` do `book()` e cria pelo `RecurrenceService::create()` (uma ocorrência,
  sem `AppointmentCreated`, então o dono não recebe um push por horário), grava `club_standing_order_id` e o status, e cobre com
  `cover($a, anyTime: true)` quando a regra de dias e horários do plano não cobriria: foi o dono que escolheu o horário.
- **Limite do plano:** antes de cada data, `used()` do mês do clube daquela data; esgotado, a data é pulada **sem aviso** (num mês de 5 quintas, o plano de 4
  marca 4). Com vários horários fixos, as datas são preenchidas em ordem de data e hora.
- **Não coube** (horário ocupado, dia fechado, serviço desativado ou fora do plano): a data é pulada, logada, e o dono recebe
  `ClubAlert` com `skipped` ("Horário fixo não marcado…, remarque à mão"). Ao criar, editar ou retomar, o aviso sai na hora (`warn()`).
- **Não repete:** `club_standing_orders.generated_until` guarda até onde o horário já foi considerado (o fim da janela), então
  data pulada ou remarcada pelo dono não volta no dia seguinte; editar zera o campo. A checagem de `unique(club_standing_order_id,
  scheduled_date)` continua valendo, com cancelados e apagados.
- O detalhe do atendimento mostra "Horário fixo do clube" e, enquanto Pendente, "confirma sozinho quando a mensalidade for paga"
  (`formatForPanel()['fixed_slot']`). Nada vai para o cliente sozinho: o lembrete pelo WhatsApp continua sendo o toque do dono.
- `ClubFixedSlotTest` cobre o ciclo.

### Na página pública

`BookingController` manda `clubs` (`ClubService::publicPlans()`) nos dois modos: nome, preço, usos, descrição,
ids de serviço, `includes_delivery` e `join_url` — o `wa.me` do negócio com "quero assinar". **Nunca** membros
nem contagem. Ao escolher um serviço coberto (ou adicionar ao carrinho um produto coberto), `ClubOffer.vue`
aparece uma vez por item, avisando que quem já é do clube pode seguir.

### Duas armadilhas

1. **Modal teleportada perde a cor da marca.** `--brand` é definida no elemento raiz do layout; o
   `<Teleport to="body">` sai dele e cai no teal do `:root`. `ClubOffer` e `AppointmentDetails` aplicam
   `brandStyleFor(tenant)` (`resources/js/brand.js`) no próprio contêiner. Modal nova com `brand-*` faz o mesmo.
2. **`club_memberships.customer_id` é `nullOnDelete`.** O `marcai:purgar` apaga o cliente em definitivo; a
   assinatura e as mensalidades pagas ficam (é faturamento do negócio), com "Cliente removido" na tela.

## Módulos do negócio (ligar e desligar)

Configurações → Módulos (só o dono): Clube, Promoções, Comunicados para a equipe, A receber, Avaliações e Assistente com IA (ver `ia.md`).
`App\Support\TenantModules` é a lista; `Tenant::usesModule($chave)` responde, lendo `tenants.disabled_modules`
(JSON com as chaves **desligadas**, nulo = tudo ligado) — exceto `reviews`, que continua sendo
`tenants.reviews_enabled` (saiu da aba Agendamento para cá, para não haver duas chaves da mesma coisa).

| Camada | Como respeita |
|---|---|
| rotas do painel | middleware `module:{chave}` → 404 (37 rotas: clube, pedido fixo, cobertura, promoções, comunicados da equipe, A receber, avaliações) |
| menu | item com `module:` no `navigation` do `PanelLayout`, escondido por `tenant.modules` (prop compartilhada) |
| clube | `ClubService::cover()` não cobre e `publicPlans()` volta vazio |
| promoções | `PromotionService::best()`, `apply()`, `quote()`, `publicPromotions()` e `hasCoupons()` param na hora |
| A receber | `PaymentAlertService` pula o negócio; marcar pagamento no detalhe continua valendo |

Desligar **não apaga nada**. O Clube só desliga sem assinatura `covering()` (`UpdateModulesRequest`), para ninguém
pagar mensalidade de algo escondido. Módulo novo entra em `TenantModules::LIST`, nas rotas e no menu.

## Promoções

Desconto por período, nos dois modos (`/painel/promocoes`, só o dono). `Promotion` tem nome, desconto
(`PromotionDiscountType`: percentual ou valor fixo), período, os serviços ou produtos que entram
(`promotion_service`; **lista vazia = tudo**), `max_uses` opcional e `code` opcional.

| Campo | Regra |
|---|---|
| `applies_by` = `Agendamento` | "quem agenda no período": o dia de **hoje** (fuso do negócio) está entre `starts_on` e `ends_on` |
| `applies_by` = `Atendimento` | "quem marca para o período": o `scheduled_date` está entre as datas |
| `code` nulo | automática, para todo mundo que se encaixa |
| `code` preenchido | só com o cupom digitado; guardado em maiúsculas, `unique(tenant_id, code)` |
| `max_uses` | conta agendamentos não cancelados com `promotion_id`; esgotou, some da página |

### Um lugar para calcular

`PromotionService::apply()` é chamado dentro da transação de **todo** caminho de criação:
`AppointmentService::book()` (via `withPromotion()`), `RecurrenceService::create()` (data por data, só
automáticas) e `OrderService::place()` (sobre os itens elegíveis; a taxa de entrega nunca tem desconto).
Cupom informado e inválido derruba com `coupon => PromotionService::INVALID_COUPON`. Entre as promoções que
valem, ganha a de **maior desconto** — o cupom não obriga a usar a própria promoção se uma automática der mais.

O agendamento guarda `price` **já com desconto**, mais `discount` e `promotion_id`. Faturamento, A receber e
total gasto continuam somando `price` sem regra nova. Valor fixo nunca passa do preço (fica em zero).

**Clube vence promoção.** Se o `ClubService::cover()` cobre o atendimento, ele devolve o preço cheio e zera
`promotion_id`/`discount` — o uso da promoção não é gasto em algo que o clube já pagou.

### Na página pública

`publicPromotions()` manda só as **automáticas** em vigor (as de "quem agenda" só depois de começarem),
para o selo no catálogo. Cupom **nunca** vai para a página: `hasCoupons` só liga o campo "Tem cupom?".
O valor final vem de `POST /promocao/previa` (`PromotionQuoteController`, `throttle:promotion-quote`, 30 por minuto, contra tentativa de
adivinhar código), que calcula no servidor para o dia escolhido. A confirmação mostra a promoção e o desconto.
