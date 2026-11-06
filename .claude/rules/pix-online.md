---
paths:
  - "**/*OnlinePayment*"
  - "**/Gateways/**"
  - "**/*PixGateway*"
  - "**/*PaymentGateway*"
  - "**/*PixReceived*"
  - "config/payments.php"
  - "**/PixPayment.vue"
  - "**/ClubCharge.vue"
  - "**/*Quote*"
  - "**/*Deposit*"
  - "resources/js/Pages/PublicSite/Confirmation.vue"
---

## Pix pelo site (pagamento online)

**Ligado para todos**: `ONLINE_PAYMENTS=false` (`config('payments.online')`) esconde a aba, as rotas do painel dão 404 e o site
não muda nada. Ligado, **todo negócio** vê a aba e escolhe se usa: quem libera é a própria conexão da conta do Mercado Pago, nunca uma
lista no `.env` (`ONLINE_PAYMENTS_TENANTS` existiu e saiu em 15/10/2026, a pedido do dono do projeto). Quem decide é
`OnlinePaymentService::availableFor($tenant)`.

O dinheiro **nunca passa pelo Marcaí**: o negócio conecta a conta dele (Configurações → Pagamento online, `Panel\OnlinePaymentController`)
colando o Access Token de produção, que fica em `tenants.payment_credentials` com cast `encrypted:array`, fora do `$fillable`, no
`$hidden` e em `AuditRules::SECRET`. O gateway desconta a taxa dele na conta do negócio; o cliente final paga o preço normal, e o
Marcaí não fica com nada. A tela mostra a taxa e o líquido de cada Pix (`fee_details` e `net_received_amount` do Mercado Pago).

| Peça | Papel |
|---|---|
| `App\Contracts\PixGateway` + `Gateways\MercadoPagoGateway` | conferir a conta (`/users/me`), criar o Pix pela **API de Orders** (`POST /v1/orders`, `X-Idempotency-Key`), consultar (`GET /v1/orders/{id}`), cancelar (`POST /v1/orders/{id}/cancel`), validar a assinatura do aviso |
| `online_payments` | um Pix gerado: agendamento **ou** mensalidade do clube, status (`OnlinePaymentStatus`), valor, taxa, líquido, copia e cola, validade |
| `OnlinePaymentService` | regras, valor, segurar horário, gerar, conferir, aplicar o pagamento, liberar o que venceu |
| `marcai:pagamentos-online` | a cada minuto: confere Pix em aberto (caso o aviso não chegue) e libera horário não pago |
| `PixPayment.vue` | bloco do Pix na confirmação e na página da mensalidade: QR (SVG nosso, `App\Support\QrCode`), copia e cola, contagem, consulta a cada 5 s |

Regras (`tenants.online_payment_mode`, `OnlinePaymentMode`): **Não pedir**, **Oferecer** ("Pagar agora no Pix" ou "Pagar no local")
e **Exigir** (valor inteiro ou sinal em `online_payment_deposit_percent`). No Exigir, `BookingController` chama `holdIfRequired()`
depois do `book()`/`place()`: o agendamento nasce Pendente como sempre, com `appointments.payment_due_at` = agora + prazo
(`online_payment_hold_minutes`, ou o início, se vier antes). Passou o prazo + 2 min (`GRACE_MINUTES`) sem pagamento: confere o
Pix uma última vez e cancela, liberando o horário.

- **Só vale para o que veio do site** (`channel = Site`), nunca para sessão de orçamento (tem o sinal próprio) nem para o painel.
- **O valor é `amountToCharge()`**: o que o clube cobre não entra. Coberto inteiro, não há Pix nem prazo.
- **Nunca confie no aviso**: `POST /pagamentos/notificacao` (fora do CSRF) só serve de gatilho; o pagamento é consultado na API
  com o token do negócio do host. Com `webhook_secret`, a assinatura `x-signature` é conferida antes.
- Pagamento aplicado (`markPaid()`, com `lockForUpdate`): cobriu tudo → `paid_at` + Pix; menos → soma em `deposit_paid`; Pendente
  vira Confirmado. Pix que chega de agendamento já cancelado fica registrado e o detalhe avisa o dono para devolver pelo app do
  gateway: **o Marcaí nunca devolve dinheiro sozinho**.
- **Mensalidade do clube**: `club_charges.pay_token` (32 caracteres, criado quando o link é montado) abre `/clube/mensalidade/{token}`,
  e a mensagem de cobrança do WhatsApp leva o link quando o negócio está conectado.
- **API de Orders, não a de Payments** (que o Mercado Pago marca como "será descontinuada"). Três diferenças que moldaram o código:
  o Pix vale **no mínimo 30 minutos** (`MIN_EXPIRATION_MINUTES`), então prazo menor no Exigir é cumprido do nosso lado, e ao liberar o
  horário (`expireHolds()`) ou cancelar o agendamento no painel (`AppointmentService::update()` → `cancelOpen()`) a order é
  **cancelada no Mercado Pago**, para ninguém pagar depois; **não há endereço de aviso por cobrança**: o dono configura o webhook
  (evento *Order*) na aplicação dele, e sem isso a confirmação consulta a cada 5 s e o comando a cada minuto; **a order não traz a
  taxa**: ela vem, quando dá, de `GET /v1/payments/{reference_id}` (`fee()`), e sem ela a tela mostra só o valor. O líquido é sempre
  o valor **do Pix** menos a taxa.
