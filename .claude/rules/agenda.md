---
paths:
  - "**/*Availability*"
  - "**/*Appointment*"
  - "**/*Recurrence*"
  - "**/*ScheduleBlock*"
  - "**/*Professional*"
  - "**/*Location*"
  - "**/*ServiceArea*"
  - "**/ServiceService.php"
  - "**/ServiceController.php"
  - "**/Service.php"
  - "**/*Booking*"
  - "**/*ClassCapacity*"
  - "**/*HomeService*"
  - "resources/js/Pages/Panel/Dashboard.vue"
  - "resources/js/Pages/Panel/Services/**"
  - "resources/js/Pages/PublicSite/**"
---

## Motor de disponibilidade

`AvailabilityService` é o coração do sistema. Ao mexer nele, respeite:

1. Um dia pode ter **vários períodos** (`business_hours` com mais de um registro por `weekday`)
2. Os blocos são fatiados de `opens_at` até `closes_at` de `slot_interval_minutes` em
   `slot_interval_minutes`, descartando o que não couber antes do fechamento
3. Um serviço de N blocos só é oferecido se os N blocos seguintes estiverem livres **dentro do mesmo
   período** — um combo nunca pode atravessar o intervalo de almoço
4. Agendamentos cancelados não bloqueiam horário
5. Quando o cliente usa unidades, a ocupação é contada **por unidade** (ver *Unidades*)

### Contrato de invalidação de cache

A grade do dia fica no Valkey sob `tenant:{id}:v{versão}:day2:{data}` (o `day2` veio com as turmas, que mudaram o formato da grade). **Sempre que criar um método
que altere horários, serviços ou configurações de um cliente, invalide o cache** — senão a página
pública continua oferecendo horário errado por até 5 minutos:

| Mudou | Chame |
|---|---|
| Horário de funcionamento, serviço, intervalo, fuso, antecedência | `AvailabilityService::bumpVersion($tenant)` |
| Um agendamento específico | `AvailabilityService::forgetDate($tenant, $date)` |

`bumpVersion()` derruba o cache inteiro do cliente; `forgetDate()` derruba só um dia.

### Concorrência

`AppointmentService::book()` roda dentro de `Cache::lock("tenant:{id}:booking:{data}")` e
**reconfere a disponibilidade dentro do lock**. Qualquer caminho novo de criação de agendamento
precisa passar por esse método — não crie `Appointment` direto.

## Unidades (locais de atendimento)

`Location` é onde o atendimento acontece — unidade, parque, domicílio. O recurso é **opcional por
cliente**, ligado em `tenants.locations_enabled`.

### Estados possíveis

| `locations_enabled` | Locais ativos | Comportamento |
|---|---|---|
| `false` | qualquer | nada de unidade: `locations` vai vazio para o front e `location_id` é ignorado |
| `true` | 0 | igual ao desligado; a tela de Configurações avisa para cadastrar um local |
| `true` | 1 | unidade pré-selecionada, sem passo no wizard |
| `true` | 2+ | **unidade é o passo 1** do wizard, antes do serviço, e `location_id` fica obrigatório |

A obrigatoriedade é validada em `StoreAppointmentRequest::withValidator()`, que só age quando
`tenant->usesLocations()`. `AppointmentService::book()` recarrega o local filtrando por `tenant_id`,
então unidade de outro cliente nunca entra.

### Cada unidade tem a própria agenda

Reservar 14:00 na Unidade Centro **não** ocupa 14:00 na Unidade Pinheiros. Isso vive no
`AvailabilityService`: `buildDayGrid()` devolve dois mapas de ocupação e quem consulta escolhe:

| Chave | Quando é usada |
|---|---|
| `taken_all` | sem unidade no contexto (cliente com o recurso desligado) |
| `taken_by_location[id]` | quando uma unidade é passada |

**Mantenha os dois.** Se você trocar por um mapa só, ou as unidades voltam a se bloquear, ou um
cliente sem unidades para de ver conflito nenhum. O cache continua sendo **uma entrada por
tenant+dia** — a separação está no conteúdo, não na chave, então `forgetDate()` segue valendo.

No painel, a agenda do dia sempre mostra **uma unidade por vez** (seletor no topo). Sem o filtro,
dois agendamentos de 14:00 em unidades diferentes colidiriam na mesma linha da grade e um sumiria.

### O que ainda é compartilhado entre unidades

Horário de funcionamento (`business_hours`) e serviços são do cliente, não da unidade. Para
unidades com expediente ou catálogo próprios, as duas tabelas precisariam de `location_id`.

