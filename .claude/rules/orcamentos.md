---
paths:
  - "**/*Quote*"
  - "**/*Deposit*"
---

## Orçamentos (serviço por orçamento)

Para trabalho que muda de tamanho e de valor (tatuagem): o serviço ganha `services.quote_form` (`QuoteForm`: Geral, Tatuagem;
nulo = agenda direto). Na página pública, tocar nele abre `/orcamento?servico=` em vez da agenda, e `POST /agendar` com esse
serviço é recusado em `AppointmentService::book()` (erro em `service_id`). O "o de sempre" também ignora serviço por orçamento.

| Peça | Papel |
|---|---|
| `quote_requests` | o pedido: `code` (16 caracteres, é a senha do link público), `QuoteStatus`, descrição, `details` (respostas do formulário), dias preferidos, e a resposta: `price`, `duration_minutes`, `sessions`, `reply`, `valid_until` (30 dias) |
| `quote_attachments` | arquivos no disco **`local`** (privado), `QuoteAttachmentKind` (Referência, Comprovante do sinal, Rascunho) |
| `appointments.quote_request_id` | a sessão marcada pelo orçamento |
| `QuoteService` | criar, responder, recusar, agenda do orçamento, marcar, formatar (painel e público) |
| `QuoteAlert` / `SendQuoteAlertPush` | aviso ao dono (`.quote.alert` no canal do tenant + push `sendToOwners`) |

- **A agenda do orçamento é o motor de sempre.** `sessionService()` devolve um **clone** do serviço com `slots` =
  duração ÷ intervalo e `price` = valor ÷ sessões, sem gravar; `slotsForService()`/`calendar()` e o `book()` recebem esse clone.
  `book($tenant, $data, $quote)` passa pelo mesmo lock e pela mesma checagem, sem promoção nem clube, e grava `quote_request_id`.
- Pode marcar enquanto `bookable()`: respondido ou agendado, com sessões sobrando (`remainingSessions()`, contando só
  agendamentos `blocking()`) e dentro da validade (vencido só se nenhuma sessão foi marcada).
- **Público** (`PublicSite\QuoteController`): `/orcamento` (formulário), `/orcamento/{code}` (acompanhar, ver o valor e escolher o
  horário), `/disponibilidade`, `/agendar`, `/comprovante`, `/rascunho/aprovar`, `/rascunho/ajuste` e `/fotos/{id}`. `throttle:quote-request` (5 por hora e 15 por dia por IP, por negócio),
  campo armadilha `website`, fotos JPG, PNG ou WEBP (nunca SVG), até 4 de 6 MB. As fotos saem com `nosniff`.
- **Painel** (`Panel\QuoteController`, grupo `tenant.owner`): `/painel/orcamentos`, com abas por etapa, responder, recusar e
  "Avisar no WhatsApp" (`whatsappLink()`, com o link do pedido). O item "Orçamentos" do menu só aparece com `tenant.has_quotes`
  (há serviço por orçamento), então não muda a contagem de links do teste de fumaça.
- **Sinal (opcional por orçamento).** O dono cadastra chave Pix, nome e prazo em "Pix e sinal" (`tenants.pix_key`, `pix_name`,
  `quote_deposit_hours`, um de `QuoteService::DEPOSIT_HOURS`) e, ao responder, informa `quote_requests.deposit` (exige chave Pix e
  não passa do valor de uma sessão). Marcar o horário com sinal pendente cria o agendamento **Pendente** e leva o pedido para
  `AguardandoSinal`, com `deposit_due_at` = agora + prazo (ou o início da sessão, se vier antes). A pessoa envia o comprovante
  (`POST /orcamento/{code}/comprovante`, imagem ou PDF, um só: o novo apaga o anterior) → `ConferirComprovante` + `QuoteAlert`.
  O dono confere no banco e clica **Confirmar sinal** (agendamento vira Confirmado, `appointments.deposit_paid` recebe o sinal,
  pedido vai para `Agendado`) ou **Não recebi** (volta a `AguardandoSinal`, `deposit_refused_at`, com pelo menos
  `REFUSED_GRACE_HOURS` de prazo). `marcai:orcamentos-sinal` (a cada 5 min) cancela o agendamento de quem passou do prazo **sem
  comprovante**, devolve o pedido para Respondido e avisa o dono; com comprovante enviado o horário espera a conferência.
  O Marcaí nunca confirma pagamento sozinho. Sessões seguintes só são marcadas depois do sinal (`bookable()`).
