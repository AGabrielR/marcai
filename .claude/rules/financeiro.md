---
paths:
  - "**/*Billing*"
  - "**/*Payout*"
  - "**/*Commission*"
  - "**/*Subscription*"
  - "**/*Plan*"
  - "**/*Partner*"
  - "**/*Referral*"
  - "**/*Charge*"
  - "**/*Payment*"
  - "**/PixCode*"
  - "**/*Impersonat*"
  - "**/*Seller*"
  - "**/*Sales*"
  - "**/*Cost*"
  - "app/Http/Controllers/Admin/**"
  - "resources/js/Pages/Admin/**"
  - "resources/js/Layouts/AdminLayout.vue"
---

## Financeiro (painel do administrador)

`/admin/financeiro` reúne o **catálogo** de planos, os parceiros e os custos da plataforma, mais o
resumo do resultado. É o único lugar do sistema com dado financeiro — o painel do cliente **nunca**
vê preço de plano, comissão ou custo.

> **Qual plano um cliente tem se define no cadastro do cliente**, em `/admin/clientes/{id}/editar`,
> e não no Financeiro. O Financeiro é onde os planos *existem*; a tela do cliente é onde um plano é
> *contratado*. `TenantController::store()`/`update()` chamam `syncSubscription()`, que delega ao
> `BillingService`. Plano novo no catálogo aparece sozinho na tela do cliente via `planOptions()`.

| Tabela | Papel |
|---|---|
| `plans` | preço de tabela e comissão do plano |
| `partners` | quem vende por você |
| `subscriptions` | liga tenant ↔ plano ↔ parceiro, com preço e comissão **congelados** |
| `platform_costs` | infraestrutura e ferramentas, com recorrência |

### Por que preço e comissão ficam na assinatura

`subscriptions.price` e `subscriptions.commission` são copiados do plano no momento da contratação,
não lidos dele. Reajustar um plano **não** pode mexer no que já foi combinado com quem assinou antes.
`BillingService::fill()` faz essa cópia; não troque por um `join` no plano.

### Plano anual: `subscriptions.cycle`

`BillingCycle` (Mensal, Anual). O anual é **pague 10, use 12** (`ANNUAL_MONTHS_PAID`). A assinatura continua guardando
o **valor por mês**: no anual, `price` = preço do plano × 10 ÷ 12 (`monthlyFromPlan()`, R$ 59 vira R$ 49,17). Por isso
receita mensal, comissão, desconto de indicação e relatórios **não mudaram uma linha**: todos já somavam `price` por mês.
A cobrança de verdade é `Subscription::chargeAmount()` — no anual, `price × 12` **arredondado para reais inteiros**
(R$ 590, não R$ 590,04). O ciclo entra no cadastro do cliente, no "Tornar cliente" da Prospecção e no Financeiro; para o
vendedor, trocar o ciclo depois da venda vira pedido de aprovação como o plano e o preço (`subscription_cycle` no
`WATCHED`). A migration 000060 baixou o Essencial de R$ 89 para R$ 59; assinatura existente mantém o preço combinado.

### Repasse aos vendedores e Pix de cobrança

**Mensalidades: pague para usar** (`SubscriptionChargeService`, `subscription_charges`, uma linha por assinatura e
período `Y-m`, `unique(subscription_id, period)`). A mensalidade de cada mês vence no **dia 10** (`DUE_DAY`); o anual é uma
cobrança só, no primeiro mês cobrado e a cada 12 meses. O **mês grátis** é `subscriptions.trial_ends_on` (status `Teste`,
rotulado "Mês grátis"; `BillingService::fill()` põe início + 1 mês quando vem em branco): o primeiro mês cobrado é aquele
cujo dia 10 já está depois do fim do grátis. Sem mês grátis, o mês de entrada é cobrado, vencendo no dia 10 ou no próprio
dia da entrada, se for depois. Nada é gerado antes de `SINCE` (2026-10). `generate()` é idempotente como o dos repasses
(o que está pago congela; em aberto recalcula valor com o desconto de indicação; quem deixou de dever perde a linha em
aberto, menos assinatura cancelada, que guarda o histórico). Gera ao abrir o Financeiro, ao Cobrar e a cada rodada dos
alertas. **Marcar como paga** (Financeiro → Assinaturas, só administrador) passa `Mês grátis`/`Inadimplente` para `Ativa`.
**O bloqueio é manual**: o sistema não desativa ninguém. O Telegram avisa no dia 1 (a partir das 08:00, `NOTICE_HOUR`) a
lista do mês para cobrar e, no dia do vencimento a partir das 08:00, cada mensalidade sem pagamento (`charge-due:{id}`,
uma vez, juntas numa mensagem), fora assinatura cancelada. Cobrar pelo painel usa a mensalidade em aberto mais antiga
(título, valor e vencimento dela) e grava `charged_at`.