Se o cliente também usa profissionais, quem manda na disponibilidade é o profissional — ver
*Profissionais (agenda por pessoa)*.

## Profissionais (agenda por pessoa)

Opcional por cliente, em `tenants.professionals_enabled`. Uma barbearia com cinco barbeiros liga
isso e cada um passa a ter a própria agenda.

### A regra do grão mais fino

`AvailabilityService` guarda **três** mapas de ocupação no mesmo cache de dia:

| Mapa | Usado quando |
|---|---|
| `taken_by_professional[id]` | há profissional no contexto — vence sobre os outros |
| `taken_by_location[id]` | há unidade e não há profissional |
| `taken_all` | nem um nem outro |

Ou seja: **o grão mais fino habilitado ganha**. Profissional é mais fino que unidade porque uma
pessoa só atende uma pessoa por vez, mesmo que a unidade tenha várias cadeiras.

Continua sendo **uma entrada de cache por tenant+dia** — os três mapas viajam juntos, então
`forgetDate()` não muda.

### Ordem do wizard público

Unidade → Profissional → Serviço → Data → Horário → Dados. Cada passo só aparece se estiver
habilitado **e** houver mais de uma opção; com exatamente uma, ela é pré-selecionada e o passo some.

Profissional atende em **N unidades**, pelo pivot `location_professional`. A regra é uma só:
**lista vazia = atende em todas**. O scope `atLocation()` resolve isso — numa unidade aparecem os
profissionais ligados a ela mais os que não têm nenhuma ligação.

Não existe mais `professionals.location_id`; quem grava é `ProfessionalService`, via
`locations()->sync()`, e ele filtra os ids por `Location::query()` (com o escopo de tenant) antes de
sincronizar. O formulário manda `location_ids`, e o Form Request valida cada id com
`Rule::exists('locations')->where('tenant_id', ...)` — sem isso dá para ligar um profissional a uma
unidade de outro cliente pelo payload.

### Serviço por profissional

Além das unidades, o profissional tem um catálogo próprio pelo pivot `professional_service` —
a manicure do salão não aparece como opção para corte masculino. **A convenção é a mesma das
unidades: lista vazia = oferece tudo.** Quem não marcar nada continua oferecendo o catálogo
inteiro, então cliente antigo não sente diferença.

As duas perguntas **não** são simétricas, e é o erro fácil de cometer:

| Pergunta | Scope | Regra |
|---|---|---|
| Quem faz o serviço X? | `Professional::forService($id)` | ligados a X **mais** os de lista vazia |
| O que o profissional P faz? | `Service::forProfessional($id)` | se P tem lista, só ela; se não tem, **tudo** |

O segundo **não** pode ser `whereHas(...)->orWhereDoesntHave('professionals')`: isso devolveria
"os serviços de P mais os serviços que ninguém oferece", que é outra pergunta. Por isso ele
primeiro checa se P tem alguma linha no pivot e só então filtra.

No assistente público o filtro é **no front**, como já era o de unidades: `service_ids` viaja no
payload de cada profissional e `visibleServices` corta a lista. A ordem continua
Profissional → Serviço.

`service_ids` sai de `$data` antes do `create()`/`update()` (`pullServiceIds()`), e no `update()`
o `sync()` só roda quando a chave veio na request — mesma regra das unidades.

### Sem preferência (qualquer profissional)

Desde 05/11/2026 quem agenda pode escolher **Sem preferência** no passo Profissional (`data-any-professional`). Aparece quando
`Tenant::allowsAnyProfessional()` (`professionals_enabled` + `any_professional_enabled`, que nasce ligado e o dono desliga em
Configurações → Agendamento) e há 2+ profissionais na unidade (`anyProfessional` na página pública).

| Peça | Regra |
|---|---|
| vagas | `AvailabilityService::slotsForAnyProfessional()`: horário livre se **algum** profissional elegível (`eligibleProfessionals()`: ativo, na unidade, faz o serviço) está livre; turma soma vagas e inscritos. `/disponibilidade?professional=any` e `calendar(..., anyProfessional: true)` |
| quem atende | decidido **dentro do lock** do `book()` por `ProfessionalAssigner::pick()`, entre os livres naquela hora (`freeProfessionals()`); ninguém livre recusa como horário ocupado |
| regra | `tenants.any_professional_rule` (`AnyProfessionalRule`): **Quem tem menos no dia** (padrão, conta não cancelados do dia), **Ordem de exibição** (`sort_order`) ou **Revezamento** (o próximo depois do último `auto_assigned` do negócio). Empate segue a ordem de exibição |
| marca | `appointments.auto_assigned`; o detalhe no painel mostra "Escolhido pela agenda" |
| validação | `any_professional` no `StoreAppointmentRequest`; com a opção desligada, erro em `professional_id` |
| tela | a lista de serviços vira a soma do que a equipe faz; o passo Seus dados diz "Com quem estiver livre nesse horário" e o nome sai na confirmação |