- **Para onde vai o sinal** (`QuoteService::depositRoute()`), decidido pelo profissional do orçamento:
  | Situação | Rota | Como confirma |
  |---|---|---|
  | profissional com `deposit_to_self` e `pix_key` ("Receber o sinal na própria chave Pix", no cadastro dele) | `professional`: a chave e o nome dele | comprovante, conferido pelo dono, como sempre |
  | senão, negócio com a conta do Mercado Pago conectada (*Pix pelo site*) | `automatic`: Pix gerado na página (`/orcamento/{code}/sinal/pix`), order `quote-{id}` | sozinho: `OnlinePaymentService::applyToQuote()` chama `confirmDeposit($quote, null)` (`deposit_confirmed_by_id` nulo = automático) e o dono recebe `PixReceived` |
  | senão | `studio`: `tenants.pix_key`, como antes | comprovante |
  O próprio tatuador (funcionário ligado ao profissional) mantém a chave e o nome do titular em **Minha conta**
  (`PUT /painel/minha-conta/pix`, `UpdateDepositPixRequest`, seção só quando o negócio tem serviço por orçamento); **ligar ou desligar**
  o `deposit_to_self` continua sendo do dono, no cadastro do profissional, e com ele ligado a chave não pode ficar em branco.
  Responder com sinal só exige a chave do estúdio quando a rota é `studio`. O prazo continua o `deposit_due_at`, e o Pix vale até ele;
  `expireDeposits()` confere o Pix antes de liberar, e liberar cancela a order no Mercado Pago (o cancelamento do agendamento passa por
  `AppointmentService::update()`). O pagamento fica em `online_payments.quote_request_id`, com o `appointment_id` da primeira sessão.
- **Rascunho (opcional por orçamento, `needs_draft`; vem marcado quando o formulário é de Tatuagem).** Depois do sinal confirmado
  (ou do horário marcado, sem sinal) o pedido vai para `FazerRascunho` (`stageAfterDeposit()`). O dono anexa até 4 imagens
  (`QuoteAttachmentKind::Rascunho`, `POST /painel/orcamentos/{id}/rascunho`, o envio novo apaga o anterior) e um recado →
  `RascunhoEnviado`, e avisa pelo WhatsApp. Na página do pedido a pessoa **aprova** (→ `Agendado`, `draft_approved_at`) ou **pede
  ajuste** com texto (→ `FazerRascunho`, `draft_feedback`), e o dono recebe `QuoteAlert` nos dois casos. "Seguir sem rascunho"
  desliga `needs_draft` e vai para `Agendado`. Nas etapas do rascunho a pessoa ainda pode marcar as sessões seguintes
  (`QuoteStatus::scheduled()`), e o rascunho só aparece na página pública quando foi enviado ou aprovado.
- **Limite das ações públicas do pedido** (marcar, comprovante, aprovar, ajuste): limitador nomeado `quote-action`, por rota, código e
  IP. Nenhuma rota usa `throttle:N,M` numérico (ver *Limites contra abuso*).
- **Sinal e A receber:** `deposit_paid` **não** entra em `DUE_SQL`/`amountDue()` (o faturamento do atendimento concluído é o
  preço inteiro, sinal incluído). O que falta cobrar é `Appointment::CHARGE_SQL`/`amountToCharge()`, usado em `PaymentService`,
  `PaymentAlertService`, `PaymentController` e na mensagem de cobrança. Ao somar "a cobrar", use esses; ao somar receita, `DUE_SQL`.
- **LGPD:** `CustomerService::anonymizeHistory()` troca nome, telefone e descrição do pedido e **apaga as fotos** (e o comprovante). Na auditoria,
  descrição, respostas e recado do pedido são dado pessoal (`AuditRules::PERSONAL_BY_MODEL`).

### Orçamento no modo de pedidos (bolo personalizado)

Produto também pode pedir orçamento: `QuoteForm::Bolo` (data da festa, ocasião e quantas pessoas) e `Geral` valem nos dois modos
(`QuoteForm::options($tenant->sellsProducts())`, `forOrders()`/`forServices()`); `Tatuagem` é só de serviços e `ServiceService`
grava nulo se vier num produto. Pergunta com `'type' => 'date'` é guardada em `Y-m-d` (`details()`) e mostrada em `d/m/Y`, e
`detailLines()` segue a ordem das perguntas.

| Onde | Como fica em modo produtos |
|---|---|
| catálogo (`Order.vue`) | o produto com `requires_quote` não tem +/−: mostra "Valor por orçamento" e **Pedir orçamento** (`/orcamento?servico=`); `OrderService::resolveItems()` ignora produto com `quote_form`, e o pedido pelo painel nem lista |
| pedido de orçamento | o mesmo `/orcamento`, sem "Dias que você prefere" (`isOrder`), com o campo de data |
| resposta do dono | só valor, sinal e recado: `respond()` grava `sessions = 1` e a duração de um bloco; `RespondQuoteRequest` só exige duração e sessões em modo serviços |
| escolher o dia | `calendar()`/`slots()` caem em `windowsForOrders()` (janelas com o limite de pedidos); depois da janela a pessoa escolhe **Vou retirar** ou **Entrega** com endereço (`BookQuoteRequest`) |
| gravar | `book()` passa pelo `AppointmentService::book()` de sempre e depois grava `fulfillment`, `delivery_address` e `delivery_fee` (`deliveryFor()`), somando a taxa ao `price`; entrega sem `usesDelivery()` ou sem endereço é recusada |
| textos | página pública, passos, WhatsApp e painel falam de "encomenda" e do nome do negócio em vez de "sessão" e "estúdio"; o rascunho vira "esboço" |

O menu "Orçamentos" (`tenant.has_quotes`) aparece nos dois modos. `QuoteOrderTest` cobre o fluxo.