**Repasse** (`PayoutService`, `partner_payouts`, aba **Repasses** do Financeiro): a comissão de cada mês vence no dia 10
do mês seguinte (`DUE_DAY`). **A partir de `SubscriptionChargeService::SINCE`, só entra mensalidade paga** daquele período
(`paidLines()`): percentual da faixa × o valor da mensalidade (no anual, a anuidade inteira, adiantada no mês dela). Mês
grátis e mensalidade não paga não geram comissão. Antes disso valia a regra antiga (assinatura **Ativa** com `started_on`
até o fim do mês; anual no mês do aniversário de `started_on`).
`marcai:repasses` (dia 1, 01:00) fecha o mês anterior; a tela e o lembrete chamam o mesmo `generate()`, idempotente:
recalcula o que está em aberto e **nunca mexe no que já foi pago** (o valor pago fica congelado, com `details` por cliente).
Valor zerado apaga a linha em aberto. O lembrete sai no Telegram a partir do dia 10 (`payoutAlerts()`, chave
`payout:{período}`, uma vez), com nome e valor de cada um e quem está sem chave Pix — a chave em si não vai para o Telegram.

**Chave Pix do vendedor**: `partners.pix_key`/`pix_name`. O vendedor salva em Minha conta (`Admin\AccountController`,
`UpdatePixRequest` só autoriza vendedor com parceiro) e vê os próprios repasses em Minhas vendas, sem a chave; o
administrador também edita no cadastro do parceiro e copia a chave na aba Repasses.

**Pix de cobrança por plano**: `plans.pix_monthly_code`/`pix_monthly_qr` e `pix_annual_code`/`pix_annual_qr` (imagem em
`storage/app/public/plans`, trocar ou tirar apaga a anterior — `BillingService::updatePlanPix()`). `UpdatePlanPixRequest` lê o
código (`App\Support\PixCode`: campos EMV, CRC16 e o valor do campo 54) e recusa código quebrado e Pix com valor diferente do
plano naquele ciclo (`Plan::pixAmountFor()`): já aconteceu de o Pix anual do Essencial (R$ 590) ser colado no mensal de outros
planos. O cartão do plano mostra "com valor errado" para o que foi salvo antes da trava, e o Cobrar compara com o valor do Pix. O administrador gera o Pix
no app do banco e anexa no cartão do plano. Em Assinaturas, **Cobrar** mostra o QR e o copia e cola do plano e do ciclo do
cliente e avisa quando o valor do cliente difere do valor do Pix do plano (preço congelado, desconto). A ação principal é
**Enviar no painel do cliente** (`ChargeService::send()`): vira um comunicado da plataforma só para os donos daquele negócio
(`only_tenant_id` no `recipientsFor()`, nunca vindo do formulário de comunicados), com destaque (abre sozinho), push, o QR do
plano como imagem anexada (copiada do disco `public` para o anexo privado do comunicado) e o código em
`announcements.copy_text`, que a `AnnouncementModal` mostra com o botão "Copiar código Pix". Em Comunicados o administrador
vê se foi lido. A alternativa é o WhatsApp do dono (`owner.whatsapp`), com a mensagem e o copia e cola; a imagem não vai
pelo `wa.me`.