**No painel**, "Sem profissional definido" virou **"Qualquer profissional"** e vale sempre (a opção do dono é só do site): a
disponibilidade sem profissional junta a equipe, e o `RecurrenceService` escolhe por data pela mesma regra, **mantendo a pessoa da
primeira data** enquanto ela estiver livre. Antes, agendamento sem profissional não ocupava a agenda de ninguém e permitia duas
pessoas no mesmo horário. Remarcar, trocar horário, "o de sempre" e o horário fixo já partem de um atendimento com profissional
(o horário fixo sem profissional também passa a ganhar um). `AnyProfessionalTest` cobre.

### Armadilhas

`location_ids` sai de `$data` **antes** do `create()`/`update()` (`pullLocationIds()`), senão o
Eloquent tenta gravar um array numa coluna que não existe. E no `update()`, `sync()` só roda quando
a chave veio na request — assim um update parcial não apaga as unidades sem querer.

`professional_id` e `location_id` **precisam estar em `rules()`** do `StoreAppointmentRequest`.
Se ficarem só no `withValidator()`, o `validated()` descarta e todo mundo cai na mesma agenda — o
teste `ProfessionalTest::test_each_professional_keeps_its_own_agenda` existe por causa disso.

### Turmas (várias pessoas no mesmo horário)

`services.capacity` (nulo = uma pessoa por vez) transforma o serviço em **turma**: crossfit, funcional, aula em grupo de beach tennis.
`Service::classCapacity()` só vale acima de 1 e **nunca** para serviço por orçamento ou a domicílio (`ServiceService::normalizeSlots()`
também grava nulo nesses casos). Quem decide é o motor, sem caminho novo de criação: `book()`, recorrência, remarcação e orçamento
continuam passando pelo `isSlotAvailable()`.

- Os mapas `taken_*` guardam, por slot, **quem ocupa**: `a{id}` para atendimento individual e `c{serviço}@{início}` para a turma, cada
  um com os ids dos agendamentos. Um horário serve para a turma S às T se no escopo (profissional, unidade ou tudo) só houver
  `cS@T` nos slots dela e menos alunos que as vagas; para qualquer outro serviço, só se não houver ninguém. Ou seja, a turma ocupa quem
  dá a aula, e duas turmas que se sobrepõem em horários diferentes se bloqueiam.
- `$ignore` do motor é uma lista de **ids de agendamento** (antes eram slots): tirar o id de um aluno não libera os outros da turma.
- A resposta de `slotsForService()` ganha `capacity`, `enrolled` e `remaining` nos serviços de turma; cheia, o motivo é "Turma lotada".
- O mesmo telefone não pega duas vagas na mesma turma (`AppointmentService::alreadyInClass()`, pelo `Phone::normalize`).
- Agenda do dia: `rows[].classes` (serviço, quem dá a aula, inscritos e vagas) e `in_class` em cada atendimento; a linha mostra
  "Turma X 9/12" e os alunos ficam recolhidos em "Ver 9 pessoas", sem esconder atendimento individual do mesmo horário.
- Página pública: "Turma de até N pessoas" no catálogo e "N vagas"/"Lotada" em cada horário. `ClassCapacityTest` cobre as regras.

## Até quando a agenda abre (janela móvel ou um mês de cada vez)

`tenants.booking_window` (`BookingWindow`, desde 05/11/2026), em Configurações → Agendamento → "Como a agenda abre para os clientes":

| Modo | Regra |
|---|---|
| `Movel` (padrão) | "Agendar com até X dias" (`max_advance_days`): de hoje até hoje + X − 1 |
| `Mensal` | o mês seguinte abre no `release_day` (1 a 28) às `release_time`. Antes disso só o mês corrente; depois, até o fim do mês seguinte |
| `release_confirmation` | o mês só abre quando o dono toca **Abrir {mês} agora** (`POST /painel/configuracoes/abrir-agenda`, grava `released_month`). O botão também serve para abrir antes do dia |