- **Conferir a conta tolera token sem permissão de perfil**: se `/users/me` recusar, `account()` tenta `/v1/payment_methods`; só
  recusa o token quando os dois recusam, e o log guarda os dois status (nunca o token). Token `TEST-` é recusado com a frase certa.
- **Log de tudo, no canal `payments`** (`storage/logs/payments-AAAA-MM-DD.log`, 90 dias): toda chamada ao Mercado Pago passa por
  `MercadoPagoGateway::call()`, que registra método, caminho, status, tempo, id da order e o `x-request-id`, e na recusa o corpo de
  erro deles (`mercadopago.refused`); o serviço registra cada decisão (`account.connected`, `payment.created`, `notification.received`,
  `payment.paid`, `appointment.settled`, `hold.released`, `payment.cancelled`…). **Nunca o token nem o copia e cola.** A regra vale para
  toda integração nova: foi a falta desse log que fez a referência `appointment:123` (o Mercado Pago só aceita letras, números e
  traço) custar uma rodada de adivinhação.
- **Passo a passo na própria tela** (`OnlinePaymentSettings.vue`, 6 passos com ✓ pelo estado real) e **Testar a conexão**
  (`testConnection()`): gera uma order de R$ 1,00 e cancela na hora; grava `tenants.payment_tested_at`, que zera ao conectar ou
  desconectar.
- `GET /pagamentos/notificacao` responde um texto explicando que o endereço é do Mercado Pago: o dono abre o link para conferir e,
  sem isso, via um erro 405.
- **O dono é avisado de cada Pix** (`PixReceived`, `.pix.received` no canal do tenant, só para quem não é funcionário, e push
  `sendToOwners` pelo `SendPixReceivedPush`), com quem pagou, o valor e o líquido. Sai **depois** da transação do `markPaid()` e só
  na primeira vez que o pagamento vira Pago, então consultas repetidas não repetem o aviso; falhar aqui nunca desfaz o pagamento.

## Sinal por Pix manual (sem Mercado Pago)

Desde 06/11/2026, para quem só agenda com sinal e não usa o Mercado Pago: `DepositService`, Configurações → Agendamento → **Sinal por Pix
para reservar** (`PUT /painel/configuracoes/sinal`, `UpdateDepositSettingsRequest`). É o fluxo do sinal do orçamento levado ao agendamento
comum: a cliente vê a chave e manda o comprovante, e **quem confirma é o dono**. O Marcaí nunca confirma pagamento sozinho.

| Peça | Regra |
|---|---|
| liga quando | `tenants.manual_deposit_enabled`, `pix_key` preenchida (a mesma do orçamento), porcentagem (`manual_deposit_percent`) ou valor fixo (`manual_deposit_fixed`), e o Pix pelo site em **Não pedir**: com o Mercado Pago ligado, o Pix automático vale no lugar (`active()`) |
| pede | `holdIfRequired()` no `BookingController::store()`/`storeOrder()`, depois do Pix automático: só canal Site, sem orçamento, Pendente e sem `payment_due_at`. Grava `appointments.deposit_requested` (sobre `amountToCharge()`, então o clube não entra; fixo nunca passa do valor) e `deposit_due_at` = agora + `manual_deposit_hours` (`HOURS`: 1, 2, 6, 12, 24) ou o início, se vier antes |
| comprovante | `POST /agendamento/{code}/comprovante` (`throttle:deposit-receipt`, foto ou PDF até 6 MB), disco **`local`** em `deposits/{tenant}/{agendamento}/`, o novo apaga o anterior; `QuoteAlert` avisa o dono (socket + push) com link `/painel/agendamentos?search={código}&abrir={id}`, que abre o detalhe |
| conferir | no detalhe (`AppointmentDetails.vue`, só o dono): **Ver comprovante** (`GET …/sinal/comprovante`, `nosniff`, `private`), **Confirmar sinal** (Confirmado + `deposit_paid`) e **Não recebi** (`deposit_refused_at`, pelo menos `REFUSED_GRACE_HOURS` de prazo) |
| prazo | `marcai:orcamentos-sinal` (a cada 5 min) também chama `expire()`: cancela quem passou do `deposit_due_at` **sem comprovante** e avisa o dono; com comprovante, espera a conferência |

**Coluna própria, não `payment_due_at`**: o `expireHolds()` do Pix automático cancela todo agendamento com `payment_due_at` vencido, e
cancelaria quem já mandou o comprovante. Estados (`state()`): `waiting`, `sent`, `refused`, `confirmed`, `expired`; a confirmação pública
(`deposit`) e o detalhe do painel (`deposit`) usam o mesmo. LGPD: `CustomerService::anonymizeHistory()` apaga o comprovante. `ManualDepositTest`
cobre.