### Pagamento online das mensalidades do Marcaí (Mercado Pago da plataforma)

Com `MARCAI_MERCADOPAGO_TOKEN` no `.env` (`payments.platform.access_token`, conta do dono do projeto, **nunca** de um negócio),
`PlatformPaymentService::enabled()` liga a cobrança pelo gateway e o Pix fixo do plano vira só reserva:

| Peça | Papel |
|---|---|
| `subscription_charges.pay_token` | 40 caracteres, senha do link `/mensalidade/{token}` (domínio central, sem login), criado por `linkFor()` |
| `PlatformPaymentController` | página (`Central/PlatformCharge`, com o mesmo `PixPayment.vue`), `POST …/pix`, `POST …/cartao`, `GET …/situacao` e o aviso `POST /pagamentos/marcai` (fora do CSRF) |
| Pix | `MercadoPagoGateway::create()` (API de Orders), referência `marcai-charge-{id}`, vale 24 h ou até o fim do vencimento; o código fica em `pix_code`/`pix_amount`/`pix_expires_at` e é reaproveitado enquanto vale com o mesmo valor |
| desconto | `amountDue()`: até o fim do dia do vencimento, `MARCAI_EARLY_DISCOUNT_PERCENT` (padrão 5%, teto 50) sobre `amount`; depois, o valor cheio |
| cartão | `preference()` (Checkout Pro, página do Mercado Pago, sem dado de cartão aqui): anual em até `MARCAI_CARD_INSTALLMENTS` (10) parcelas, mensal à vista; boleto fora |
| confirmação | aviso (`type=order` consulta a order, `type=payment` consulta `/v1/payments/{id}`), consulta da página a cada 5 s e `marcai:pagamentos-online` (`syncPending()`) a cada minuto; `settle()` grava `paid_at`, `paid_amount`, `paid_via` (pix ou cartao), `gateway_payment_id` e passa Mês grátis/Inadimplente para Ativa, como o "Marcar como paga" |

**Renovação automática no cartão** (assinaturas do Mercado Pago, `POST /preapproval`): o botão da página chama `startAutoRenew()`, que cria
o plano recorrente com o e-mail do dono, 1 ou 12 meses e o valor já com o desconto de pagamento em dia, começando no vencimento em aberto
(ou na hora, se ele já passou), e grava `subscriptions.auto_renew_id`/`auto_renew_status`. O aviso `subscription_preapproval` atualiza a
situação (`authorized` mostra "Renovação automática ativa" na página e no Cobrar); `subscription_authorized_payment` aprovado quita a
mensalidade em aberto mais antiga (`paid_via` = `recorrente`). Cancelar a assinatura ou mudar preço ou ciclo no cadastro cancela o
recorrente no Mercado Pago (`cancelAutoRenew()`); o dono também cancela pelo próprio Mercado Pago. **O parcelamento é só do anual**; os
juros das parcelas são do Marcaí, e o "parcelamento sem acréscimo" se liga na conta do Mercado Pago, não no código.

Com o gateway ligado, **Cobrar** (comunicado e WhatsApp) leva o **link de pagamento** em vez do Pix fixo (`ChargeService::send()`,
`link_url` "Pagar a assinatura"), e o Financeiro mostra o link na cobrança (`format()['pay_url']`). Com `MARCAI_MERCADOPAGO_WEBHOOK_SECRET`
a assinatura do aviso é conferida. Tudo vai para o log `payments` com o prefixo `platform.`, sem token nem código Pix. `PlatformPaymentTest` cobre.

### A conta

`BillingService::summary()` devolve MRR, comissões, impostos, gateway, custos e lucro. As alíquotas
de imposto (9%) e gateway (3,5%) são **constantes no serviço** e estão marcadas como estimativa na
tela. Ao trocar por valores reais, troque nos dois lugares — serviço e texto da interface.

`CostRecurrence::monthlyFactor()` normaliza tudo para mensal: anual divide por 12, único conta zero
(já foi pago, não é custo recorrente).

### Comissão por faixa de carteira