Quem calcula é `App\Support\BookingRelease::for($tenant)` (fuso do negócio): `lastOpen` (último dia aberto), `showUntil` (o calendário
mostra também o mês fechado, apagado, com `closed: true`), `notice` ("Agenda de dezembro abre dia 20/11 às 09:00" ou, com confirmação,
"Agenda de dezembro ainda fechada") e `waitingOwner`. Vale **só para a página pública**, em três pontos: o `calendar()`, os horários
de `/disponibilidade` (dia fechado volta com todos indisponíveis e o motivo) e a validação do `StoreAppointmentRequest` e do
`StoreOrderRequest` (erro em `scheduled_date` com o `notice`). Isso também fechou um buraco antigo: o "agendar com até X dias" só valia
no calendário, e um POST direto passava. O painel agenda qualquer data.

**Fuso:** o dia e a hora da abertura valem no **fuso do negócio** (`tenants.timezone`), e quem decide é o servidor: o relógio de
quem acessa não abre nada antes da hora. O aviso público sai **no fuso de quem vê** (`DisplayTimezone::current()`, regra 3 do
fuso): negócio de Manaus que abre às 09:00 mostra "às 10:00" para quem está em Brasília. Em Configurações, o dono só vê "Vale no
horário de Manaus…" quando o fuso do aparelho dele é outro (`bookingRelease.other_clock`).

`marcai:abrir-agenda` (a cada 15 minutos) manda um push ao dono no dia e hora da abertura, quando ela depende da confirmação dele,
uma vez por mês (`release_notified_month`). `BookingReleaseTest` cobre.

## Recorrência

O painel agenda manualmente e, opcionalmente, repete: semanal, quinzenal, mensal ou diária.
É o caso do pacote de manicure ("toda quinta") e do cliente fixo da barbearia.

`RecurrenceService` concentra tudo:

| Método | Papel |
|---|---|
| `dates($frequency, $startsOn, $occurrences)` | gera as datas, sem tocar no banco |
| `preview($tenant, $data)` | mesma lista, já dizendo quais estão livres |
| `create($tenant, $data)` | grava a série e os agendamentos |
| `delete($series)` | cancela a série e os agendamentos **futuros** |

Regras:

- `occurrences > 1` cria um `AppointmentSeries` e liga os agendamentos por `series_id`.
  Com uma ocorrência só, **não** cria série — não faz sentido ter série de um.
- Datas ocupadas são **puladas, não abortam**. Quem agenda um pacote de 8 semanas não quer perder
  tudo porque a quinta feriado já estava cheia. O retorno traz `created` e `skipped`, e o flash
  avisa quantas foram puladas.
- Só aborta (com `ValidationException`) se **nenhuma** data estiver livre.
- Mensal usa `addMonthsNoOverflow()`: 31/01 vira 28/02, não 03/03.

## Férias e bloqueios de agenda

`ScheduleBlock` fecha um período: férias, feriado, consulta médica ou só o dia em que o negócio vai
fechar mais cedo. É a única coisa além de agendamento que tira horário da grade.

| Campo | Papel |
|---|---|
| `starts_on` / `ends_on` | intervalo de dias, inclusive nas duas pontas |
| `starts_at` / `ends_at` | **nulos = dia inteiro**; preenchidos = só aquela faixa (é o "fechar mais cedo") |
| `location_id` | nulo = todas as unidades |
| `professional_id` | nulo = todos os profissionais |

### Como entra na disponibilidade

O `dayGrid` ganhou a chave `closures`: a **lista dos bloqueios do dia**, não um mapa de slots. A
decisão fica em `closedFor()`, que aplica um bloqueio quando `location_id`/`professional_id` são
nulos **ou** batem com o contexto consultado.

É o inverso da regra de ocupação: em `taken_*` o grão mais fino vence; aqui o grão mais **largo**
alcança todo mundo. Um bloqueio sem profissional fecha a agenda dos cinco barbeiros; um bloqueio do
Marcos não encosta na do Rodrigo.

Guardar a lista em vez do mapa é de propósito: são poucos bloqueios por dia, e assim um bloqueio
novo não precisa saber quais profissionais existem para montar as chaves.

### Férias de um profissional tirando o acesso ao painel