A comissão **não** é mais um valor congelado na assinatura. `CommissionService` calcula pelo
número de clientes ativos do parceiro, e a faixa vale para a **carteira inteira** — o sexto cliente
aumenta o percentual dos cinco anteriores.

| Faixa | Clientes | Percentual |
|---|---|---|
| Inicial | 1 a 5 | 20% |
| Bronze | 6 a 15 | 25% |
| Prata | 16 a 30 | 30% |
| Ouro | 31+ | 35% |

Quatro regras:

1. **Cliente de demonstração não conta** para a faixa (`Tenant::counted()`), nem assinatura
   cancelada. Senão dava para inflar a faixa cadastrando demonstração.
2. **A comissão incide sobre o que o cliente realmente paga**, já com o desconto de indicação.
   Sobre o preço cheio, um Essencial com 50% de desconto na faixa Ouro deixaria R$ 13,35 antes de
   imposto e infraestrutura — provavelmente prejuízo.
3. **Venda direta (sem parceiro) continua com comissão zero.** É o caminho de dar desconto ao
   cliente em vez de pagar comissão.
4. `subscriptions.commission` continua na tabela como histórico, mas **não é mais lido** para
   calcular. Não volte a somar essa coluna.
   Nem a **exibir**: o Financeiro mostra `commissionFor()` por cliente (zero fora de `billable()`),
   e o cadastro do cliente não tem mais campo de comissão. No lugar, uma prévia calculada com
   `CommissionService::outlookFor()` — a faixa atual do parceiro e a faixa com um cliente a mais,
   porque a venda nova entra na conta quando a assinatura fica ativa. `subscription.counted_partner_id`
   diz se o cliente em edição já está na contagem. O vendedor não vê "Vendido por" e
   `billing.partners` chega para ele só com o próprio parceiro: a carteira dos outros não é dado dele.

### Desconto por indicação

`tenants.referred_by_id` liga quem entrou a quem indicou. `ReferralService` dá **10% por indicação
ativa, até o teto do plano de quem indicou** (`plans.referral_max_percent`: Essencial 20%, Profissional 30%, Negócio 50%,
editável no cadastro do plano; sem plano, `MAX_PERCENT`). Indicação cancelada ou de demonstração não conta.

**Cliente fundador** (`subscriptions.founder`, desde 23/11/2026, caixa no cadastro do cliente, só administrador e só com plano): no
lugar dos 10%, **cada indicação que pagou a primeira mensalidade** (cobrança paga com valor acima de zero de um negócio `counted()`
indicado por ele) vale **uma mensalidade grátis** na próxima cobrança gerada. Quem decide é `ReferralService::nextFreeMonth()`
(indicações ganhas menos as já usadas, `subscription_charges.referral_tenant_id`), e o `SubscriptionChargeService::generate()` tira
um mês (`price`) do valor: no mensal a cobrança fica R$ 0,00 e já nasce paga (`paid_via` = `indicacao`, passa Mês grátis para
Ativa); no anual, um mês sai da anuidade. Cada indicação vale uma vez, mesmo que depois cancele. O Financeiro mostra "grátis por
indicação", e o quadro "Indicações deste cliente" mostra ganhas e usadas. O MRR do mês desconta o mês grátis de quem tem um pendente ou em uso (`ReferralService::founderFree()`, dica "N com mês grátis" no cartão), e a Projeção anual soma esse valor de volta, porque o mês grátis não se repete.

O cadastro de plano **não tem mais comissão**: `plans.commission` fica na tabela com zero, como histórico, e o cartão do
plano mostra a faixa de comissão dos vendedores (20% a 35%) e o teto de indicação.

O `summary()` do Financeiro passou a separar `mrr_gross`, `referral_discounts` e `mrr` líquido —
sem isso o desconto sumia dentro do MRR e o programa parecia de graça.

### Vendedor e aprovação de mudança

`UserRole::Vendedor` + `users.partner_id`. O middleware `sales` libera Clientes e Minhas vendas;
Financeiro, Relatórios e Visão geral continuam só do administrador (403, não redirect).

Três travas que têm teste:

1. **Vendedor só enxerga a própria carteira.** A listagem filtra por `subscription.partner_id`, e
   `guardSellerAccess()` aborta com 403 em editar, alternar e excluir cliente de outro.
2. **O `partner_id` enviado é ignorado.** `syncSubscription()` sobrescreve com o parceiro do
   vendedor logado — senão dava para registrar venda no nome de outro.
3. **Mudar plano depois da venda vira pendência.** O vendedor escolhe o plano na criação e aquilo
   vale na hora; qualquer alteração posterior de plano, preço ou situação cria um
   `SubscriptionChangeRequest` e **nada muda** até o administrador aprovar no Financeiro.

### Administrador entrando no painel do cliente

Botão na lista de clientes (`/admin/tenants`) que leva o **administrador** para o painel de
qualquer cliente. Serve para dar suporte e para a agenda de apresentação, sem criar uma segunda
conta para a mesma pessoa.

Como a sessão é **por host**, um clique no domínio central não autentica no subdomínio. O caminho é:

1. `POST /admin/clientes/{tenant}/entrar` — só administrador (vendedor toma 403). Gera uma URL
   **assinada e relativa**, válida por 60 segundos, com o id do cliente e o do administrador.
2. `GET /painel/entrar` no subdomínio, com `signed:relative` — confere a assinatura, que o id do
   cliente na URL é o do host, e que o administrador existe e está ativo.
3. Autentica como o **dono** do cliente e guarda `impersonator` na sessão daquele host.

Quatro coisas que não podem mudar:

1. **A assinatura é relativa dos dois lados.** Gerada com `absolute: false` e conferida com
   `hasValidSignature(absolute: false)` e `signed:relative`. Misturar os dois faz a validação
   falhar sempre — a URL é montada num host e aberta em outro.
2. **Entrar e sair pedem o link por `axios` e navegam com `window.location`.** Duas armadilhas,
   uma de cada vez: devolver **redirecionamento** para outra origem faz o XHR do Inertia tomar
   CORS; e mandar por **formulário com `_token` da `<meta>`** dá **419**, porque essa tag é
   renderizada no carregamento da página e não acompanha navegação de SPA. O `axios` manda o
   `X-XSRF-TOKEN` lido do cookie, que é sempre o da sessão vigente, e o endpoint responde **JSON
   com a url**. Os testes de backend passavam nos dois bugs — só o navegador pegou.
3. **Entramos como o dono, não como o administrador.** Assim `EnsureTenantUser` continua valendo
   sem exceção, e nenhuma tela do painel precisa saber que é um administrador ali dentro.
4. **A faixa âmbar avisando não é enfeite.** O que for feito ali fica registrado no nome do
   cliente; sem o aviso, é fácil esquecer em qual painel se está. O `impersonator` também vai
   para o log em cada entrada e saída.

### O que o vendedor pode, exatamente

| Pode | Não pode (403, nunca redirect) |
|---|---|
| `/admin/minhas-vendas` — carteira, faixa e progresso | `/admin/financeiro` |
| `/admin/tenants` — listar, **criar** e editar os próprios | `/admin/relatorios` |
| `/admin/minha-conta` — trocar a própria senha | `/admin/dashboard` |

**Inativar e excluir cliente não são ações dele.** As duas viram
`SubscriptionChangeRequest` (`tenant_active` e `tenant_removal`) e **nada acontece** até o
administrador aprovar no Financeiro — mesmo caminho da troca de plano. `approve()` decide pelo
campo presente: `tenant_removal` apaga o cliente, `tenant_active` alterna a situação, e qualquer
outro campo cai no ramo da assinatura.

**A edição do cliente não é atalho para isso.** `PUT /admin/tenants/{id}` é o mesmo do administrador, então o `update()` descarta
`active`, `is_demo` e `referred_by_id` quando quem salva é vendedor, e o `store()` força `is_demo` falso. Sem isso o vendedor
reativava cliente inativado por falta de pagamento, marcava cliente como demonstração (some do faturamento: `counted()` deixa de
gerar mensalidade) ou inventava indicação. O `TenantForm.vue` esconde os três para ele. `SellerTenantRequestTest` trava o caso.