Bloqueio de **dia inteiro** com profissional pode marcar `schedule_blocks.pauses_access` ("Tirar o acesso de … ao painel nesse
período"; o Form Request recusa sem profissional ou com faixa de horário). Não há job nem estado guardado no login: a pausa é
calculada na hora por `ScheduleBlockService::accessPause($user)` (funcionário ligado ao profissional, hoje no fuso do negócio entre
`starts_on` e `ends_on`), então volta sozinha no dia seguinte ao último e some se o bloqueio for apagado. Quem decide é o
`EnsureTenantUser` (desloga e manda para o login com "pausado durante as férias, até dd/mm"; o suporte dentro do painel não é
afetado) e o `LoginController`, que recusa a entrada com a mesma frase. A Equipe mostra "Acesso pausado até dd/mm", e a lista de
bloqueios, "(sem acesso ao painel)". O dono e a recepção nunca são pausados por aqui; para eles continua o desativar da Equipe.

> **Criar, editar ou remover bloqueio chama `bumpVersion()`**, não `forgetDate()` — o período cobre
> vários dias e derrubar um a um deixaria buraco no cache.

### O que o bloqueio NÃO faz

Ele **não cancela nem remarca nada sozinho**. Agendamento que já existia continua na agenda, e é
por isso que existe a tela de conflitos (`/painel/bloqueios/{id}`):

- `ScheduleBlockService::conflicts()` lista o que caiu dentro do período e ainda ocupa horário
  (`blocking()`, então cancelado não aparece)
- o formulário consulta `POST /painel/bloqueios/previsao` **enquanto a pessoa preenche**, para o
  estrago aparecer antes de salvar
- cada conflito é resolvido à mão: remarcar (`AppointmentService::reschedule()`) ou cancelar

Cancelar de verdade avisa o cliente? Não. `WhatsAppMessage::cancellationLink()` monta a mensagem
pronta, mas **quem envia é o dono do negócio**. Automatizar isso exigiria a API oficial do WhatsApp.

### Agendar a partir de um horário livre

Na Agenda do dia (modo serviços), cada linha **Livre** tem **Agendar**, que abre `/painel/agendamentos/novo?date=&time=&location=&professional=`
com a unidade e o profissional selecionados na agenda. O `Create.vue` só aceita da URL o que está nas próprias props (unidade e profissional
da lista, data a partir de hoje) e só marca o horário se ele vier livre na disponibilidade; o resto continua sendo validado no envio.

### Remarcar pelo detalhe do atendimento

No modo serviços, o detalhe (`AppointmentDetails.vue`) tem **Remarcar** para Pendente e Confirmado: abre o `RescheduleDialog` (o mesmo
da tela de conflitos, que aplica `brandStyleFor()` no próprio contêiner por ser teleportado) e chama `PATCH /painel/agendamentos/{id}/reagendar`.
Remarcar uma semana do horário fixo do clube só move aquela semana: o `generated_until` impede que a data original volte.

### Trocar o horário de dois atendimentos (`swap()`)

No detalhe (`AppointmentDetails.vue`), **Trocar horário** abre o `SwapDialog.vue`: escolhe-se a data (abre no dia do atendimento), a lista traz os
Pendente/Confirmado desse dia mais perto do horário primeiro (`GET /painel/agendamentos/{id}/troca?date=`, `swapCandidates()`; outros dias em
ordem de hora) e `PATCH …/trocar` (`with`, `keep_status`) chama `AppointmentService::swap()`. Cada um mantém serviço, profissional e unidade; só
data e hora de início mudam, o fim é recalculado pela duração do próprio serviço, e `reminded_at` zera para o lembrete sair no horário novo.
A resposta é JSON (`axios`, exceção à regra do `useForm`) porque o diálogo mostra, para cada pessoa, o botão de WhatsApp com a mensagem `remarcado`.

- **Checkbox "Já combinei com as duas pessoas"** (desmarcada por padrão): marcada, os dois mantêm o status; desmarcada, voltam para Pendente.
  O valor é do request, mas quem aplica é o serviço.
- **Locks:** um por dia (`tenant:{id}:booking:{data}`), pegos **sempre em ordem crescente de data**, para duas trocas cruzadas não se
  travarem. Falhou um, solta os que pegou ("Não foi possível trocar agora").
- **A checagem é em sequência, dentro de `DB::transaction`:** o primeiro é movido com os dois ids em `$ignore`; depois o segundo é checado já
  vendo o primeiro no lugar novo (é o que pega "dois serviços de durações diferentes que se sobrepõem depois de trocar"). Qualquer recusa
  desfaz tudo e a mensagem diz quem não coube, onde e por quê.
- **Sem antecedência mínima e sem "horário que já passou" no mesmo dia:** `slotsForService(..., enforceNotice: false)`. A troca acontece
  justamente perto da hora (a cliente atrasou), e a antecedência mínima da página pública recusaria o 15:00 às 14:50. Só dia anterior a hoje é recusado.
- Fora: turma, atendimento cancelado/concluído, modo produtos. Funcionário ligado a um profissional só troca dentro da própria agenda (403
  nos dois lados); id de outro negócio dá 404 pelo escopo do tenant. Recorrência e horário fixo do clube: vale só para aquela ocorrência.
- Não há evento de tempo real em `reschedule()` nem em `swap()`: quem tem a agenda aberta em outro aparelho vê a mudança na próxima atualização.

### Cancelar atendimento sempre pede confirmação

Todo caminho do painel que muda um atendimento para Cancelado passa por `confirmCancel()` (`resources/js/cancel.js`): o seletor "Alterar situação"
de Agendamentos, o botão Cancelar da Agenda do dia e o cancelar da tela de conflitos de um bloqueio. Recusar a pergunta não muda nada. Caminho novo
que cancele atendimento usa a mesma função, no lugar de um `confirm()` solto, para a mensagem e o "sempre" ficarem num lugar só.

### `reschedule()` e a exceção do próprio horário

`AppointmentService::reschedule()` roda dentro do mesmo lock de `book()` e revalida a
disponibilidade. A pegadinha: o agendamento ocupa o próprio slot, então mover para "o mesmo lugar"
seria recusado pelo próprio agendamento. Daí o `isSameSlot()` — sem ele, trocar só o profissional
mantendo o horário falharia sem explicação.

## Atendimento a domicílio

Opcional por negócio (`tenants.home_service_enabled`, só em modo serviços: `Tenant::usesHomeService()`), em Configurações → A domicílio
(`?aba=home`, `Panel\ServiceAreaController`, só o dono). O dono cadastra **regiões** (`service_areas`: nome, `travel_minutes`, `fee`
opcional) e diz em cada serviço **onde é feito** (`services.place`, `ServicePlace`: No local, Na casa do cliente, O cliente escolhe).
Sem nenhuma região ativa, tudo funciona como "no local". Não há cálculo de distância, mapa nem serviço externo: "Abrir no mapa" é só um
link de busca com o endereço.

| Regra | Como |
|---|---|
| deslocamento | **só a ida**: `appointments.travel_slots` = `ServiceArea::travelSlots()` (minutos ÷ intervalo da agenda, **arredondado para cima**) |
| motor | `takenSlots()` ocupa também os `travel_slots` **antes** do início; `slotsForService(..., $travelSlots)` exige esses blocos livres no **mesmo período** do expediente ("Sem tempo para o deslocamento"), e a antecedência mínima conta a partir da saída |
| público | o assistente ganha o passo `where` depois do serviço (região e, em "O cliente escolhe", No local × Na minha casa); `/disponibilidade?area=` aplica o deslocamento; o tempo **não** vai para a página, só nome e taxa |
| gravação | `AppointmentService::homeArea()` (região do próprio negócio, ativa, e endereço obrigatório); o endereço vai em `delivery_address` ("Rua · Referência: …") e a taxa em `delivery_fee` |
| valor | `price` = preço do serviço (já com promoção) **+ taxa**; o clube cobre só o serviço (`club_amount` = preço − `delivery_fee`), então a taxa sempre sobra para cobrar |
| WhatsApp | `{local}` vira "na sua casa (endereço)", sem a referência; o padrão sem unidade ganha o trecho depois de `às {hora}` |
| LGPD | o endereço usa a coluna de entrega, já apagada por `anonymizeHistory()` |

**No painel:** o novo agendamento (`RecurrenceService`, com ou sem recorrência) pede região, endereço e referência quando o serviço
permite, e a disponibilidade e a prévia recebem a região (`?area=` / `service_area_id`). A Agenda do dia (`agendaForDate()`) mostra uma
linha listrada **Deslocamento até {região}** (`rows[].travel`, classe `travel-row`) nos blocos antes da visita, e o cartão tem "Na casa
do cliente" e **Mapa**. **Remarcar** mantém a região e o `travel_slots` do agendamento e confere o deslocamento; no mesmo dia, mesma
unidade e mesmo profissional, o próprio agendamento é ignorado (o id dele no `$ignore` do motor), então dá
para empurrar a visita 30 minutos sem ela conflitar consigo mesma.