> **`/admin/minha-conta` já esteve no grupo `admin`** enquanto o menu do vendedor apontava para
> ela: 403 sem nem poder trocar a senha. Rota nova que o vendedor enxerga no menu vai no grupo
> `sales`, nunca no `admin`.

> **Prop que o controller manda como `null` precisa de `default: null`, não `default: () => ({})`.**
> Em Vue o `default` só vale para `undefined`; com `null` explícito ele não entra, e
> `metrics[tab.key]` derrubou a tela inteira de Clientes para o vendedor — página preta, sem nada
> no console do servidor, porque a rota respondia 200 e a quebra era no navegador. Teste de
> backend não pega isso: abra a tela com o papel em questão.

> **O login central recusava quem não fosse administrador.** Vendedor não conseguia nem entrar, e
> os testes não pegaram porque usavam `actingAs()`, que pula a porta. Teste de papel novo precisa
> fazer `POST /login` de verdade pelo menos uma vez.

### Limites de plano

O plano não é só preço: `plans.max_professionals` e `plans.max_locations` limitam o que o cliente
pode cadastrar (`null` = ilimitado). O `max_professionals` ("pessoas" na tela do plano) conta
**pessoas, não logins**: profissionais cadastrados **mais** logins da Equipe sem profissional
(recepção). O login de um profissional usa a vaga dele e não ocupa outra. Quem decide é o
`PlanLimitService`:

```php
$limits->canAddProfessional($tenant);   // respeita o limite do plano vigente
$limits->quota($tenant);                // used / limit / remaining, para exibir na tela
```

Três regras que já custaram bug:

1. **A validação mora no Form Request**, em `withValidator()` de `StoreProfessionalRequest`,
   `StoreLocationRequest` e `StoreTeamMemberRequest` — não no controller nem no service. Assim a mensagem cai no campo `name`
   e aparece como erro normal de formulário.
2. **`Update*Request` passa o próprio id** (`$ignoreId`), senão editar um registro existente conta
   como se fosse mais um e trava no limite.
3. **Cliente sem assinatura ativa não tem limite.** É o caso do piloto e da migração; bloquear ali
   quebraria a base antiga. Se isso mudar, mude em `PlanLimitService`, em um lugar só.

## Pagamento e cobrança

Confirmar pagamento é **manual e independente do status**. `appointments` ganhou três colunas:

| Coluna | Papel |
|---|---|
| `paid_at` | nulo = em aberto. É o campo que define "pago", não o status |
| `payment_method` | `PaymentMethod` (Pix, Dinheiro, Cartão, Transferência, Outro) |
| `charged_at` | quando a cobrança foi **enviada**, não quando foi paga |

`charged_at` e `paid_at` são coisas diferentes de propósito: mandar a cobrança não liquida o pedido.
Misturar os dois faria o pedido sumir da lista antes de o dinheiro entrar.

### O que conta como "a receber"

`PaymentService::pending()` filtra `status = Concluido` **e** `paid_at` nulo. Pedido pendente ou
cancelado não entra: só se cobra o que já foi entregue.

### O alerta periódico

`payments:alert` roda uma vez por dia (19h) e, por tenant, dispara `PaymentPending` quando existe
pedido concluído há mais de `tenants.payment_alert_hours` sem pagamento. O evento vai para o canal
privado do tenant (toast + recarga da tela) e para o `SendPaymentAlertPush` (push com o app fechado).

Três detalhes:

1. **A contagem usa `updated_at`**, não `scheduled_date`. O relógio começa quando o pedido foi
   marcado como concluído, que é quando a cobrança passa a fazer sentido.
2. **`payment_alerts_enabled` desliga por tenant.** Quem recebe tudo à vista não precisa disso.
3. **O aviso é para o dono, nunca para o cliente.** A cobrança sai pelo `wa.me`, com o dedo dele —
   mesma regra do lembrete e do cancelamento.
