# Agenda Multi — Guia de Desenvolvimento

Plataforma de agendamentos multi-cliente. Cada cliente (barbearia, manicure, personal trainer, etc)
tem seu próprio subdomínio, sua identidade visual, seus serviços e sua agenda. O visitante agenda
sem criar conta.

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

## Padrões de Backend

### Arquitetura

Sempre **Route → Controller (fino) → Service (lógica) → Model**.

- Controllers recebem a request, delegam ao Service e retornam a resposta. Sem regra de negócio.
- Services concentram tudo: buscar, criar, atualizar, deletar, sincronizar, calcular.
- Respostas SEMPRE via `Inertia::render()` — nunca `view()`. A única exceção é
  `BookingController::availability()`, consumida por AJAX na página pública.

### Estrutura dos Services

Todo Service implementa ao menos:

```php
public function getAll(): Collection
public function findOrFail(int $id): Model
public function create(array $data): Model
public function update(Model $m, array $data): Model
public function delete(Model $m): void
```

### Models

- Sempre `SoftDeletes` + `HasFactory`. **A única exceção é `PushSubscription`**, e por um motivo
  concreto: `endpoint` é `unique`, e linha apagada logicamente continua ocupando o índice — o
  navegador que reativasse o push tomaria erro de duplicidade. Inscrição de push é estado
  descartável do navegador, não dado de negócio. Todo o resto, inclusive `AppointmentItem` (as
  linhas do pedido), usa soft delete: é o que o cliente comprou e precisa sobreviver a um clique
  errado.
- **`ErrorReport` também não usa `SoftDeletes`**, pelo mesmo motivo do índice (`fingerprint` é
  `unique`) e porque a retenção de 30 dias precisa apagar de verdade. Registro de erro é dado
  operacional, não de negócio. Ver *Monitoramento de erros*.
- **`TelegramNotice` também não usa `SoftDeletes`**: é só a chave (`unique`) de um alerta já enviado ao
  Telegram, para não repetir. Dado operacional, como o `ErrorReport`. Ver *Produção*.
- **`AccessLog` também não usa `SoftDeletes`** (nem `updated_at`): é o registro de acesso que o Marco
  Civil manda guardar por 6 meses e depois apagar de verdade. Dado operacional. Ver *Acessos e online*.
- **`FunnelDaily` também não usa `SoftDeletes`**: é só um contador por dia, origem e etapa, sem dado
  pessoal nenhum. Dado operacional agregado. Ver *Funil da landing*.
- **`ProspectView` também não usa `SoftDeletes`** (nem `updated_at`): é uma linha por abertura da página de demonstração,
  só com o tipo de aparelho (`UserAgent::describe()`, sem IP), e some junto com o contato. Dado operacional. Ver *Prospecção*.
- **`AuditLog` também não usa `SoftDeletes`** (nem `updated_at`): é o histórico de alterações, gravado direto com
  `DB::table` (sem evento de model, para não se auditar) e apagado de verdade depois de 12 meses. Ver *Auditoria*.
- **`CustomerDevice` também não usa `SoftDeletes`**: `token_hash` é `unique`, e revogar um aparelho
  ("Não é você?", cliente removido) tem que valer na hora, não daqui a 90 dias. É estado do
  navegador, como o push. Ver *O de sempre*.
- Enums direto no `$casts`
- Slugs gerados no Service via `Str::slug()`, com desambiguação por sufixo numérico. Nunca exponha
  campo de slug editável para o usuário final — só o administrador escolhe o subdomínio do cliente.

### Enums

Backed com `int`, com `label()` e `values()`:

```php
enum ExampleType: int
{
    case OptionA = 1;
    case OptionB = 2;

    public function label(): string
    {
        return match ($this) {
            self::OptionA => 'Opção A',
            self::OptionB => 'Opção B',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
```

Enums existentes: `UserRole` (Admin=1, Cliente=2), `AppointmentStatus` (Pendente=1, Confirmado=2,
Concluido=3, Cancelado=4), `Weekday` (Domingo=0 … Sabado=6, casando com `Carbon::dayOfWeek`).

`AppointmentStatus` tem ainda `color()` (nome de cor consumido pelo `StatusBadge.vue`) e
`blocksSlot()` — só `Cancelado` libera o horário de volta.

### Form Requests

- **Em inglês**: nomes de regras, `messages()` e qualquer texto de validação. O que o usuário final
  lê na interface (labels, botões, flash) continua em **PT-BR**.
- Requests separados para `Store` e `Update`
- `unique` no `Update` sempre ignorando o próprio registro
- Validação cruzada vai em `withValidator()` (ver `SyncBusinessHoursRequest`, que garante
  fechamento depois da abertura e pelo menos um período em dia aberto)

### Migrations

`id()`, `timestamps()`, `softDeletes()`, e estrangeiras com `constrained()->cascadeOnDelete()`.

### Rotas

Rotas em português (`/painel/servicos`, `/configuracoes/horarios`), *names* em inglês
(`panel.services.index`). Rotas extras ficam logo abaixo do CRUD correspondente.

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

---

## Tempo real (Reverb) e lembretes

O painel recebe um aviso em tempo real alguns minutos antes de cada atendimento, com quem agendou,
o serviço e o local.

### Peças

| Peça | Papel |
|---|---|
| `ReminderService` | encontra os agendamentos dentro da janela e dispara o evento |
| `SendAppointmentReminders` (`appointments:remind`) | comando chamado pelo agendador a cada minuto |
| `AppointmentReminder` | evento `ShouldBroadcast`, vai para a fila e depois para o Reverb |
| `routes/channels.php` | autoriza `tenant.{id}.appointments` só para usuário daquele cliente |
| `ReminderToast.vue` | assina o canal no `PanelLayout` e mostra o toast |
| container `reverb` | servidor WebSocket |
| container `scheduler` | `php artisan schedule:work` |

### Regras

- O canal é **sempre** privado e prefixado pelo tenant: `private-tenant.{id}.appointments`.
  Nunca crie canal público com dado de agendamento.
- Agendamento com profissional sai **também** em `private-tenant.{id}.professional.{pid}.appointments`
  (`AppointmentChannels::for()`). O canal do tenant inteiro recusa funcionário ligado a profissional;
  ele só ouve o próprio. Ver *Equipe*.
- A autorização em `channels.php` confere **duas** coisas: que o tenant do contexto é o do canal e
  que o usuário pertence a ele. Só checar o `tenant_id` do usuário deixaria um cliente ouvir o canal
  de outro trocando o host.
- `reminded_at` no agendamento garante envio único. Ao mexer no `ReminderService`, mantenha o
  `notReminded()` na consulta.
- A janela vem de `tenant.reminder_minutes_before` (padrão 20 min), configurável no painel.
- Nunca compare coluna de data com `where`/`whereIn` e string: use `whereDate()`. Em MySQL a coluna
  `DATE` trunca, mas no SQLite dos testes ela guarda `00:00:00` e a comparação exata falha.

### `VITE_*` não existe na imagem de produção

O navegador precisa saber a chave e o endereço do Reverb. Isso **não** pode vir de
`import.meta.env.VITE_*`: o Vite troca essas variáveis por literais **no momento do build**, e o
build de produção roda num estágio do Dockerfile que não recebe o `.env`. O resultado é o pior
tipo de falha — `createEcho()` devolvia `null`, sem erro no console, e o sistema ficava **sem
tempo real nenhum em produção** enquanto o `.env` do servidor exibia as variáveis certinhas.

Hoje esses valores vão pelo Inertia, em `broadcasting.client`, e `createEcho(config)` recebe
`page.props.reverb`. Mesma estratégia da chave VAPID, que nunca teve o problema por já vir do
servidor.

> **`broadcasting.client` e `connections.reverb.options` são coisas diferentes.** O segundo usa
> `REVERB_API_*` — o endereço interno da rede do Docker, que só serve para o PHP publicar. Mandar
> ele para o navegador faz o front tentar abrir WebSocket em `http://reverb:8080`. Existe teste
> para os dois casos, e um terceiro garantindo que o `REVERB_APP_SECRET` nunca vai junto.

### O detalhe que quebra em Docker

O navegador e o PHP falam com o Reverb por endereços diferentes:

| Quem | Variáveis | Valor |
|---|---|---|
| Navegador (Echo) | `VITE_REVERB_HOST` / `VITE_REVERB_PORT` | `localhost` / porta publicada |
| PHP publicando o evento | `REVERB_API_HOST` / `REVERB_API_PORT` | `reverb` / `8080` (rede interna) |

Se o PHP usar `REVERB_HOST`, ele tenta publicar em `localhost` **dentro do próprio container**, o
job passa como concluído e nada chega no navegador. `config/broadcasting.php` já lê `REVERB_API_*`
com fallback para `REVERB_*`.

---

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

---

## Mensagem de WhatsApp (wa.me)

Não há integração com a API do WhatsApp. O sistema monta um link `wa.me` com a mensagem pronta e
quem envia é o dono do negócio, com um toque. Zero custo, zero aprovação de template.

`App\Support\WhatsAppMessage` concentra tudo:

| Método | Papel |
|---|---|
| `templateFor($tenant)` | template do cliente, ou o padrão (que muda se ele usa unidades) |
| `forAppointment($appointment)` | troca os placeholders pelos dados reais |
| `normalizePhone($phone)` | só dígitos, prefixa `55` quando tem 10–11, `null` se for curto demais |
| `linkFor($appointment)` | `https://wa.me/<telefone>?text=<mensagem>` ou `null` |

Placeholders aceitos: `{cliente}`, `{negocio}`, `{servico}`, `{data}`, `{hora}`, `{local}`,
`{codigo}`, `{atalho}` (link pessoal, ver *O de sempre*) e, só em modo produtos, `{recebimento}`
("Retirada em Ateliê" ou "Entrega em Rua X"). Ao adicionar um novo, atualize as duas listas
(`PLACEHOLDERS` e `ORDER_PLACEHOLDERS`), o `forAppointment()` e o `exampleValues()`. A pré-visualização
de `Settings/Edit.vue` **não** tem valores próprios: ela troca os tokens pelo `whatsappExample` que vem
do servidor, montado com o catálogo e as unidades do próprio negócio. Já esteve fixa em "Corte Masculino,
Unidade Centro" e aparecia assim na tela de uma confeitaria.

### O texto muda com o modo

Em modo produtos, o padrão fala de **pedido** (`defaultTemplate(forOrders: true)`), `{servico}` vira a lista
de itens ("4x Cookie Belga, 2x Cookie Pistache") e `{hora}` é o início da janela. As mensagens prontas de
cancelamento, remarcação, "chamar de volta" e cobrança também trocam "horário/atendimento" por "pedido".

O formulário de Configurações sempre envia o texto, então salvar qualquer coisa gravava o padrão no banco
e o negócio deixava de acompanhar melhorias do padrão. `TenantService::update()` grava **nulo** quando o
texto é igual a um dos padrões (`WhatsAppMessage::isDefault()`), e a migration 000044 fez o mesmo com o
que já estava gravado — foi assim que as confeitarias saíram do texto de barbearia.

O link entra em `AppointmentService::format()` (`whatsapp_url`) e no payload do
`AppointmentReminder`, então aparece na lista, na agenda e no toast de lembrete.

---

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

---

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

---

## Relatórios

`ReportService` responde a três janelas fixas — hoje, últimos 7 dias e mês atual — mais uma série
de 14 dias para o gráfico.

| Métrica | O que conta |
|---|---|
| `appointments` | tudo que não foi cancelado |
| `cancellations` | só cancelados |
| `revenue` | soma do preço dos **concluídos** — dinheiro que entrou |
| `expected` | soma do preço dos não cancelados — dinheiro previsto |

`forTenant()` para o painel e `forPlatform()` para o admin, que ainda devolve `by_tenant` com as
três janelas por cliente. Toda consulta usa `withoutGlobalScope('tenant')` com `where('tenant_id')`
explícito — o relatório do admin cruza clientes de propósito, então não pode depender do scope.

---

## Avaliações (eNPS)

Duas fontes, mesma tabela, separadas por `reviews.author`:

- `ReviewAuthor::Cliente` — quem agendou, convidado na tela de confirmação (`/avaliacao/{code}`),
  sempre opcional e no máximo uma por agendamento
- `ReviewAuthor::Tenant` — o dono do negócio avaliando o sistema, pelo próprio painel

Cada resposta tem a nota eNPS (0–10) e três notas opcionais: praticidade, sistema e funcionalidades.

eNPS = `%promotores (9–10) − %detratores (0–6)`. A conta vive em `ReviewService::summary()` e é
replicada no front só para a pré-visualização; **a fonte de verdade é o back**.

O convite some se o cliente desligar `reviews_enabled`.

---

## Modo do cliente: serviços ou produtos

`tenants.mode` (`TenantMode`) decide o vocabulário e o fluxo do cliente. **Só o administrador muda**
— não é configuração do dono do negócio, porque troca a interface inteira.

| | `Servicos` | `Produtos` |
|---|---|---|
| Catálogo | serviços com duração em blocos | produtos com preço unitário |
| Fluxo público | escolhe **um** serviço | monta carrinho com quantidades |
| Recebimento | — | retirada ou entrega (`delivery_enabled` + `delivery_fee`) |
| Bloco de tempo | horário do atendimento | janela de retirada/entrega |
| Rota de criação | `POST /agendar` | `POST /pedido` |

### Um pedido é um agendamento com itens

**Não existe tabela `orders`.** Um pedido é uma linha em `appointments` com `fulfillment`,
`delivery_address`, `delivery_fee` e N linhas em `appointment_items`.

Isso não é economia de tabela, é economia de retrabalho: relatórios, lembretes em tempo real,
mensagem de WhatsApp, avaliações e recorrência continuam funcionando sem um `if` sequer, porque
todos leem `appointments`.

Consequências a respeitar:

- `appointments.service_id` aponta para o **primeiro item** do pedido. Serve como referência para a
  checagem de disponibilidade e para telas antigas não quebrarem — **nunca** use esse campo como
  "o que foi pedido". Para isso existe `items`.
- `appointments.price` é o **total** do pedido (itens + taxa de entrega), não o preço unitário.
- Produto sempre ocupa **um** bloco. `ServiceService::normalizeSlots()` força `slots = 1` em modo
  produtos; a janela de entrega não deve variar com o tamanho do pedido.

### Pedido pelo painel

A encomenda que chega por mensagem é anotada em `/painel/pedidos/novo` (`Panel\OrderController`), com
carrinho, retirada ou entrega e a janela — o mesmo que o cliente faz no site. Ela passa por
`OrderService::place($tenant, $data, fromPanel: true)`: mesmo lock, mesmo limite de pedidos por janela,
mesmo `CustomerService::resolve()`. A diferença é que nasce **Confirmado** e **não** dispara
`AppointmentCreated` (o dono não precisa ser avisado do que ele mesmo digitou). Recepção também lança.

`/painel/agendamentos/novo` redireciona para cá em modo produtos, e `POST /painel/agendamentos` dá 404 —
o formulário de serviço gravaria um "pedido" de um produto só, sem itens. `StorePanelOrderRequest`
aborta com 404 em modo serviços **no `authorize()`**, antes da validação.

### As duas rotas se recusam mutuamente

`POST /agendar` aborta com 404 em modo produtos e `POST /pedido` aborta em modo serviços. Sem isso
dá para burlar o fluxo e gravar um pedido sem itens ou um agendamento com preço errado.

### Vocabulário

`TenantMode::labels()` devolve o dicionário ("Agenda do dia" vs "Pedidos do dia", "Serviços" vs
"Produtos") e ele é compartilhado via Inertia em `tenant.labels`. Use `tenant.labels.*` no front —
**não** espalhe `v-if="sells_products"` para trocar texto.

---

## Notificações no navegador

O aviso de tempo real tem **três camadas**, e cada uma degrada sozinha:

| Camada | O que é | Quando falha |
|---|---|---|
| Toast na tela | `NotificationCenter.vue` | nunca — é o piso |
| Som | Web Audio API, tom gerado em código | sem `AudioContext` ou mudo pelo usuário |
| Notificação do SO | `Notification` API | permissão negada ou navegador sem suporte |

Regras:

- O som **precisa de um gesto do usuário** para destravar o `AudioContext`. Por isso `unlockAudio()`
  roda no clique do sino, não no `onMounted`.
- Tudo em `notifications.js` tem `try/catch`: `localStorage` pode lançar em aba anônima e
  `new Notification()` lança em navegadores que exigem service worker. Falhar aí **não pode**
  derrubar o toast.
- **Também existe o botão manual.** `RefreshButton` (agenda do dia e lista de agendamentos) faz o
  mesmo `router.reload({ only })`, para quando o WebSocket cair ou a pessoa só quiser conferir.
- **O evento também recarrega a tela.** `NotificationCenter` chama `refreshCurrentPage()`, que faz
  `router.reload({ only: [...] })` nas telas do mapa `refreshable` (agenda do dia, lista de
  agendamentos, relatórios), com 600 ms de folga para agrupar pedidos em rajada. Sem isso o toast
  aparecia mas a agenda só mostrava o pedido depois de um F5. Tela nova que precise disso entra
  no mapa com **os nomes exatos das props** do controller — nome errado recarrega a página inteira.
- `AppointmentCreated` é disparado em `AppointmentService::book()` e `OrderService::place()` — os
  dois caminhos vindos do cliente final. **Não** dispare em criação pelo painel: o dono não precisa
  ser notificado do que ele mesmo acabou de digitar.
- Canal e autorização são os mesmos do lembrete (`private-tenant.{id}.appointments`).
- **Comunicado é outra coisa**: canal por usuário, vem do servidor e não do `localStorage`, e abre
  uma modal. Ver *Comunicados*.

### Web Push (com o navegador fechado)

O toast e o `Notification` acima precisam da aba aberta. O Web Push não: o aviso chega pelo
service worker, com o navegador fechado.

| Peça | Papel |
|---|---|
| `php artisan marcai:vapid` | gera o par de chaves; sem elas `config('webpush.enabled')` é falso e **nada quebra** |
| `push_subscriptions` | um registro por navegador, com `endpoint` único |
| `WebPushService` | envia em lote e **apaga sozinho** a inscrição que o provedor reportar como expirada |
| `SendAppointmentPush` | listener `ShouldQueue` de `AppointmentCreated` e `AppointmentReminder` |
| `public/sw.js` | eventos `push` e `notificationclick` |

Quatro coisas que economizam tempo:

1. **Trocar o par VAPID invalida todas as inscrições.** Os navegadores guardam a chave pública na
   assinatura; gerar um par novo em produção obriga todo mundo a reativar na mão.
2. **A inscrição só funciona em `https:`** (localhost é exceção do navegador, mas o registro do
   worker aqui exige https de propósito, para o dev não depender de um estado que produção não tem).
3. **Sem chave configurada o sistema segue funcionando.** `enabled()` é falso, o listener sai cedo
   e a interface esconde o toggle. Push é melhoria, não dependência.
4. **No iOS só funciona depois de instalar na tela de início.** Safari não entrega push para site
   aberto na aba — é limitação da Apple, não do código.

O `queue` precisa estar rodando: o listener é `ShouldQueue`, então push não sai com a fila parada.

### Diagnosticar push: `php artisan marcai:push:teste`

O caminho do push é longo (navegador → service worker → nosso servidor → FCM/Apple → aparelho) e
cada ponta falha calada por natureza. O comando envia de verdade e imprime **status HTTP e corpo**
de cada provedor, além de conferir o par VAPID.

Três armadilhas que já custaram horas:

1. **`send()` apagava a inscrição expirada sem registrar nada.** O provedor respondia 404/410, a
   linha sumia, e na consulta seguinte a contagem era zero — como se ninguém tivesse se inscrito.
   Hoje ele loga status e motivo **antes** de apagar. Não volte a apagar em silêncio: essa é a
   única evidência de por que o aparelho parou de receber.
2. **Navegador e servidor saem de sincronia.** O navegador guarda a inscrição no `PushManager`,
   mas a linha pode não existir no banco. O sino mostrava "ligado" e nada era enviado, para sempre.
   `syncPushSubscription()` reenvia a inscrição do navegador a cada carga do painel; o
   `updateOrCreate` torna isso idempotente.
3. **`VAPID::validate()` devolve a chave pública em binário cru de 65 bytes**, não em base64url.
   Comparar direto com `config('webpush.public_key')` dá `false` mesmo com o par correto — e leva
   à conclusão errada de que as chaves não combinam. Codifique com
   `rtrim(strtr(base64_encode($k), '+/', '-_'), '=')` antes de comparar.

> **Mexeu em model ou evento? Reinicie o worker.** `queue:work` mantém as classes em memória: um
> `AppointmentCreated` falhou com "undefined relationship [items]" só porque o worker subira antes
> da relação existir. Em produção, `php artisan queue:restart` no deploy.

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

> **Nunca edite um `.vue` substituindo um intervalo entre dois trechos de texto.** Uma troca
> "de `function x(` até `watch(`" apagou `navigation`, `brandStyle`, `isActive` e `logout` do
> `PanelLayout` de uma vez: o painel de **todos** os clientes ficou sem menu e sem a cor da marca,
> e a suíte inteira continuou verde, porque nada disso é testado no backend. Substitua trechos
> exatos e confira a contagem de linhas do arquivo depois.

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

---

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

---

## Pix pelo site (pagamento online)

**Ligado por negócio**: `ONLINE_PAYMENTS=false` (`config('payments.online')`) esconde a aba, as rotas do painel dão 404 e o site
não muda nada. Com ele ligado, `ONLINE_PAYMENTS_TENANTS` diz **quais negócios** veem (slugs separados por vírgula; `*` = todos,
o padrão). Quem decide é `OnlinePaymentService::availableFor($tenant)`, usado em tudo que antes olhava só a chave global.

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

## Foto de produto

`services.image_path` guarda a foto, gravada em `storage/app/public/services/` pelo
`ServiceService`. O accessor `image_url` monta `/storage/...` e vai no payload do painel e da
página pública.

Regras que evitam lixo no disco:

- trocar a foto **apaga a anterior**; remover (`remove_image`) apaga também; excluir o produto apaga
- o formulário manda `multipart`: `forceFormData: true` no create e `_method: 'PUT'` + `post()` na
  edição — `put()` puro não carrega arquivo
- `image` e `remove_image` saem do array **antes** do `create()`/`update()`, senão o Eloquent tenta
  gravar um `UploadedFile` numa coluna

Sem foto, o card cai no quadrado colorido com a inicial. Os dois caminhos precisam continuar
funcionando: a maioria dos serviços não tem foto, e todo produto deveria ter.

---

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

### `reschedule()` e a exceção do próprio horário

`AppointmentService::reschedule()` roda dentro do mesmo lock de `book()` e revalida a
disponibilidade. A pegadinha: o agendamento ocupa o próprio slot, então mover para "o mesmo lugar"
seria recusado pelo próprio agendamento. Daí o `isSameSlot()` — sem ele, trocar só o profissional
mantendo o horário falharia sem explicação.

---

## Acesso do dono do negócio

Quem cria o usuário do cliente é `TenantService::syncOwner()`, chamado por `store()` e `update()`
do `Admin\TenantController`. Os campos vivem no mesmo formulário do cliente, em
`/admin/clientes/{id}/editar`: **nome, e-mail e senha do acesso são editáveis depois**, o que
resolve o caso real de ter cadastrado um e-mail temporário para demonstrar e precisar trocar pelo
do cliente.

| Campo | No cadastro | Na edição |
|---|---|---|
| `owner_name` | obrigatório | opcional; em branco mantém o atual |
| `owner_email` | obrigatório e único | opcional; **único ignorando o próprio dono** |
| `owner_password` | obrigatória | opcional; em branco mantém a senha |

> **O `unique` do `owner_email` no `Update` precisa do `ignore($ownerId)`.** Sem ele, salvar a tela
> sem mexer no e-mail acusa conflito do usuário consigo mesmo. E sem `unique` nenhum — como estava —
> um e-mail repetido passa pela validação e estoura na constraint do banco: o dono do negócio vê um
> erro 500 em vez da mensagem no campo.

> **`unique` nunca ignora linha apagada.** `Rule::unique(...)->withoutTrashed()` (ou
> `whereNull('deleted_at')`) numa coluna com índice `unique` no banco é bug: a validação deixa
> passar o contato de um registro apagado, o índice recusa e a pessoa vê **500**. Já esteve assim em
> `owner_email`/`owner_phone`, `seller_email`/`seller_phone` e no `slug` do cliente —
> `DeletedRecordUniquenessTest` cobre esses casos. O `slug` de cliente removido fica reservado até o
> `marcai:purgar` apagar em definitivo (90 dias), e a mensagem diz isso. `withoutTrashed()` continua
> certo em `exists`: ali a pergunta é "existe e não foi apagado".

`syncOwner()` também cria o usuário quando o cliente ainda não tem nenhum, desde que o e-mail venha
preenchido. Cliente cadastrado sem acesso não é erro: é o caso de quem ainda está em negociação.

## Equipe (login de funcionário)

`/painel/equipe` é onde o **dono** cria, edita e desativa logins para quem trabalha com ele. É o
que tira a objeção "cinco barbeiros, uma senha só". Funcionário é `UserRole::Funcionario` (4) com
`tenant_id` do cliente e, opcionalmente, `users.professional_id`.

| Quem | Vê |
|---|---|
| Funcionário ligado a um profissional | Agenda do dia, Agendamentos e Minha conta — **só os atendimentos daquele profissional** |
| Funcionário sem profissional (recepção) | as mesmas três telas, com a **agenda inteira** |
| Dono | tudo, inclusive Equipe |

Todo o resto — Clientes, Comunicados, Serviços, Profissionais, Locais, A receber, Férias, Relatórios, Avaliações,
Configurações e a própria Equipe — está no grupo `tenant.owner` em `routes/web.php` e responde
**403, nunca redirect**. Rota nova de painel que não seja agenda entra nesse grupo.

### O escopo da agenda mora no usuário, não no request

`User::agendaProfessionalId()` devolve o `professional_id` do funcionário ligado (ou `null` para
dono e recepção). É ele que decide, e o valor que vem do front é **ignorado**:

- `Panel\DashboardController` trava `professionals` e `selectedProfessional` no do funcionário, e as
  `metrics` passam a contar só a agenda dele (`?professional=` de outro não muda nada)
- `Panel\AppointmentController` filtra a listagem, força `professional_id` em `store`, `preview`,
  `availability` e `reschedule` (`withinAgenda()`), e dá 403 em `update`, `destroy`, `reschedule` e
  `destroySeries` de atendimento de outro (`guardAgenda()`)
- `/agendamentos/{id}/pagamento` é "A receber" e está no grupo do dono

### Tempo real e push seguem a mesma regra

| Aviso | Quem recebe |
|---|---|
| WebSocket de agendamento | canal do tenant (dono, recepção) + canal do profissional (quem está ligado a ele) |
| Push de agendamento | `WebPushService::sendToAgenda()` — exclui funcionário ligado a **outro** profissional |
| Push de cobrança | `WebPushService::sendToOwners()` — funcionário nunca recebe |

O `NotificationCenter` escolhe o canal por `auth.user.professional_id` e não assina
`payment.pending` para funcionário. A recepção ainda **recebe** esse evento pelo canal do tenant,
só não mostra; se isso virar problema, o evento precisa de um canal próprio do dono.

### Quatro armadilhas

1. **`users.email` e `users.phone` são únicos na plataforma inteira.** Dois negócios não podem ter
   funcionário com o mesmo telefone. `StoreTeamMemberRequest` valida com `Rule::unique` **sem**
   `withoutTrashed()` (ver *`unique` nunca ignora linha apagada*). No update, `ignore($id)` do
   próprio.
2. **`User` não usa `BelongsToTenant`.** O administrador tem `tenant_id` nulo e o login consulta
   usuário sem contexto. Por isso `TeamService::query()` filtra `tenant_id` **e**
   `role = Funcionario` na mão, e as rotas recebem `int $member` em vez de binding: com binding,
   `/painel/equipe/{id do dono}` ou `{id de outro cliente}` abriria o registro.
3. **`users.professional_id` é `cascadeOnDelete`, não `nullOnDelete`.** O `marcai:purgar` apaga o
   profissional em definitivo depois de 90 dias; com `nullOnDelete`, o login dele viraria recepção
   e passaria a ver a agenda **inteira**. Profissional apagado (soft) deixa o login com a agenda
   vazia, e a lista da Equipe avisa "profissional removido".
4. **Não há exclusão, só desativação.** Com e-mail e telefone únicos, um login apagado continuaria
   ocupando o contato. Desativar tira o acesso na hora (`EnsureTenantUser` confere `active` a cada
   request); para reaproveitar o login com outra pessoa, o dono edita.

### Um login por pessoa

Cada profissional tem **no máximo um** login. `users.professional_id` é `unique` no banco e
`StoreTeamMemberRequest` valida com `Rule::unique('users', 'professional_id')->ignore($id)`; o
formulário marca "já tem acesso" no profissional ocupado (`login_id` em cada opção, vindo de
`TeamService::loginsByProfessional()`). Para trocar a senha ou a pessoa, o dono edita o login
existente.

### Limite do plano: pessoas, não logins

O `max_professionals` do plano é o total de **pessoas**:

| Quem | Ocupa vaga? |
|---|---|
| Profissional cadastrado (ativo ou inativo) | sim |
| Login ligado a um profissional | **não** — usa a vaga do profissional |
| Login sem profissional (recepção), ativo ou desativado | sim |

`PlanLimitService::peopleUsed()` soma profissionais e logins de recepção, e
`canAddProfessional()` usa essa soma — um login de recepção também trava o próximo profissional.
`canSaveStaff($tenant, $professionalId, $member)` libera de cara quem vem ligado a um profissional
ou quem já era recepção; só cobra vaga quando um login **passa a ser** de recepção (criado assim ou
desligado do profissional na edição). A checagem roda no `Store` e no `Update`. `quota()` devolve
`professionals.used` (pessoas), `.professionals` e `.reception`, que a tela da Equipe e o cadastro
do cliente no admin mostram.

### Senha

O dono **redefine**, não troca: no editar, "Nova senha" em branco mantém a atual e ele nunca vê a
senha em uso. O funcionário troca a própria em `/painel/minha-conta`, com a senha atual, pelo mesmo
`PasswordForm`.

`TenantService::syncOwner()` continua procurando o **primeiro `Cliente`** do tenant. Funcionário
tem outro papel e não interfere nesse caminho.

### Foto de perfil

Todo acesso tem foto: dono e funcionário (Configurações → Foto e senha, ou Minha conta), administrador e vendedor
(`/admin/minha-conta`). O bloco do usuário no menu lateral mostra a foto e leva para essa tela. A rota é a mesma nos dois
domínios (`POST`/`DELETE …/minha-conta/foto`, `ProfilePhotoController`) e quem decide onde gravar é o `ProfilePhotoService`:

| Quem | Onde a foto fica |
|---|---|
| Funcionário ligado a um profissional | `professionals.photo_path`: é a mesma pessoa, então trocar em Minha conta troca a foto que o cliente vê |
| Dono, recepção, administrador, vendedor | `users.photo_path` |

O dono também põe a foto do profissional no cadastro dele (`/painel/profissionais/{id}/foto`, grupo do dono; na criação ela vai
junto do formulário). A foto aparece na escolha do profissional da página pública, na confirmação, na Agenda do dia, em
Profissionais e na Equipe, pelo componente `Avatar.vue` (sem foto, a inicial colorida de sempre).

- **Quem escolhe o recorte é a pessoa** (`ImageCropper.vue`, ver *Recorte de imagem*), e o navegador manda um quadrado de até
  1024 px. O servidor ainda recorta pelo centro (sem efeito num quadrado) e grava de novo em 512 px com GD, girando pela
  orientação do EXIF. Regravar tira os metadados (inclusive a localização da foto).
  O GD da imagem **não lê WEBP**: se a conversão do navegador falhar e chegar um WEBP, a pessoa vê "Tente uma foto JPG ou PNG",
  nunca um 500.
- Arquivo no disco `public`, em `profiles/`, com nome aleatório. Trocar ou remover apaga o anterior. O `marcai:purgar` apaga
  arquivo de `profiles/` que nenhuma linha usa (`purgeOrphanFiles()`), o que cobre o profissional e o negócio apagados de vez.
- `photo_path` do usuário **não** está no `$fillable`: só o serviço grava, com `forceFill`.
- O envio pelo `ProfilePhotoPicker` usa `preserveState`, senão trocar a foto na edição do profissional apagaria o que o dono
  tinha digitado e não salvou.

## Clientes (quem agenda)

`Customer` é a pessoa que agenda ou pede, **dentro de um negócio**. Antes dele, a mesma cliente de
toda semana era 40 linhas soltas em `appointments`; agora ela tem histórico, total gasto e dá para
saber quem parou de vir. É a fundação de um futuro clube de assinatura — que **não** existe ainda.

### A chave é `Phone::normalize()`, dentro do negócio

`customers.phone` guarda os dígitos de `Phone::normalize()` (mutator no model), e o índice é
`unique(tenant_id, phone)`. Por isso `(67) 9999-0002`, `6799990002` e `(67) 99999-0002` são o
**mesmo** cliente, e `(11) 3333-1010` continua um fixo de 10 dígitos.

**Nunca** único na plataforma: quem corta cabelo na barbearia A e faz unha no salão B são dois
clientes, um de cada negócio — é a divisão de LGPD de *Paginas legais*: o dado de quem agenda
pertence ao negócio. E nunca reimplemente a normalização: variação nova entra no `Phone`.

### O retrato fica, o vínculo entra ao lado

`appointments.customer_id` e `appointment_series.customer_id` são anuláveis, com `nullOnDelete`.
`customer_name`, `customer_phone` e `customer_email` **continuam** em `appointments`: são o retrato
do que foi digitado naquele agendamento, e WhatsApp, lembrete, push, relatórios, avaliações e o
payload do Reverb leem essas colunas. Editar o cliente não reescreve agendamento antigo.

### Um lugar só para resolver o cliente

`CustomerService::resolve($tenant, $phone, $name, $email)` é chamado em **todo** caminho que cria
agendamento, dentro do lock/transação que já existia: `AppointmentService::book()`,
`OrderService::place()` e `RecurrenceService::create()` (painel, com ou sem recorrência — liga a
série e cada agendamento). Caminho novo de criação passa por ele.

| Situação | O que o `resolve` faz |
|---|---|
| telefone novo no negócio | cria com o nome digitado |
| cliente existente | **não** troca o nome (o dono pode ter corrigido "Ju" para "Juliana Alves"); só preenche e-mail vazio |
| cliente removido (soft) | restaura com nome e e-mail recém-digitados e **apaga as observações** antigas |
| telefone fora de 10–11 dígitos | não cria cliente; o agendamento nasce com `customer_id` nulo |

Duas criações simultâneas do mesmo telefone em dias diferentes usam locks diferentes: a segunda
toma `UniqueConstraintViolationException`, e o `resolve` busca de novo em vez de dar 500.

### Família no mesmo telefone (só no modo serviços)

O pai agenda para o filho com o próprio telefone e o nome do filho. O telefone acha o **responsável** (`customers.guardian_id`
nulo, dono do telefone); o nome decide **quem da família** é, em `CustomerService::resolveDetailed()` com as regras de
`App\Support\FamilyNames::match()`. Dependente é um `Customer` com `guardian_id` e **`phone` nulo** (o índice `unique(tenant_id,
phone)` não pode repetir o número); o contato dele é `Customer::contactPhone()`, o do responsável. Em modo produtos nada disso
acontece: o pedido é da casa, e o telefone continua sendo o cliente.

| Nome digitado (normalizado: sem acento, minúsculas, sem "da/de/do/dos/das/e") | Vai para |
|---|---|
| igual ao nome ou a um apelido (`customers.aliases`) de alguém da família | essa pessoa |
| uma palavra, e só um da família começa assim ou é o começo dela ("Ju" × "Juliana") | essa pessoa, e o nome vira apelido |
| uma palavra, e dois ou mais começam assim ("Antonio" com Antonio Reis e Antonio Gabriel) | o responsável, com `appointments.customer_unsure` |
| duas ou mais palavras, iguais nas duas primeiras a alguém ("Antonio Gabriel" × "Antonio Gabriel Reis") | essa pessoa, e vira apelido |
| duas ou mais palavras, e só alguém de nome com **uma** palavra igual à primeira ("Carlos" × "Carlos Mendes") | essa pessoa, com `customer_unsure` |
| nada disso | **pessoa nova** na família, com `reviewed_at` nulo ("Novo na família") |

O princípio é **na dúvida, separa ou marca "Confira", nunca junta**: juntar errado gasta o clube de outra pessoa sem ninguém ver;
separar errado vira a sugestão "Parece ser…?" na ficha (`FamilyNames::suggestion()`, pelo primeiro nome, nunca pelo sobrenome, senão
todo mundo da família se pareceria) e um clique resolve. **Juntar** (`merge()`) move agendamentos, séries, orçamentos e assinaturas,
transforma o nome em apelido e recobre o clube do que ainda não foi pago; **"É outra pessoa"** grava `reviewed_at`. No detalhe do
agendamento, "Para quem é" (`reassign()`, `PATCH /painel/agendamentos/{id}/cliente`) troca a pessoa, aprende o nome digitado e
recobre o clube; "Outra pessoa" cria o dependente com o nome digitado. O aparelho lembrado fica com o **responsável** (a família
divide o celular), e o histórico dos atalhos junta a família. Remover o responsável remove os dependentes; cada um é anonimizado pelo
`marcai:purgar`, porque `guardian_id` é `nullOnDelete`. `CustomerFamilyTest` cobre as regras, o caso Antonio × Antonio Gabriel e o
que a página pública não pode mostrar.

### A página pública não pode vazar nada

Ela **nunca** busca cliente pelo telefone, nem para preencher o nome. Qualquer um digita o telefone
de outra pessoa; isso viraria consulta pública de "de quem é este número". A associação acontece só
no servidor, depois do envio, e `AppointmentService::format()` — que alimenta a confirmação pública —
**não** leva nada do cliente: mostra o retrato digitado. Dado do cliente vai para o painel pelo
`CustomerController`, nunca pelo `format()`. `CustomerTest::test_the_public_pages_never_show_customer_data`
trava isso com alguém digitando o telefone de outra pessoa.

O único reconhecimento que a página pública faz é **pelo aparelho** (cookie), nunca pelo telefone — e
mesmo o aparelho só enxerga o que foi agendado **nele**. Ver *O de sempre*.

### Tela e regras de consulta

`/painel/clientes` é **só do dono** (grupo `tenant.owner`): a base de clientes é o dado mais sensível
do negócio, e o funcionário já vê nome e telefone de quem atende no próprio agendamento.

| Conceito | Regra |
|---|---|
| visita | agendamento **não cancelado** com data **até hoje** (fuso do cliente) |
| última / primeira visita | máximo / mínimo das visitas |
| total gasto | soma do preço dos **concluídos** — mesma regra de `revenue` no `ReportService` |
| sem vir há N dias (30/60/90) | tem visita, e **nenhum** agendamento não cancelado a partir de hoje − N — quem já está marcado para a semana que vem não "sumiu" |

A busca procura no nome e, quando o termo parece telefone, no telefone pelos dígitos **e** pelo
`normalize()` do termo — digitar o número antigo sem o 9 acha o cliente. O link de "chamar de volta"
é `WhatsAppMessage::comebackLink()`.

### Backfill: `CustomerBackfill`

A migration 000039 roda o backfill no `migrate --force` do deploy. A mesma classe é usada pelo
`DatabaseSeeder` (que cria agendamento direto, sem `book()`) e pelo comando `php artisan
marcai:clientes`, que imprime o que fez.

- agrupa por tenant + `Phone::normalize(customer_phone)`, **incluindo agendamentos apagados**
- nome = o do agendamento mais recente; e-mail = o mais recente não vazio
- telefone fora de 10–11 dígitos depois de normalizar fica com `customer_id` nulo e é contado em
  `skipped` — não inventa cliente
- liga também as `appointment_series`
- idempotente: só toca linha com `customer_id` nulo e reaproveita cliente existente (inclusive o
  apagado) pelo telefone

Ele usa só `DB::table` e grava **só as colunas da 000039**. Coluna nova e obrigatória em `customers`
precisa de default, senão a 000039 quebra num `migrate:fresh`.

### Remover cliente (LGPD, art. 18)

Remover é soft delete. `Customer` está no `marcai:purgar`, e **antes** do `forceDelete` o comando
chama `CustomerService::anonymizeHistory()` — depois, o `nullOnDelete` apagaria o vínculo que diz
quais agendamentos anonimizar:

| Onde | Vira |
|---|---|
| `appointments` | `customer_name` = `Customer::REMOVED_NAME` ("Cliente removido"), `customer_phone` = `Customer::REMOVED_PHONE` ("Removido"), e-mail, `delivery_address` e `notes` nulos |
| `appointment_series` | o mesmo, sem endereço |
| `reviews` do cliente final | `author_name` nulo (nota e comentário ficam) |

Preço, status e datas ficam: o faturamento não muda. `customer_name`/`customer_phone` continuam
`NOT NULL` de propósito — anular exigiria revisar todo leitor dessas colunas. "Removido" passa pelo
mutator (`Phone::format()` devolve o próprio texto quando não há dígito) e o `wa.me` não monta link
para ele. **Não use string vazia**: o `format()` a transforma em `null` e o `NOT NULL` estoura.

## O de sempre (aparelho lembrado)

Quem volta para agendar ou pedir **no mesmo aparelho** vê, no primeiro passo do assistente, até dois
atalhos: **"Repetir o da última vez"** (o último não cancelado) e **"O de sempre"** (a combinação mais
frequente entre os últimos 10, só se aconteceu 2+ vezes e é diferente do último). Um toque preenche
serviço, profissional e unidade — ou o carrinho com as quantidades e a unidade — e pula para a data
(ou para "Como receber", quando o negócio entrega: o endereço nunca é lembrado). **A ordem dos passos
não muda**, e quem é novo não vê nada diferente.

| Peça | Papel |
|---|---|
| `customer_devices` | `customer_id`, `token_hash` (sha256, `unique`), `trusted`, `last_used_at`, `expires_at` |
| `appointments.customer_device_id` | de qual aparelho veio o agendamento (`nullOnDelete`) |
| `customers.shortcut_link_version` | torna o link pessoal de uso único |
| `CustomerDeviceService` | emitir, reconhecer, esquecer, montar os atalhos, link pessoal |
| `PublicSite\DeviceController` | "Não é você?" e as duas rotas do link pessoal |
| `ReturningShortcuts.vue` | os atalhos no primeiro passo de `Booking.vue` e `Order.vue` |
| `resources/js/remembered.js` | nome, telefone e e-mail no `localStorage` do próprio aparelho |

### A regra que não pode quebrar: o aparelho só vê o que foi feito nele

O cookie é emitido depois de `book()`/`place()` pelo site, para o cliente resolvido **pelo telefone
digitado**. Se o atalho mostrasse o histórico inteiro desse cliente, bastaria agendar com o telefone de
outra pessoa para ganhar um aparelho "reconhecido" como ela e ver o primeiro nome e o que ela contrata.
Por isso existem dois tipos de aparelho:

| Aparelho | Como nasce | Atalhos e nome vêm de |
|---|---|---|
| `trusted = false` | agendamento ou pedido pelo site | **só** os agendamentos com `customer_device_id` deste aparelho; nome = o digitado neles |
| `trusted = true` | link pessoal que o **dono** mandou pelo WhatsApp | o histórico do cliente naquele negócio; nome = o do cadastro |

`CustomerDeviceTest::test_typing_someone_elses_phone_never_reveals_their_history` trava isso. Não troque
o filtro por `customer_id` sozinho.

### Cookie e token

- `marcai_aparelho`: `httpOnly`, `secure`, `SameSite=Lax`, 180 dias, **por host** (domínio nulo; o
  `SESSION_DOMAIN` vazio garante que cada negócio tem o seu). O servidor guarda **só o hash**.
- `recognize()` confere validade **e** que o cliente do token é do tenant do `TenantContext`: cookie de
  outro negócio nunca vale, nem para ser esquecido.
- O token é emitido **no controller público** (`BookingController::confirmed()`), não dentro do
  `book()`: criação pelo painel (`RecurrenceService`) nunca emite. Caminho novo de criação pelo site
  precisa chamar `rememberBooking()`.
- Mesmo cliente de novo: renova o prazo do mesmo token. Telefone de outra pessoa no mesmo aparelho:
  o token anterior é apagado e nasce outro — aparelho compartilhado fica com quem agendou por último.
- Remover o cliente (`CustomerService::delete`) apaga os aparelhos na hora. O `marcai:purgar` apaga os
  vencidos e os de cliente removido.

### O que vai para o navegador

A prop `returning` leva **só** `first_name` e, em cada atalho, `service`/`professional`/`location`
(id e nome) ou `items` (id, nome, quantidade), com o **preço de hoje** e `warnings`. Nunca telefone,
e-mail, datas, observações nem histórico. Nome e telefone chegam preenchidos no passo de dados porque
o **próprio navegador** guardou o que a pessoa digitou (`remembered.js`, `localStorage`); o servidor não
devolve esses dados. Sem `returning`, o front apaga o que tiver guardado.

Item que não existe mais ou está inativo cai fora com um aviso curto; sem serviço (ou sem nenhum
produto) o atalho some. Profissional que não faz mais o serviço (catálogo, "lista vazia = tudo") ou não
atende mais na unidade também cai fora. O atalho **só preenche escolhas**: dia e horário continuam
vindo do `AvailabilityService` pelo fluxo de sempre, e o `book()` reconfere tudo dentro do lock.

### Recusa: esquecer depois, não desmarcar antes

Não há checkbox no formulário — a mesma razão de não haver checkbox de consentimento no agendamento
(*Paginas legais e LGPD*), e quem é novo não pode perceber diferença. A confirmação avisa
("Da próxima vez, este aparelho lembra de você") com **"Não lembrar"**, e o primeiro passo tem **"Não
é você?"**. Os dois apagam o token no servidor, o cookie e o `localStorage` na hora.

### Link pessoal: `{atalho}`, de uso único

Para quem foi agendado pelo painel e nunca usou o site. O placeholder monta
`/atalho/{customer}?v={versão}&expires=…&signature=…` (assinatura **relativa**, 30 dias), só quando o
modelo do negócio usa `{atalho}` — senão nem consulta o cliente. **Está no modelo padrão**, no fim, como
"Para marcar de novo com um toque: {atalho}" (ou "Para pedir de novo…" em pedidos,
`WhatsAppMessage::SHORTCUT_SENTENCES`). Sem cliente ligado ao agendamento não há link, e a frase inteira sai
da mensagem (`withoutEmptyShortcut()`), para não sobrar "com um toque:" vazio. Os padrões antigos, sem a
frase, continuam reconhecidos por `isDefault()`.

- **Uso único**: abrir incrementa `customers.shortcut_link_version`, e todos os links já enviados para
  aquele cliente morrem. Link encaminhado depois de usado não reconhece ninguém.
- **Dois passos por causa da prévia do WhatsApp.** O aplicativo do dono busca a URL para montar a
  prévia; se o GET gastasse o link, ele chegaria morto. O GET só guarda o pedido na **sessão** e
  redireciona para `/`; a página, **com JavaScript**, faz `POST /atalho/confirmar`, e só aí o aparelho
  é emitido (`trusted`). Robô de prévia não roda JavaScript nem compartilha a sessão.
- Link inválido, vencido, de outro negócio ou já usado: redireciona para `/` sem dizer nada.

## Clube (assinatura do cliente do negócio)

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

## Módulos do negócio (ligar e desligar)

Configurações → Módulos (só o dono): Clube, Promoções, Comunicados para a equipe, A receber e Avaliações.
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

## Comunicados

Dois remetentes, o mesmo formato:

| Quem envia | Tela | Para quem | Middleware |
|---|---|---|---|
| Administrador (a plataforma) | `/admin/comunicados` | donos, ou donos e equipe, opcionalmente só de um `TenantMode`; ou os **vendedores** | `admin` — vendedor toma 403 |
| Dono do negócio | `/painel/comunicados` | toda a equipe ou pessoas escolhidas | `tenant.owner` — funcionário toma 403 |

Quem recebe fica sabendo por toast + sino (Reverb), por Web Push e pela lista do sino. Toast, item
do sino e notificação do sistema **abrem a mesma modal** (`AnnouncementModal.vue`), que marca como
lido. `AnnouncementAudience` guarda o público (`Donos`, `DonosEEquipe`, `TodaEquipe`, `Escolhidos`).

### O model não usa `BelongsToTenant`

`announcements.tenant_id` é **nulo** no comunicado da plataforma. O global scope de
`BelongsToTenant` o esconderia de todo painel. Por isso as consultas têm escopo explícito no
`AnnouncementService`, como o `TeamService` faz com `User`:

- quem **envia** consulta por `sent($tenant)` (`platform()` ou `ofTenant($id)`), e as rotas recebem
  `int $announcement` — com binding, `/painel/comunicados/{id de outro negócio}` abriria o registro;
- quem **recebe** consulta por `received($user)`, que faz join com `announcement_recipients` pelo id
  do usuário. Abrir ou marcar como lido o comunicado de outro dá **404**.

### Destinatários gravados no envio

`announcement_recipients` (`unique(announcement_id, user_id)`, `read_at`) é gravado na hora de
enviar, por `AnnouncementService::recipientsFor()`. Isso responde "quem leu", e quem entra depois
**não** recebe aviso antigo. Só usuários **ativos**; na plataforma, só de negócio ativo.

O dono só escolhe funcionário do próprio negócio: `user_ids.*` passa por
`Rule::exists('users')->where('tenant_id', …)->where('role', Funcionario)->where('active', true)`,
e o `recipientsFor()` filtra de novo pelo tenant do `TenantContext`.

**Não se edita depois de enviado, só se remove** (soft delete). O aviso já saiu por push e toast com
o texto original; editar faria o sino mostrar uma coisa e o celular de cada um ter recebido outra.
Remover some do sino de quem recebeu, porque `received()` respeita o soft delete do comunicado.

O remetente vê "lido por X de Y". O dono vê **quem** leu; o administrador vê só a contagem — o nome
de quem trabalha num negócio é dado desse negócio.

### Canal por usuário, não por tenant

O evento `AnnouncementPublished` sai em `private-tenant.{id}.user.{userId}.announcements`, um canal
por destinatário (`AnnouncementChannels::user()`). O canal do tenant não serve: ele recusa
funcionário ligado a profissional, e comunicado para "pessoas escolhidas" não pode ir para quem
não foi escolhido. A autorização em `channels.php` confere **três** coisas: o tenant do contexto é
o do canal, o usuário é o do canal, e o usuário pertence ao tenant e está ativo. O payload leva só
título, trecho e remetente; o corpo inteiro vem do servidor.

O push usa `WebPushService::sendToUsers()` (listener `SendAnnouncementPush`, `ShouldQueue`), com
`url` = `/painel/avisos/{id}`: essa rota confere que a pessoa é destinatária e redireciona para
`/painel/dashboard?comunicado={id}`, e a modal abre ali.

### O sino junta duas fontes

A prop compartilhada é **`inbox`** (`unread`, `items`, `open`, `highlight`), montada em
`HandleInertiaRequests` só para usuário do tenant atual. **Não** se chama `announcements`: as telas de
lista do dono e do admin já têm uma prop com esse nome, e a da página sobrescreveria a compartilhada —
o sino da tela de Comunicados ficaria vazio.

O histórico de agendamento continua no `localStorage` (`notifications.js`); comunicado vem do
servidor, para aparecer em qualquer aparelho. O contador soma os dois, e "Limpar" só apaga o local.
Toast de comunicado **não** vai para o histórico local, senão contaria duas vezes.

`highlight` abre a modal sozinha no próximo carregamento (`inbox.highlight`). Abrir marca como lido,
então ela aparece **uma** vez. O seeder cria comunicados **sem** destaque: com destaque, a modal
abriria no primeiro login local e ficaria na frente do teste de navegador.

Corpo em texto puro com `whitespace-pre-line` — **nunca** `v-html`, que abriria XSS entre negócios.
O link passa por `App\Rules\SafeLink`: caminho relativo (`/painel/...`, sem `//` nem `/\`) ou
`https://`. Relativo vira `<Link>` do Inertia; `https` abre em outra aba com `rel="noopener noreferrer"`.

### Imagens anexadas

Até **4 imagens** por comunicado — JPG, PNG, WEBP ou GIF (print de tela, foto, GIF animado), **4 MB
cada** (`StoreAnnouncementRequest::MAX_ATTACHMENTS` / `MAX_ATTACHMENT_KB`). Os números cabem no
`post_max_size = 20M` do `php.prod.ini`; aumentar um sem o outro faz o upload morrer antes do Laravel.
Tabela `announcement_attachments`, componente `AttachmentPicker.vue` no formulário e
`AnnouncementAttachments.vue` na modal e nos detalhes.

- **O arquivo fica no disco `local` (privado), nunca no `public`.** Print de tela de um negócio é dado
  dele; em `/storage/...` qualquer um com o link abriria. Três rotas servem o arquivo, cada uma com a
  mesma pergunta de acesso da tela correspondente:

  | Rota | Quem | Confere |
  |---|---|---|
  | `/painel/avisos/{id}/anexos/{anexo}` | quem recebeu | `findForRecipient()` — 404 para quem não é destinatário |
  | `/painel/comunicados/{id}/anexos/{anexo}` | o dono que enviou | `findOrFail($id, $tenant)` |
  | `/admin/comunicados/{id}/anexos/{anexo}` | o administrador | grupo `admin` (vendedor 403) |

  O anexo é buscado **dentro** do comunicado (`attachment($announcement, $id)`): o id de um anexo de
  outro comunicado dá 404.
- **SVG não entra** (`mimes`, não `image`): SVG carrega script. A resposta leva o `mime` detectado pelo
  conteúdo no upload, `X-Content-Type-Options: nosniff` e `Cache-Control: private`.
- Comunicado removido (soft) some com as imagens para quem recebeu, porque `received()` respeita o soft
  delete. **O `marcai:purgar` apaga os arquivos** varrendo `announcements/{id}` cujo comunicado não existe
  mais (`purgeOrphanFiles()`) — assim cobre tanto o comunicado purgado quanto o que sumiu em cascata
  quando um **negócio** foi apagado em definitivo, caso em que nenhum evento de model roda.
- Se a gravação falhar no meio do `publish()`, os arquivos já salvos são apagados antes de relançar o erro.
- Push e toast **não** levam imagem: o aviso chama para abrir, e a modal carrega do servidor.

`\n` digitado (barra e n) vira quebra de linha em `prepareForValidation()`. Pelo formulário a quebra
sempre foi real; a barra literal aparece quando o texto vem colado de outro lugar ou de script.

## Área do vendedor: avisos e materiais

**Avisos.** O público `AnnouncementAudience::Vendedores` (só no comunicado da plataforma) manda para os usuários
`Vendedor` ativos — que não têm `tenant_id`. A prop `inbox` também é montada para o vendedor no domínio central
(`HandleInertiaRequests`), com prefixo `/admin/avisos`; o `AdminLayout` mostra `SellerInbox.vue` e o mesmo
`AnnouncementModal`. Cada item leva `read_url`, e `announcements.js` usa ele para marcar como lido — não fixe
`/painel/avisos` em código novo. Vendedor não tem canal de socket nem push: o aviso aparece no próximo acesso
(com destaque, abre sozinho). `AnnouncementPublished` só vai para quem tem tenant.

**Materiais.** `/admin/materiais` (grupo `sales`: administrador e vendedor) lista as cartilhas e apresentações de
`MaterialService::CATALOG`, guardadas em `storage/app/private/materiais` (disco `local`, volume `storage_data` em
produção). Não passam pelo git nem pela imagem: quem publica é `scripts/publicar-materiais.sh`, rodado na
máquina que gerou os arquivos em `docs/`. Só as cartilhas "Conheça" (sem preço) têm link público,
`/materiais/{chave}` no domínio central; Planos (com preço), apresentações e a Cartilha do vendedor (comissão)
exigem login. Material novo entra no `CATALOG` e na lista do script. O script sobrescreve os mesmos nomes (o disco não
cresce a cada publicação), e o backup diário **não** copia `materiais/` — os arquivos se regeram a partir de `docs/`.

## Prospecção (lista, página de demonstração e mensagem pronta)

`/admin/prospeccao` (grupo `sales`: administrador e vendedor) é onde se aborda quem ainda não é cliente. Cada pessoa vê
**só a própria lista** (`prospects.user_id`); o administrador vê todas, com "Na lista de …". As rotas recebem `int $prospect`
e passam por `ProspectService::findOrFail($user, $id)`: id de outra pessoa dá 404.

| Peça | Papel |
|---|---|
| `prospects` | negócio, WhatsApp (`Phone::normalize`), Instagram (só o @, `Prospect::normalizeInstagram`), cidade, segmento, `ProspectStatus`, retomadas |
| `App\Support\DemoTemplates` | por segmento: modo, cor, horários e serviços ou produtos de exemplo |
| `ProspectService` | importar, achar repetido, criar a página, mensagem, fila, enviada, virou cliente, vencer |
| `tenants.demo_expires_on` | marca a página de demonstração de prospecção (`Tenant::isProspectDemo()`) |
| `users.prospect_messages` | mensagens próprias de cada pessoa; nulo = padrão (`DEFAULT_MESSAGES`) |
| `marcai:demos-vencidas` | 03:50: desativa a página que passou do prazo (`DEMO_DAYS` = 14) |

- **Importar** aceita uma linha por contato em qualquer ordem (`parseLine()` acha o telefone e o @, ou o link do
  Instagram, e o resto vira o nome) **e** o texto copiado do Google Maps, em que cada negócio ocupa várias linhas:
  `parseText()` abre um bloco a cada linha com cara de nome e junta nele o telefone e o Instagram das linhas seguintes,
  ignorando nota, categoria, endereço, horário e plus code (`isNoise()`). Linha de nome logo depois de outra sem contato
  (até 3 linhas) é categoria, não negócio. Bloco sem contato volta em `invalid`. Não há raspagem do Maps: quem copia é a pessoa. Repetido não entra: mesmo telefone ou @ na lista de alguém (a mensagem diz se é
  da própria lista ou de outra pessoa, sem dizer de quem) ou telefone de um cliente que já usa.
- **A página de demonstração é um tenant de verdade**, `is_demo = true`, sem dono (`TenantService::create()` só cria o
  usuário quando vem `owner_name`), fuso pelo DDD, e some da lista de Clientes, das métricas, do relatório de avaliações e
  do aviso de cliente novo no Telegram (`whereNull('demo_expires_on')`). A página pública mostra a faixa "página de
  demonstração" (`tenant.demo_page`). Trocar o segmento refaz serviços e horários (`applyTemplate()`).
- **Cada item de exemplo tem foto** (5º campo do item em `DemoTemplates`): 54 fotos do Unsplash (licença livre, sem
  crédito obrigatório), 900×900, versionadas em `resources/demo-photos/`. Elas são **compartilhadas**: `DemoTemplates::photoPath()`
  copia uma vez para `storage/app/public/demo-photos/` e todo serviço aponta para o mesmo arquivo. Por isso o `ServiceService`
  nunca apaga arquivo de `demo-photos/` (`DemoTemplates::isShared()`): quando o dono troca ou remove a foto de um serviço, só o
  vínculo muda. Item novo em template leva foto nova na pasta; o `ProspectTest` falha se faltar. A migration 000065 pôs as
  fotos nas páginas que já estavam no ar (só onde o serviço tinha o nome do modelo e estava sem foto).
- **Arena e quadras usa unidades como quadras**: a chave `locations` do template (`[nome, referência]`) cria os locais e liga
  `locations_enabled`, então cada quadra tem a própria agenda e o assistente começa por "Escolha o local". Trocar para um
  segmento sem `locations` apaga os locais e desliga o recurso. Psicologia e Nutrição são agenda comum, com 4 horas de
  antecedência mínima (`min_notice`) e sem prontuário: dado de saúde não entra no Marcaí.
- **Manicure a domicílio** (`unhas-domicilio`): o template leva `areas` (`[nome, minutos, taxa]`) e `place` (`ServicePlace`);
  `applyTemplate()` cria as regiões, liga `home_service_enabled` e grava o `place` dos serviços. Trocar para um segmento sem
  `areas` apaga as regiões, desliga o recurso e volta os serviços para "No local". A categoria do Maps com manicure e
  "domicílio" cai nele antes de `unhas`.
- **Crossfit e funcional** (`crossfit`): o 7º campo de um item do template é a vaga da turma (`services.capacity`); WOD, funcional e
  aula experimental nascem como turma, e o personal no box é individual. As fotos são as do `personal`, reaproveitadas. A aula em grupo
  da Arena também é turma (4). A categoria do Maps com crossfit, cross training ou funcional cai nele antes de `personal`.
- **Tatuagem e piercing**: o 6º campo de um item do template é o `QuoteForm` do serviço; "Tatuagem sob medida" nasce sem preço e
  pedindo orçamento (ver *Orçamentos*), e flash e piercing agendam direto. Sem chave Pix, a página de demonstração não pede sinal.
- **Mensagens em variações** (`App\Support\ProspectMessages`): `users.prospect_messages` guarda uma **lista** de variações
  `{kind, channel (any|whatsapp|instagram), niche (nulo = todos), text}`; nulo = `defaults()`. Para cada contato e canal,
  `pick()` fica com as mais específicas (segmento vale 2, canal vale 1) e alterna entre elas pelo id do contato, para as
  mensagens não saírem iguais. Caso sem variação cai no padrão. O formato antigo (`{tipo: texto}`) ainda é lido
  (`fromLegacy()`). `format()` manda `messages.whatsapp` e `messages.instagram`, e a fila troca o texto pelo canal.
  `{exemplo}` vem do `example` de cada template ("marcar um corte"), `{itens}` é "serviços"/"produtos" e `{sair}` é
  `OPT_OUT_SENTENCE`, que está no fim de todas as mensagens frias padrão.
- **Pediu para não receber** (`ProspectStatus::NaoContatar`, fechado): mudar para ele grava em `prospect_opt_outs` só o
  **HMAC** (chave do app) do telefone e do Instagram, tira da fila e desativa a página de demonstração (`optOut()`);
  voltar para outro status desbloqueia e reativa a página se ainda estiver no prazo (`optIn()`). `duplicateReason()`
  recusa contato bloqueado para **toda a equipe** (criar, editar, importar), sem acusar o próprio contato na edição. Quem
  pede a página grátis pelo site com um número bloqueado e sem contato na lista conta como um novo pedido: desbloqueia.
  Trocar o `APP_KEY` invalida a lista. A política de privacidade (seções 2 e 3) descreve isso e o legítimo interesse.
- **Importar do Google Maps** também acha o segmento (`nicheFromCategory()`, pela primeira parte das linhas com "·" e,
  sem ela, pelo nome; `CATEGORY_PATTERNS`, do mais específico ao mais geral) e a cidade (`cityFromAddress()`, ", Cidade - UF").
  O segmento e a cidade escolhidos na tela valem só para quem não tiver.
- **Limite de 40 tenants novos por semana** (`NEW_PAGES_PER_WEEK`, contando todos os criados em 7 dias): cada subdomínio
  pede um certificado ao Let's Encrypt na primeira visita, e o limite deles é 50 por domínio por semana. A prévia do link
  no WhatsApp já conta como visita. Não aumente sem trocar para certificado curinga.
- **O envio é do dedo de quem prospecta**, como todo o resto (`wa.me`, ou `ig.me/m/@` com o texto copiado). A fila
  (`queue`) junta a primeira mensagem de quem tem página e as retomadas do dia (`FOLLOW_UP_AFTER_DAYS` = 3 e 5 dias,
  depois sai da fila). `POST …/enviada` grava o envio e ignora um segundo clique no mesmo minuto. A tela avisa a partir de
  `DAILY_SEND_TIP` envios no dia: muita mensagem igual para quem não tem o número salvo faz o WhatsApp bloquear o número.
- **Tornar cliente** (`convert()`) transforma a própria página em cliente (`is_demo` falso, sem prazo), cria a assinatura
  com o parceiro do vendedor (o `partner_id` enviado por vendedor é ignorado) e leva para a edição do cliente, onde se
  cria o acesso do dono. A partir daí o aviso de cliente novo sai no Telegram normalmente.
- **Abriu a página:** o `PublicLayout` faz `POST /demonstracao/visita` (só em página de demonstração, sem login, fora de
  robô) e `recordDemoView()` soma em `prospects.demo_views`, uma vez por sessão a cada `VIEW_WINDOW_MINUTES`. Não conta:
  prévia de link (o robô do WhatsApp não roda JavaScript, e o user agent de robô é recusado também no servidor), quem está
  logado e o aparelho da equipe — o cookie `marcai_equipe` (`TeamDevice`, fora da criptografia, domínio
  `.{central_domain}`) é gravado pelo middleware `team.device` em toda tela do admin e do vendedor. A sessão é por host,
  então "logado" sozinho não serviria: o vendedor não está logado no subdomínio da demonstração. Em `localhost` o cookie
  não atravessa subdomínios e a própria visita conta. **Antes da primeira mensagem (`contacted_at` nulo) nada conta**, nem
  abertura nem teste: só a equipe tem o link. Em produção, 15 páginas "abriram" em dois blocos de 3 minutos, uma
  "antes" do envio — era a equipe conferindo os links pelo celular. Quem abriu sobe na fila de retomada, e o Telegram
  avisa na primeira abertura (`demoViewedAlerts()`). Cada abertura grava o aparelho em `prospect_views` ("Safari no
  iPhone"); o cartão mostra as 10 últimas. Verificador automático de link costuma aparecer como computador ou Linux. O Telegram
  avisa juntando a rodada numa linha só, por dono do contato, e sem "contatos
  de" quando o dono é o administrador.
- **Já usa outro sistema** (`uses_other_system`, `current_system`): a primeira mensagem passa a ser a `switch`, que compara
  com a lista `{diferenciais}` (`ProspectService::pitch()`, por modo). A mesma lista aparece na página de demonstração, num
  quadro que o dono abre, com "Quero assim no meu negócio" para o WhatsApp de quem prospectou (`users.phone`, senão
  `app.contact_phone`) — `tenant.demo`, montado por `demoProps()` só em página de demonstração.
- **Sem WhatsApp** (`whatsapp_invalid`): sai da fila de WhatsApp (se tiver Instagram, segue por lá) e volta ao normal quando
  o telefone muda. Sem Instagram, vira **Contato inválido** (`ProspectStatus::Invalido`, fechado como Fechou e Sem interesse);
  corrigir o telefone devolve para Para contatar ou Mensagem enviada. O formulário de edição sempre manda o status, então
  só conta como escolha da pessoa o status **diferente** do atual (`$statusChosen`).
- **O que testaram:** o cartão lista os 5 últimos agendamentos ou pedidos da página (`demoTests()`).
- **Abrir agenda:** `POST /admin/prospeccao/{id}/agenda` devolve o mesmo link assinado de 60 s do suporte
  (`panel.impersonate`), agora também para o **vendedor dono do contato** (`canEnterDemo()`; o administrador continua
  entrando em qualquer cliente). A página de demonstração ganha um dono provisório na primeira entrada
  (`ensureDemoOwner()`, sem e-mail nem telefone, senha aleatória); o "Tornar cliente" e a edição do cliente trocam esse
  dono pelo de verdade (`syncOwner()` atualiza o primeiro dono). Sair do painel de uma demonstração volta para a Prospecção.
- **A lista se atualiza sozinha** a cada 60 s e ao voltar para a aba (`router.reload` de `prospects`, `queue` e `metrics`),
  só com a aba visível e sem janela aberta. A fila de envio mantém o contato da vez e o texto que a pessoa estava
  editando quando a lista chega de novo — sem isso, a atualização apagaria a mensagem no meio da edição.
- **Testou a página** (`ProspectStatus::Testou`): o listener `MarkProspectTested` (de `AppointmentCreated`, que só sai do
  site) grava `tested_at` e, se o contato estava em Para contatar, Mensagem enviada ou Testou, muda para Testou e põe na
  fila do dia, em primeiro lugar, com a mensagem `tested` (`{teste}` = o último agendamento ou pedido). Enviar tira da fila
  até um novo teste.
- **Planos e valores na mensagem:** `tested` e `follow_up` levam `{planos}` (`ProspectService::plansUrl()`,
  `/?origem=prospeccao#planos`): a landing abre já nos planos (o `Welcome.vue` rola até `#planos` depois de montar, porque o
  conteúdo nasce depois do carregamento) e o funil conta a visita na origem **Prospecção**. A primeira mensagem não leva preço.
- O Telegram avisa quando alguém **agenda ou pede na página de demonstração** (`demoTestedAlerts()`, uma vez por página),
  e o resumo diário traz quantas mensagens de prospecção saíram e quantos estão em conversa.

### Página grátis pelo site (`/pagina-gratis`)

O dono do negócio monta a própria página de demonstração, sem prospecção ativa: `FreePageController` (domínio central) →
`ProspectService::requestFromSite()`. O contato nasce com `prospects.source = ProspectSource::Site`, status Para contatar e
**`contacted_at` já preenchido** (foi ele que pediu: aberturas e testes contam desde o início), e a fila mostra a mensagem
`requested` em primeiro lugar (`nextKind()` = `requested`; enviar vira Mensagem enviada como a primeira mensagem). Fica na
lista do administrador, ou do vendedor quando o link traz `?vendedor={id}` (só vendedor ou administrador ativo; outro id cai no
administrador). Cada vendedor copia o próprio link em **Meu link de página grátis**, na Prospecção.

Freios: `throttle:free-page` (3 por hora e 6 por dia por IP, erro no campo `name`), campo armadilha `website`, telefone
obrigatório (`BrazilianPhone`), repetido (mesmo telefone ou @, ou cliente que já usa) não cria nada e responde só "já temos o seu
contato" — **nunca** devolve o link de uma página existente, senão qualquer um digitando o número de outra pessoa a acharia.
Páginas pelo site têm cota própria (`SITE_PAGES_PER_WEEK` = 15, dentro das 40 da semana): um robô não consome as páginas dos
vendedores; esgotada, o contato entra sem página. O funil conta `FunnelEvent::PaginaPedida` (servidor, pela origem enviada no
formulário) e o Telegram avisa cada pedido (`site-request:{id}`, sem o telefone). A política de privacidade (seções 2 e 3)
descreve esses dados e a base legal. A landing leva para lá no herói e no fechamento.

Toda página de negócio passou a ter `og:title`, `og:description` e `og:image` (o ícone do app com a marca, `/app-icon-512.png`),
para o link aparecer com nome e logo na prévia do WhatsApp.

## Limites contra abuso

Três portas abertas sem login recebem freio. Cada um tem teste em `SecurityLimitsTest`.

### Login: `App\Support\LoginThrottle`

| Regra | Valor |
|---|---|
| Senha errada por login + IP | 5, depois bloqueia **mesmo com a senha certa** |
| Duração do bloqueio | 1 min, e dobra a cada novo bloqueio em 24 h (2, 4, 8…), até 60 min |
| Tentativas por IP, qualquer login | 20 em 10 min |
| Senha certa | zera tentativas, bloqueio e contagem daquele login |

O bloqueio é por **login + IP**, de propósito: quem tenta a senha do dono de outro lugar não tranca
o dono do lado de fora. Cada bloqueio entra em `LoginThrottle::EVENTS_KEY` no cache, com o login
mascarado (`ad***@dominio`, `***0001`), e o `PlatformDigestService::alerts()` manda para o
Telegram na rodada seguinte do `marcai-health`. Esse aviso **não** passa pela `telegram_notices`:
o `Cache::pull` já garante que sai uma vez só.

### Agendamento e pedido público

| Rota | Limite |
|---|---|
| `POST /agendar`, `POST /pedido` | `throttle:public-booking` — por negócio: 8 por IP em 10 min, 30 por IP no dia e 5 por telefone na hora. Por negócio porque operadora de celular põe muita gente atrás do mesmo IP (CGNAT) |
| `GET /disponibilidade` | `throttle:public-lookup`, 120/min |
| `GET /agendamento/{code}`, `GET /avaliacao/{code}` | `throttle:public-page`, 60/min |
| `POST /avaliacao/{code}` | `throttle:review-submit`, 10/min |

**Nunca use `throttle:N,M` numérico.** Sem nome, o Laravel conta todas as rotas com limite numérico numa chave só por IP:
quem consultava horários 60 vezes tomava 429 ao abrir a confirmação, e no celular (CGNAT) isso somava gente diferente. Os
limites simples ficam em `AppServiceProvider::ROUTE_LIMITS` (nome → por minuto), com a chave **nome + rota + negócio + usuário
ou IP**, então uma rota não gasta a cota da outra. Limite novo entra ali; `SecurityLimitsTest::test_no_route_uses_a_numeric_throttle`
quebra se alguma rota voltar ao formato numérico.

A recusa do `public-booking` volta como erro em `start_time`, não como página 429, para aparecer
dentro do assistente. Os dois formulários também têm um campo escondido `website` (armadilha para
robô): `StoreAppointmentRequest` e `StoreOrderRequest` o validam com `prohibited`. Ele fica **no fim
do `<form>`**, fora da tela, com `tabindex="-1"` e `aria-hidden`. Não troque por `display:none`:
alguns robôs pulam campo invisível.

### Logo sem SVG

O upload de logo aceita JPG, PNG e WEBP. SVG carrega script e o logo é servido em `/storage/...`
no mesmo domínio do painel — seria XSS entre visitante e dono. Mesma regra de
*Comunicados → Imagens anexadas*.

## Acessos e online (administrador)

`/admin/acessos` (só administrador; vendedor toma 403) tem duas abas: **Online agora** e **Registro de
acessos**. A lista de clientes do admin mostra ainda o **último acesso da equipe** de cada negócio
(`users.last_seen_at`, o mais recente entre dono e funcionários).

### Online agora: aviso da aba + socket só para o admin

| Peça | Papel |
|---|---|
| `resources/js/presence.js` | toda aba avisa `POST /presenca` ao abrir, a cada 60 s, ao navegar e ao voltar para a aba; `sendBeacon` em `/presenca/sair` ao fechar |
| `PresenceService` | guarda as abas numa chave só do cache (`presence:tabs`), com lock; aba sem aviso há 150 s sai |
| `PresenceChanged` | evento em `private-platform.presence` que leva **só as contagens** (`users`, `visitors`), nunca nome: a tela de Acessos recarrega a prop `online` e o contador do topo troca o número |
| `OnlineIndicator.vue` | ícone com o número de pessoas com login no cabeçalho do `AdminLayout`, só para administrador (prop compartilhada `onlineNow`, nula para vendedor e para quem está num negócio); leva para `/admin/acessos` |
| `marcai:online` | scheduler a cada minuto: tira quem fechou sem avisar (celular não manda o `pagehide`) e avisa a tela |

Quatro decisões:

1. **Não é canal de presença do Reverb.** Nele todo membro recebe a lista dos outros: um dono veria os
   funcionários dos outros negócios. O canal privado só autoriza administrador ativo **no domínio
   central** (`channels.php`), e o evento carrega só as duas contagens: quem busca a lista com nomes é o HTTP, com login.
   Quem escuta o canal sai com `stopListening(evento, função)`, nunca com `leave()`: o Echo é um só para a
   página inteira, e o `leave()` da tela de Acessos desligava também o contador do topo.
2. **Visitante não é identificado.** Sem login, a aba vira só contagem por negócio (e "Site do Marcaí").
   O caminho da página não aparece na tela — a confirmação tem o código do agendamento na URL.
3. **Só avisa quando muda** (`differs()`): entrou, saiu, trocou de tela, foi para segundo plano. Batida
   igual não gera evento, então a tela do admin não entra em laço recarregando a si mesma.
4. **Robô não conta.** `navigator.webdriver` e user agent de robô não mandam aviso — inclusive o teste de
   fumaça, que por isso manda o aviso na mão pelo `request` do Playwright.

`/presenca` e `/presenca/sair` ficam fora do CSRF (o `sendBeacon` não manda cabeçalho), com
`throttle:presence` por sessão, não por IP (CGNAT). O pior que um pedido forjado faz é aparecer como
visitante. `last_seen_at` é gravado no máximo a cada 5 minutos e **não** quando é o suporte dentro do
painel do cliente (`impersonator`), senão o dono pareceria ativo.

### Registro de acessos: `AccessLogService::record()`

| Evento | Onde nasce |
|---|---|
| Entrou, Saiu | `LoginController::store()` / `destroy()` |
| Senha errada, Bloqueado por tentativas | `store()`; o bloqueio é a tentativa em que `LoginThrottle::failed()` devolve `true` |
| Acesso recusado | login certo, mas inativo, host errado ou papel sem acesso ao domínio central |
| Suporte entrou/saiu do painel | `ImpersonationController`, com o administrador em `actor_id` |

Cada linha guarda IP, aparelho legível (`UserAgent::describe()`, "Chrome no Android") e o user agent
cru. Login digitado vai **mascarado** (`LoginThrottle::mask()`), inclusive quando não existe usuário.
Gravar nunca derruba o login: `record()` tem `try/catch` e devolve `null`.

**Retenção: 6 meses** (`RETENTION_MONTHS`), o prazo do art. 15 do Marco Civil. `marcai:saude --limpar`
(03:45) apaga o que passou. A política de privacidade diz isso nas seções 2, 5 e 7 — mudou o prazo,
mude o texto junto.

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
- **Retenção de 12 meses** (`RETENTION_MONTHS`), apagada pelo `marcai:saude --limpar`. A política de privacidade (seções 2 e 5)
  diz isso.
- Mudança feita com `->update()` em query (sem model) **não** passa por evento e não aparece. Para algo que precisa de
  histórico, altere pelo model. O `DatabaseSeeder` desliga a auditoria (`AuditService::disable()`).
- Teste que precisa do nome do comando usa o trait `WithConsoleEvents`: sem ele o Laravel não dispara `CommandStarting` em teste.

## Funil da landing (administrador)

Aba **Funil** em `/admin/acessos?aba=funil` (7, 30 ou 90 dias) e um cartão na Visão geral: visitas na
landing → cliques em "marcar apresentação" → apresentações marcadas, mais os cliques no WhatsApp, por dia e
por origem. `FunnelService` concentra tudo; a tabela `funnel_daily` guarda **só totais**
(`unique(date, source, event)`), nunca IP, sessão ou user agent.

| Etapa | De onde vem |
|---|---|
| Visita, clique em apresentação, clique no WhatsApp | `resources/js/funnel.js` na `Central/Welcome.vue` → `POST /funil` (só domínio central, fora do CSRF, `throttle:funnel` por sessão) |
| Apresentação marcada | servidor: `BookingController::store()` no tenant de `config('app.sales_slug')` chama `countDemoBooking()` |

Quatro regras:

1. **Apresentação marcada nunca vem do navegador.** O endpoint só aceita as três etapas da landing; senão
   qualquer um inflava a conversão com um `curl`.
2. **A mesma sessão conta uma vez por dia em cada etapa** (`Cache::add` com o sha1 da sessão). Apresentação
   não tem essa trava: cada agendamento conta.
3. **A origem é uma lista fechada** (`FunnelService::SOURCES`): `?origem=` > `utm_source` > referrer
   (instagram, facebook, google, whatsapp; o próprio domínio é "direto"). Valor fora da lista vira "outros",
   para ninguém poluir a tabela. A landing devolve a origem normalizada, guarda no `sessionStorage` e põe
   `?origem=` no link da agenda de apresentação; lá, `rememberSource()` guarda na sessão daquele host, porque
   a sessão é por host.
4. **Robô não conta**: a mesma `isRobot()` do `presence.js` (o Chrome do teste de fumaça se apresenta como
   `HeadlessChrome`). Para conferir à mão no Playwright, use um `userAgent` normal no contexto.
5. **Quem só passou pela landing para entrar no sistema não conta.** O `GET /login` central chama
   `discountLoginVisit()`: devolve a visita do dia daquela sessão (o cache guarda a origem dela) e marca a
   sessão com `LOGIN_MARK`, para ela não voltar a contar. Usuário logado também não conta visita.

Link da bio do Instagram: `https://marcaionline.com.br/?origem=instagram`. A Prospecção usa `?origem=prospeccao`. A landing rola até
qualquer `#id` da URL depois de montar (`#planos`, `#vitrine`, `#gestao`, `#como-funciona`). `#arena`, `#tatuagem`, `#domicilio` e `#sempre` são
abas da seção `#jeito`: a landing abre a aba e rola até a seção.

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

## Agendar uma apresentação pela própria landing

O interessado marca a demonstração **usando o sistema**, não um formulário: a landing aponta para
um cliente normal, cujo único serviço é "Apresentação do Marcaí". A prova e o argumento viram a
mesma coisa, e não existe caminho de código novo para dar defeito.

`php artisan marcai:comercial` cria ou atualiza essa agenda, idempotente. Três regras:

1. **Ela nasce com `is_demo = true`.** Sem isso entraria na contagem de clientes ativos e inflaria
   a faixa de comissão, além de aparecer em "quem já usa" na própria landing.
2. **A landing procura pelo slug de `config('app.sales_slug')`.** Sem cliente ativo com esse slug,
   a seção e o botão do herói somem sozinhos — nada de variável de ambiente apontando para o vazio.
3. **O serviço tem preço zero, que o `formatPrice` mostra como "Gratuito"** — não "R$ 0,00" nem
   "Sob consulta", que soariam como cobrança ou enrolação numa demonstração.

Os horários são os do painel desse cliente, como em qualquer outro: mudar a disponibilidade é
Configurações → Horários, sem deploy.

## Landing page e modo do cliente

`/` no domínio central é a landing comercial, com o contato de `config('app.contact_name')` e
`config('app.contact_phone')`. **Os planos aparecem na landing** (`#planos`, desde 01/10/2026; antes a regra era
nunca mostrar preço), com "o primeiro mês é grátis" e o **Anual** já selecionado. Eles **vêm do Financeiro** (`HomeController` manda os `Plan::active()`), nunca de número digitado
no `Welcome.vue`: mudou o preço no Financeiro, a landing muda junto. O cartão mostra pessoas, unidades e a `description`
do plano, e o botão abre o WhatsApp com o plano e o ciclo escolhidos. "Em todos os planos" só lista o que o Essencial
já tem — Relatórios, acesso por pessoa e comunicados são argumento do Profissional na apresentação de planos.

**A ordem da landing é enxuta de propósito** (reorganizada em 05/10/2026, de 13 blocos e quase 11 telas para 8 blocos e 6):
herói → **Feito para** (botões de segmento que levam à vitrine no modo certo ou à aba certa de `#jeito`) → vitrine em vídeo →
**um painel só** (`#gestao`, abas com uma imagem por vez) → **Feito para o seu jeito de trabalhar** (`#jeito`: Arena, que abre primeiro,
Tatuagem, A domicílio e O de sempre) → **E tem mais** (6 cartões, só o que não aparece em outro lugar) → quem já usa → planos → chamada final. Funcionalidade
nova entra como **aba** de `panels` ou de `ways` no `Welcome.vue`, ou troca um dos 6 cartões; não abra seção nova nem repita o mesmo
argumento em dois lugares. Os prints alternam tema claro e escuro (ver *Material comercial*).

`TenantMode` decide o vocabulário e o fluxo (ver *Modo do cliente*). Três armadilhas já encontradas:

1. **`TenantService::create()` tem lista explícita de campos.** Adicionar coluna no model e no seeder
   não basta — se não entrar nessa lista, o valor some na criação. Já aconteceu com
   `locations_enabled` e com `orders_per_window`.
2. **Janela de produto não é exclusiva.** Em modo produtos a disponibilidade vem de
   `windowsForOrders()`, que conta pedidos contra `orders_per_window`, e não de `slotsForService()`.
   Confundir os dois faz um pedido bloquear a janela inteira.
3. **Rótulo de tela vem de `tenant.labels`**, não de `if` espalhado. Se um texto novo precisa mudar
   entre os modos, adicione a chave no enum.

---

## Padrões de Frontend

### Regra absoluta: NUNCA usar `<table>`

Listagens são sempre cards, e o card é o utilitário `surface-row` — não uma pilha de classes:

```html
<div class="surface-row px-5 py-4">
```

### Superfícies: sombra no lugar de borda

A linguagem visual é **sem borda**. Profundidade vem de sombra suave e raio grande; borda cinza
(`border border-zinc-200`) em card é considerado regressão. Os utilitários estão em
`resources/css/app.css`:

| Utilitário | Onde usar |
|---|---|
| `surface` | bloco de conteúdo — card de formulário, painel, caixa de relatório |
| `surface-row` | item de listagem (o card que substitui a linha de tabela) |
| `surface-quiet` | bloco secundário dentro de um `surface`, com traço interno em vez de sombra |
| `surface-sunken` | fundo rebaixado, tingido com 5% da marca — área de destaque calma |
| `dock` | a barra lateral flutuante, escura e arredondada |
| `glass` | cabeçalho fixo translúcido com `backdrop-filter` |

A sidebar não encosta na borda da tela: é `fixed inset-y-3 left-3 w-[248px] ... dock`, e o conteúdo
compensa com `lg:pl-[272px]`. Ao criar tela nova, herde de `PanelLayout` ou `AdminLayout` — os dois
já trazem dock, `glass` no cabeçalho e o respiro do `main`.

### Tema claro e escuro

O tema **não** é uma varredura de `dark:` pelos componentes — é uma troca de variáveis.
O Tailwind 4 gera toda utilidade de cor como `var(--color-*)`, então redefinir a rampa dentro
de `.dark` vira a interface inteira de uma vez. Isso vive em `resources/css/app.css`:

| Camada | O que faz |
|---|---|
| `@custom-variant dark` | habilita `dark:` para os poucos casos que precisam de ajuste fino |
| `.dark { --color-zinc-* ... }` | inverte a rampa neutra e clareia teal/verde/azul/vermelho de texto |
| `.dark .bg-white` | único override de classe: `bg-white` vira `--surface-1` |
| `.dark .theme-static` | **escape hatch**: restaura a rampa clara |

Três regras:

1. **`--color-white` continua branco de verdade.** `text-white` está em botão teal, no dock e em
   avatar colorido — inverter quebraria os três. Quem muda é só `bg-white`, pela regra dedicada.
2. **Elemento escuro por desenho usa `theme-static`.** O dock, a landing e as páginas de erro são
   escuros nos dois temas; sem `theme-static` o `text-zinc-300` deles vira cinza-escuro sobre preto.
   É por isso que `bg-zinc-900/50` de backdrop virou `bg-black/50` — preto não está na rampa.
3. **Fundo translúcido não pode ser `bg-white/90`.** O modificador de opacidade lê `--color-white`,
   que não inverte, então o cabeçalho público ficava branco no escuro. Use `glass`, que lê
   `--glass-bg`.

O tema é aplicado por um script inline no `app.blade.php` **antes** do CSS, senão a tela pisca
branca a cada navegação. `resources/js/theme.js` guarda a escolha no `localStorage` (com
`try/catch`: aba anônima lança) e, sem escolha salva, segue o `prefers-color-scheme` do sistema.

### Cores do sistema — padrão obrigatório

Paleta **teal + zinc**. Teal é a cor do produto; zinc é a escala neutra (texto, bordas, fundos).

| Elemento | Área do administrador | Painel do cliente e página pública |
|---|---|---|
| Botão primário | `bg-teal-600 hover:bg-teal-700` | `brand-solid` |
| Botão primário desabilitado | `disabled:opacity-60` | `disabled:opacity-60` |
| Botão secundário | `bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50` | idem |
| Focus ring de inputs | `focus:ring-2 focus:ring-teal-500` | idem |
| Aba ativa (badge contador) | `bg-teal-100 text-teal-700` | `brand-soft` |
| Opção selecionada (intervalo, nº de blocos) | `bg-teal-600 text-white border-teal-600` | `brand-solid` |
| Hover em botão de ação (editar, ativar) | `hover:text-teal-600 hover:bg-teal-50` | `brand-hover` |
| Hover em botão destrutivo | `hover:text-red-500 hover:bg-red-50` | idem |
| Estado vazio (ícone) | `brand-soft` no fundo, `brand-text` no ícone | idem |
| Sidebar | `bg-zinc-900` | `secondary_color` do cliente |
| Texto / bordas / fundos | escala `zinc-*` | escala `zinc-*` |

> **NUNCA use `orange`, `indigo`, `violet`, `purple` ou `slate` como cor de sistema.**
> `blue` e `emerald`/`green` são permitidos apenas em badges de tipo e status.
> Vermelho (`red`) só para ação destrutiva.

Hex padrão: primária `#0D9488`, secundária `#18181B`, cinza de fallback `#a1a1aa`.

### Cor do cliente vem de CSS variable, não de classe

`--brand` e `--brand-dark` são definidas em `:root` (teal do sistema) e **sobrescritas** por
`PanelLayout` e `PublicLayout` com as cores do cliente:

```js
const brandStyle = computed(() => ({
    '--brand': tenant.value?.primary_color || '#0D9488',
    '--brand-dark': tenant.value?.secondary_color || '#18181B',
}))
```

Em cima disso, `resources/css/app.css` define utilitários que leem a variável:

| Utilitário | Efeito |
|---|---|
| `brand-solid` | fundo e borda na cor da marca, texto branco, clareia no hover |
| `brand-soft` | fundo com 14% da marca, texto escurecido — badges e fundos de ícone |
| `brand-text` | cor do texto |
| `brand-border` | cor da borda |
| `brand-hover` | aplica cor e fundo da marca só no `:hover` |
| `brand-ring` | anel de foco na cor da marca |

`brand-solid`, `brand-soft`, `brand-text` e `brand-border` são declarados com `@utility`,
então aceitam variantes (`hover:brand-text`, `hover:brand-border`). `brand-hover` e `brand-ring`
são classes CSS comuns e **não** aceitam prefixo de variante.

Regra prática:

- Telas em `Pages/Panel` e `Pages/PublicSite` → use os utilitários `brand-*`. Nunca `bg-teal-600`
  fixo em elemento de destaque, senão a marca do cliente é ignorada.
- Telas em `Pages/Admin` e `Pages/Central` → use as classes teal fixas.
- Componentes compartilhados (`EmptyState`, etc) → use `brand-*`. Como `--brand` cai no teal do
  `:root` quando ninguém sobrescreve, eles ficam teal no admin e na cor do cliente no painel,
  sem precisar de prop.

### Contraste: a cor é do cliente, a legibilidade é nossa

O cliente escolhe duas cores quaisquer. Um salão real escolheu `#f2d8b5` (creme) como principal, e
o item ativo do menu — `text-white` sobre a cor da marca — virou branco no branco. **Nunca fixe
`text-white` sobre fundo que vem do cliente.**

`resources/js/contrast.js` calcula a luminância relativa (fórmula WCAG) e devolve a cor do texto.
Os layouts publicam o resultado como variável CSS, ao lado de `--brand`:

| Variável | O que é | Onde usar |
|---|---|---|
| `--brand-contrast` | texto legível **sobre** `--brand` | botão sólido, item ativo, avatar |
| `--brand-dark-contrast` | texto legível sobre `--brand-dark` | barra lateral, rodapé do pedido |
| `--brand-dark-muted` | o mesmo, a 70% | texto secundário da barra lateral |
| `--brand-ink` | a marca **escurecida** até ler sobre fundo claro | `brand-text`, `brand-border` |
| `--brand-ink-dark` | a marca **clareada** até ler sobre fundo escuro | os mesmos, dentro de `.dark` |

Quatro regras:

1. **`brand-solid` já define a cor do texto.** Escrever `brand-solid text-white` **anula** o
   cálculo, porque a classe do Tailwind vence na cascata. Já estava assim em 32 lugares.
2. **O padrão é branco; escuro é a exceção.** `readableOn()` só troca quando o branco cai abaixo de
   3:1 (o mínimo do WCAG AA para texto grande). Sem esse piso, o teal do produto (3,74) passaria a
   ter texto escuro e a interface inteira mudaria de cara por causa de uma regra de acessibilidade.
3. **Cor livre de item** (serviço, profissional, cliente na lista do admin) não tem variável — use
   `readableOn(item.color)` direto no `:style`. Só aceita hexadecimal: passar `rgba(...)` cai no
   cinza de fallback e o resultado fica errado sem avisar.
4. **`--brand-ink` existe porque o problema tem dois lados.** Texto *sobre* a marca é um caso;
   a marca *como* texto sobre branco é outro. Creme sobre branco some — daí a tinta escurecida.
5. **Cor de contraste vai no elemento que está sobre a marca, nunca no contêiner que só a pinta de
   fundo.** Em `Login.vue` o `readableOn(brandDark)` ficou na raiz e **desceu por herança para
   dentro do card**: com secundária clara, o texto virava escuro e o card, no tema escuro, também —
   quem digitava não enxergava o que escrevia. O card tem fundo próprio (do tema), então tem que
   manter a cor própria. Hoje o contraste está só no cabeçalho e no rodapé, que ficam de fato sobre
   a cor do cliente.

`npm run test:contrast` roda dez asserções sobre isso e **está no build de produção**, no estágio de
assets. Cor nova no `ColorPicker` sem contraste suficiente quebra o deploy, de propósito.

### As telas do cliente final são um app, não um painel

`Pages/PublicSite/*` e `PublicLayout` seguem uma linguagem visual **própria e deliberadamente
diferente** do administrador e do painel. Não replique os padrões de painel aqui.

| Painel / admin | Telas públicas |
|---|---|
| Card branco com `border border-zinc-200 rounded-2xl` | Superfície `bg-zinc-50 rounded-3xl`, **sem borda** |
| Tudo visível na mesma página | Wizard de 4 passos, um por vez, com barra de progresso |
| Botão no meio do formulário | CTA fixo no rodapé (`sticky bottom-0`) |
| Seções numeradas com título | Título do passo no header + "2 de 4" |
| Largura total | Coluna `max-w-md`; no desktop vira um painel flutuante com cantos de 32px |

Outras regras das telas públicas:

- O shell (header compacto, progresso, rodapé fixo) mora em `PublicLayout`, via slots
  `progress` e `footer`. A página só preenche o conteúdo.
- Navegação para trás é a seta do header (`:show-back` + `@back`), não um botão no corpo.
- Alvos de toque grandes: linhas de 56px+, `rounded-2xl`/`rounded-3xl`, `active:scale` ou
  `active:opacity` no lugar de `hover:`
- Inputs sem borda: `rounded-2xl bg-zinc-50 px-4 py-3.5` + `brand-ring`
- A data é escolhida em grade de mês de verdade (7 colunas), não em lista horizontal
- Escolher o serviço já avança o passo; escolher a data e a unidade também. Horário e dados exigem o CTA.
- Quando o cliente usa unidades, **a unidade é o primeiro passo**, antes do serviço — é ela que
  define qual agenda será consultada.
- O header tem um acesso discreto ao login (`Entrar`, ou `Meu painel` se já estiver logado). É o
  único ponto de entrada do dono do negócio a partir do endereço público.

### Botão tem cara de botão

Toda ação clicável tem fundo ou borda: texto solto (só cor, sublinhado ou `hover:bg-*`) parece rótulo e ninguém clica.
O secundário é `bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50`; o destrutivo secundário acrescenta
`hover:text-red-600 hover:border-red-200 hover:bg-red-50`. Nas telas públicas, sem borda: `bg-zinc-100` em pílula.
Link de navegação dentro de texto ("Saiba mais") continua link. Campo de arquivo nunca é o `<input type="file">` cru
(o "Escolher arquivo" do navegador): use `FilePicker.vue` (botão + nome do arquivo) ou um `<label>` com estilo de botão.

### Seletor de Cor

`ColorPicker.vue` — 10 presets + input color + label hex:

```js
const presetColors = [
    '#0D9488', '#0EA5E9', '#6366F1', '#8B5CF6', '#EC4899',
    '#F43F5E', '#EA580C', '#F59E0B', '#22C55E', '#52525B',
]
```

### Bloco de Pré-visualização

Todo formulário que define identidade visual (cliente, serviço, aparência) termina com:

```html
<div class="rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-4">
  <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
  <div class="flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-white font-bold shrink-0"
      :style="{ backgroundColor: form.color || '#a1a1aa' }">
      <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
      <span v-else>?</span>
    </div>
    <div>
      <p class="font-semibold text-zinc-800 text-sm">{{ form.name || 'Nome' }}</p>
      <p class="text-xs text-zinc-500">{{ form.description || 'Sem descrição' }}</p>
    </div>
  </div>
</div>
```

### Toggle de Status

Componente `StatusToggle.vue` para qualquer campo booleano de ativação.

### Responsividade do painel

O painel é usado no celular, no balcão. Regras:

- O layout tem sidebar fixa em `lg:` e gaveta com backdrop abaixo disso. A gaveta fecha sozinha ao
  navegar (`watch(currentPath)`).
- **O menu lateral guarda a rolagem entre telas** (`resources/js/sidebarScroll.js`, `useSidebarScroll`): cada tela monta o layout
  de novo, então sem isso o menu voltava para o topo a cada clique. A posição é gravada ao sair da tela e na rolagem, e o item
  ativo (`data-active`) é trazido para a vista só se tiver ficado escondido.
- A gaveta fechada sai com `-translate-x-[calc(100%+1rem)]`, não `-translate-x-full`: ela fica em
  `left-3`, e recuar só a própria largura deixava 12px escuros na borda esquerda de toda tela.
  `expectDrawerHidden()` no teste de fumaça trava isso.
- Linha de card: `flex flex-col sm:flex-row` (ou `flex-wrap sm:flex-nowrap`) quando há ações.
  **Nunca** esconda ação em `hidden sm:flex` — no celular ela fica inalcançável. As ações descem
  para uma linha própria com `border-t` no mobile.
- Cartões de número: `grid-cols-2 lg:grid-cols-4`, nunca `sm:grid-cols-2` sozinho. Valor em dinheiro
  dentro deles usa `text-base min-[360px]:text-xl sm:text-2xl`: o `formatMoney` junta "R$" e o número
  com espaço inquebrável, e em 320px um `text-xl` transborda o cartão.
- Abas e seletores horizontais: **`HorizontalScroll.vue`**, não `overflow-x-auto` cru. Ele esmaece a
  borda do lado em que ainda há itens (é a única indicação de que existe mais para arrastar) e rola o
  item com `data-active="true"` para o meio ao abrir. Itens com `whitespace-nowrap shrink-0`; a largura
  (`w-fit`, `max-w-full`) vai no componente, nunca em `inner-class` — senão a parte que rola cresce
  com o conteúdo e a página estoura.
- Botão do header: texto curto no mobile (`<span class="sm:hidden">Novo</span>`).
- **Campo com letra menor que 16px faz o iPhone dar zoom ao focar**, e o zoom não volta sozinho depois. Em tela de toque
  (`@media (pointer: coarse)` no `app.css`) todo `input`, `select` e `textarea` fica com pelo menos 16px; no computador os `text-sm`
  continuam valendo. Não resolva com `maximum-scale=1` no viewport: isso tira o zoom de quem precisa dele para ler.
- Padding: `p-4 sm:p-5 lg:p-8` no main, `px-4 sm:px-5` nos cards.

#### Cabeçalho em duas faixas abaixo de `sm`

O `<header>` de `PanelLayout` e `AdminLayout` é `flex flex-wrap`. Na faixa 1 ficam o hambúrguer, o
título (quebra em até duas linhas, subtítulo inteiro embaixo) e só o `NotificationBell`. O slot
`actions` vem num contêiner `w-full sm:w-auto` (`data-header-actions`), então no celular ele desce
para a faixa 2, com alvo de toque de 40px, e a partir de `sm` volta para o fim da linha. Sem
`actions`, a faixa 2 não existe (`v-if="$slots.actions"`). `ThemeToggle` e `InstallAppButton`
(`variant="dock"`) ficam **dentro da gaveta** no mobile, perto do nome do usuário.

Página com muita ação no cabeçalho tira do slot o que tiver lugar melhor no corpo: na Agenda do dia,
←, Hoje e → são `hidden sm:flex` no cabeçalho e aparecem (`sm:hidden`) na mesma linha da fileira de
dias. Só o `RefreshButton` fica na faixa 2. Antes disso, em 390px, o título aparecia como "A…".

#### Dado principal nunca é cortado

Nome de pessoa, telefone, serviço/produto, título, horário, valor e status **quebram linha**
(`break-words`, e `min-w-0` no próprio item quando ele está numa linha `flex-wrap`), nunca `truncate`.
Card de listagem no celular empilha: linha 1 com o nome e o badge (`flex-wrap`, o badge desce se não
couber), depois **uma linha por informação** — serviço + horário; telefone; profissional/unidade — em
vez de "a · b · c" numa linha só.

`truncate` (ou `line-clamp-*`) só vale para texto **secundário que existe inteiro a um toque de
distância**, e sempre com `title` e o atributo `data-truncate-ok`:

| Onde | Por que pode |
|---|---|
| Trecho do comunicado na lista (`Panel/` e `Admin/Announcements/Index.vue`) | o texto inteiro abre no detalhe (e na modal de quem recebeu) |
| Mensagem do erro na lista de `/admin/saude` (`line-clamp-2`) | a mensagem inteira e o stack estão no detalhe do grupo |
| Nome do negócio no menu lateral e no `PublicLayout` (`line-clamp-2`) | duas linhas cabem "Barbearia Navalha de Ouro" com folga; o nome inteiro está no `title` e na página pública. Em menos de 360px o `PublicLayout` põe o nome numa linha própria, de largura inteira |

```html
<p class="text-sm text-zinc-500 truncate" :title="announcement.excerpt" data-truncate-ok>{{ announcement.excerpt }}</p>
```

`expectNothingTruncated()` do teste de fumaça falha em qualquer reticência sem `data-truncate-ok` e em
qualquer texto que **transborda** a própria caixa (o valor em dinheiro que saía do cartão, a data que
não cabia na coluna de 64px). Roda em 375px e 320px.

> **`--sunken` era calculado no `:root`**, com o `--brand` do `:root` (teal). Variável que depende de
> outra é resolvida onde é declarada e herdada já pronta: trocar `--brand` no layout não mudava nada, e
> o `surface-sunken` ficava cinza-azulado mesmo com a marca rosa. Hoje o utilitário faz o
> `color-mix(var(--brand) …)` no próprio elemento, com `--sunken-base` e `--sunken-mix` por tema.

> **Cuidado com busca e troca em massa de classe.** Um `sed` de `slate-` → `zinc-` já transformou
> `translate-x-full` em `tranzinc-x-full` e quebrou a gaveta no mobile sem erro nenhum no console.
> Depois de renomear cor, rode `grep -rnE "[a-z-]*zinc[a-z-]*" resources/ | sort -u` e confira se
> só sobraram utilitários legítimos.

### Itens de grid precisam de `min-width: 0`

`resources/css/app.css` tem uma regra curta e importante:

```css
.grid > * { min-width: 0; }
```

Item de grid nasce com `min-width: auto`, que significa *"não encolho abaixo do meu conteúdo"*. Uma
lista com hora, nome longo e badge numa linha só fazia a coluna calcular **461px dentro de um
contêiner de 343px** — a tela do administrador abria torta no celular, com rolagem lateral e sem
nenhum erro no console. O sintoma para quem usa é ter que afastar o zoom toda hora.

A regra é preventiva: vale para grid novo que ninguém testou no celular ainda. Depois de mexer em
listagem, meça em vez de olhar:

```js
document.documentElement.scrollWidth - document.documentElement.clientWidth
```

Tem que dar **0** em 375px de largura.

### Modais e sobreposições

| Componente | Papel |
|---|---|
| `AppointmentDetails.vue` | detalhe completo do agendamento ou pedido, aberto pela listagem |
| `ImageLightbox.vue` | amplia a foto do produto na tela pública de pedido |
| `RescheduleDialog.vue` | remarcação a partir da tela de conflitos |

Os três usam `<Teleport to="body">`, porque modal dentro de card com `overflow-hidden` fica cortado.

Duas regras:

1. **Linha de listagem com ação não vira clique inteiro.** Em `Appointments/Index.vue` quem abre o
   detalhe é um `<button>` em volta **só do conteúdo** — o `<select>` de status e os botões de
   remover ficam de fora. Clique na linha toda roubaria esses controles.
2. **Sobreposição que trava a rolagem precisa devolver.** O `ImageLightbox` põe
   `document.body.style.overflow = 'hidden'` ao abrir e limpa no fechar **e** no `onBeforeUnmount` —
   sem o segundo, sair da tela com ele aberto deixa a página inteira travada. Tudo em `try/catch`.

### Abas

```html
<div class="flex gap-1 mb-6 bg-zinc-100 p-1 rounded-xl w-fit">
  <button @click="activeTab = 'items'"
    class="flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-lg transition-all"
    :class="activeTab === 'items' ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'">
    Label
    <span class="px-1.5 py-0.5 rounded-md text-xs font-bold"
      :class="activeTab === 'items' ? 'bg-teal-100 text-teal-700' : 'bg-zinc-200 text-zinc-500'">
      {{ count }}
    </span>
  </button>
</div>
```

### Aplicativo instalável (PWA)

`AppManifestController` serve `/manifest.webmanifest` **por tenant**: nome, cor, descrição e
ícones saem do cliente resolvido pelo `TenantContext`. No domínio central, sai a marca do Marcaí.

`/app-icon-{180,192,512}.png` é gerado com GD e **preenche o quadrado inteiro** (o iPhone e o Android arredondam por conta
própria): logo do cliente quase quadrado (proporção 0,8 a 1,25) cobre tudo, cortado no centro; logo comprido fica com 6% de
margem sobre a **cor da borda do próprio logo** (`edgeColor()`, média dos pixels opacos da borda; transparente cai na cor
primária), para não aparecer moldura de outra cor; o Marcaí (domínio central) é o fundo escuro da marca até a borda; sem
logo, a marca do Marcaí sobre a cor primária. O manifest aponta o `maskable` para `/app-icon-maskable-512.png`, com o
conteúdo dentro da zona segura (16% de margem) na mesma cor de fundo, porque o Android recorta em círculo. `VERSION` entra
na chave do cache: mudou o desenho, suba o número. Quem já instalou só vê o ícone novo depois de remover e instalar de novo. O resultado é gravado em
`storage/app/public/app-icons/`, com o hash de `logo_path + cor + nome` na chave: trocar o logo
gera um arquivo novo, sem precisar limpar cache.

O service worker (`public/sw.js`) é deliberadamente burro: cache só de CSS/JS/fontes e uma página
offline. **Nunca coloque resposta de Inertia em cache** — agenda vencida é pior que tela de erro.

`resources/js/pwa.js` guarda o `beforeinstallprompt`; no iOS, que não tem esse evento, o
`InstallAppButton` abre o `IosInstallGuide.vue`: um iPhone desenhado em HTML que passa sozinho pelos passos (a cada 2,8 s,
parado com `prefers-reduced-motion`), sincronizado com a lista. No Safari do iOS 26 o Compartilhar fica atrás do **•••**, então
são 5 passos (com o aviso de que em iOS antigo se começa pelo 2); Chrome, Firefox e Edge no iPhone têm o Compartilhar ao lado
do endereço (4 passos). Texto com `<b>` dentro de item `flex` vira coluna separada: o guia antigo ficava desalinhado por isso.
O botão aparece também no `AdminLayout`, para o vendedor instalar o painel dele. Registro do worker só acontece em `https:`.

### Troca de senha

`PasswordForm.vue` é o mesmo componente nos dois lados: aba **Senha** em
`/painel/configuracoes` e página `/admin/minha-conta`. Só muda a rota passada em `action`.

**Todo campo de senha é o `PasswordInput.vue`**, que traz o olho de mostrar/ocultar. Nunca
`type="password"` cru — quem digita uma senha forte no celular precisa conferir o que escreveu.
O botão é `tabindex="-1"` de propósito: ele não pode entrar no caminho do Tab entre o campo e o
botão de enviar.

**Trocar senha não usa e-mail.** O usuário está logado e informa a senha atual (regra
`current_password` do Laravel). O que dependeria de SMTP é *recuperar* senha esquecida, que **não
existe** no sistema — sem SMTP configurado, quem esquecer a senha precisa de você no servidor.

> **Bloco novo no `Settings/Edit.vue` vai antes de `</PanelLayout>`, nunca depois.** Colocar depois
> cria um segundo nó raiz fora do layout: o Vue não reclama, a aba acende e a tela fica em branco.

### Telefone é sempre o `PhoneInput`

Todo campo de telefone de cliente usa `Components/PhoneInput.vue` (`variant="public"` nas telas
públicas, padrão no painel). Ele mascara enquanto digita, corta em 11 dígitos e emite o valor já
formatado — `(67) 99999-0001`.

No back, a regra é `App\Rules\BrazilianPhone`: 10 ou 11 dígitos, DDD a partir de 11, e o nono
dígito precisa ser 9. Isso não é frescura de formato — `WhatsAppMessage::normalizePhone()` monta o
link do `wa.me` a partir desses dígitos, então telefone torto vira link quebrado, e o dono do
negócio só descobre na hora de avisar o cliente.

### Telefone de 10 dígitos de celular = faltou o nono dígito

`App\Support\Phone::normalize()` é a **única** forma de transformar um telefone em chave. Ela
devolve só dígitos, DDD + número, e faz duas correções:

| Entrada | Saída | Por quê |
|---|---|---|
| `(67) 9999-0002` | `67999990002` | 10 dígitos começando com **6 a 9** é celular antigo sem o nono dígito |
| `(11) 3333-1010` | `1133331010` | começando com **2 a 5** é fixo, e fixo não tem nono dígito |
| `+55 67 99999-0001` | `67999990001` | o 55 do país sai; quem põe de volta é o `wa.me` |
| `067999990003`, `0 15 67 99999-0003` | `67999990003` | o zero do DDD e o código de operadora (dois dígitos depois do zero) saem |

A faixa 6–9 é o que separa uma coisa da outra: celular de 8 dígitos sempre começou com 6, 7, 8 ou 9, e
fixo com 2, 3, 4 ou 5. Pôr o 9 num fixo cria um número que não existe — por isso a regra não é
"todo telefone de 10 dígitos".

Onde ela age:

- **Login e `unique`** (`users.phone`, só dígitos): o mutator do `User`, o `LoginController` e o
  `prepareForValidation()` dos Form Requests usam `normalize()`. Sem isso, quem digita o número
  antigo não entra, e o mesmo telefone passa duas vezes pela validação de `unique`.
- **Telefone exibido** (`tenants`, `professionals`, `partners`, `appointments`,
  `appointment_series`): mutator com `Phone::format()`, que normaliza antes de mascarar.
- **`BrazilianPhone`** valida o número já normalizado, e o `wa.me` sai do número normalizado —
  inclusive para o que foi gravado antes da regra existir.

**Nunca use `Phone::digits()` para chave nem para comparação.** Ele só tira a máscara. Ficou em
`Phone` porque `normalize()` parte dele.

### Formulários

- Sempre `useForm` do Inertia — nunca `axios`. A exceção é a busca de disponibilidade na página
  pública, que usa `fetch` contra `GET /disponibilidade`.
- Upload: `forceFormData: true`; para `PUT` com arquivo, use `_method: 'PUT'` + `form.post()`
  (é o que `Settings/Edit.vue` faz na aba Aparência, via `POST /painel/configuracoes/aparencia`)
- Inputs: `rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition`
- Erros: `form.errors.campo` com `text-sm text-red-600`
- Formulários compartilhados entre criar e editar ficam em `Pages/<Módulo>/Partials/<X>Form.vue`
  recebendo o `form` como prop

### Nunca use `type="number"`

A setinha de subir e descer é feia, muda o valor com a roda do mouse sem querer, e o
comportamento varia entre navegadores. **Todo campo numérico é `type="text"` com máscara.**

| Componente | Para que serve |
|---|---|
| `MoneyInput.vue` | dinheiro — prefixo `R$`, agrupa milhar, duas casas, emite número |
| `NumberInput.vue` | inteiro — só dígitos, `suffix` opcional ("minutos", "dias"), `max-digits` |

Os dois montam o valor a partir dos **dígitos**: o `MoneyInput` trata os dois últimos como
centavos, então digitar `1250` mostra `12,50` e emite `12.5`. Como o que sai é número, as regras
`numeric`/`integer` do Form Request continuam valendo sem mudança.

**Todo campo tem `placeholder`.** Formulário com campo vazio e sem exemplo obriga a pessoa a
adivinhar a unidade — minutos ou horas? reais ou centavos?

### Recorte de imagem

Toda foto que a pessoa escolhe para aparecer recortada (foto de perfil, do profissional, de serviço ou produto, logo do negócio e
da página de demonstração) passa antes pelo `ImageCropper.vue`: um quadro quadrado em que ela arrasta a imagem e aproxima ou afasta
(controle, roda do mouse ou dois dedos), com "Mostrar inteira" e "Preencher". Afastar além do quadro deixa a imagem inteira com
o fundo na cor média da borda dela; borda transparente continua transparente e sai em PNG, o resto sai em JPEG. Se o navegador não
consegue abrir o arquivo, a modal oferece "Enviar sem cortar". Não entram no recorte: QR code do Pix, comprovante, referências do
orçamento e anexos de comunicado, que precisam chegar inteiros. Campo novo de foto exibida em quadrado usa o mesmo componente:
o `input` só guarda o arquivo pendente, e o `@done` grava o recortado no formulário.

**"Ordem de exibição"** (serviços, profissionais, locais e planos) sempre leva o texto dizendo que o menor número vem primeiro e
qual é o desempate; campo novo de ordem segue igual.

### Upload de Imagem

`Storage::disk('public')` em `storage/app/public/<modulo>/`, servido em `/storage/<caminho>`.
Ao trocar o arquivo, apague o anterior. O accessor `logo_url` no model já monta a URL.

### Estado Vazio

Componente `EmptyState.vue`, com slot `action` para o botão de criar o primeiro registro.

---

## Paginas legais e LGPD

`/termos` e `/privacidade` são **rotas compartilhadas**, como `GET /` — abrem tanto no domínio
central quanto no subdomínio de cada cliente. Isso não é detalhe: quem mais precisa da política é
o **cliente final**, que está no subdomínio ao digitar nome e telefone.

### A estrutura que define tudo

| Dado | Controlador | Operador |
|---|---|---|
| Do dono do negócio e da equipe | **Marcaí** | — |
| De quem agenda ou pede | **o negócio contratante** | **Marcaí** |

Por isso o pedido de exclusão de um cliente final vai **para o negócio**, não para nós. Mexeu em
algo que muda essa divisão? O texto das duas páginas precisa acompanhar.

### Três decisões que não são estéticas

1. **Não existe checkbox de consentimento no agendamento.** A base legal é execução de contrato
   (art. 7º, V) — os dados são indispensáveis para prestar o serviço que a pessoa está pedindo.
   Pedir consentimento aqui daria falsa impressão de escolha e enfraqueceria a base correta. O que
   existe é um **aviso** com link, abaixo do botão de confirmar.
2. **Nenhum campo de identidade legal tem valor padrão.** `APP_LEGAL_ENTITY`, `APP_LEGAL_DOCUMENT`
   e afins saem vazios e a linha some da página. Página pública vale como declaração: CNPJ de
   exemplo ali é pior que CNPJ nenhum.
3. **A política afirma que a exclusão vira definitiva em 90 dias, então isso precisa acontecer de
   verdade.** Soft delete sozinho não é eliminação (art. 18, VI). `marcai:purgar` roda todo dia às
   03:30 e apaga em definitivo o que passou da carência. **Se você mexer na carência do comando,
   mexa no texto da política junto** — os dois números são o mesmo compromisso, e dez testes
   cobrem o comando porque ele é destrutivo (cinco deles são da anonimização do cliente — ver
   *Clientes*).

## Material comercial (landing, prints e apresentações)

**Nada disso é versionado.** `docs/*.pdf`, `docs/*.pptx`, `docs/screenshots/` e `docs/instagram/` estão
no `.gitignore`, e a pasta `docs` inteira está no `.dockerignore` (ela ia para dentro da imagem de produção
a cada deploy). Os arquivos ficam só na máquina de quem gera; o que o git guarda são os geradores em
`scripts/`. A exceção é o que a landing usa: os WEBP em `resources/images/vitrine/`, versionados porque
entram no build.

Os prints ficam em `docs/screenshots/` (PNG) e a landing usa as versões WEBP em
`resources/images/vitrine/`. Os prints do painel que a landing usa saem de `node scripts/prints-landing.mjs`.

Antes de refazer print, confira três coisas nos dados locais:

1. **Fotos e logotipos dos negócios de demonstração** (`storage/app/public/services/demo-*.jpg` e
   `tenants/demo-logo-*.png`) existem só no storage local — o seeder não cria. Depois de um
   `migrate:fresh --seed` os prints voltam para o quadrado com a inicial. As fotos são do Unsplash.
2. **O teste de fumaça agenda de verdade** na barbearia local, com nome "Fumaca …". Apague esses
   agendamentos antes de fotografar o painel.
3. **A agenda do dia precisa ter movimento no dia do print**, senão a tela sai só com "Livre". Celular é **390×844 com densidade 2**; desktop, **1440×900 com densidade 2**.
Os dois vídeos de "Veja o que o seu cliente vê" saem de `scripts/gravar-vitrine.mjs servicos|produtos`
(comando no cabeçalho do script): Studio Bella para horário, Forno & Afeto para encomenda. Cada um gera o
MP4, o pôster e um JSON com o segundo em que cada passo aparece — a landing acende o passo por ele, então
regravar não exige mexer no `Welcome.vue`. Só MP4: o WEBM em loop travava no Safari.

Regerou cartilha ou apresentação? Rode `scripts/publicar-materiais.sh` para os vendedores verem a versão nova
em Materiais (ver *Área do vendedor*).

Depois de trocar um PNG, `node scripts/gerar-webp.mjs` (precisa de `npm install --no-save sharp`)
regera os WEBP — a lista de quais PNG viram qual WEBP está no próprio script.

As apresentações de venda (`docs/Marcai-Agendamentos`, `Marcai-Pedidos` e `Marcai-Planos`, em `.pptx`
e `.pdf`) são **geradas**, não editadas à mão:

```bash
npm install --no-save --no-package-lock pptxgenjs
node scripts/apresentacoes/deck.mjs
node scripts/apresentacoes/deck-planos.mjs
python3 scripts/apresentacoes/animate.py docs/Marcai-Agendamentos.pptx docs/Marcai-Pedidos.pptx docs/Marcai-Planos.pptx
soffice --headless --convert-to pdf --outdir docs docs/Marcai-Agendamentos.pptx docs/Marcai-Pedidos.pptx docs/Marcai-Planos.pptx
```

Os prints de celular (fluxo público, painel, funcionário e comunicados) saem de
`node scripts/prints-celular.mjs`; os atalhos do "o de sempre" (16 e 25) só são refeitos com
`MARCAI_DEVICE_COOKIES` apontando para um JSON com o cookie de aparelho de cada negócio.

A cartilha de treinamento dos vendedores (`docs/Marcai-Cartilha-do-Vendedor.pdf`) também é gerada:
`scripts/cartilha/cartilha.html` é o conteúdo. A cartilha para quem vai comprar sai de `scripts/cartilha/cliente.html`
em duas versões (`?modo=servicos` e `?modo=produtos`, com `.s`/`.p` marcando o que é de cada uma):
`docs/Marcai-Conheca-Agendamentos.pdf` e `docs/Marcai-Conheca-Pedidos.pdf`. Ela **não leva preço**, como a landing.
`node scripts/cartilha/gerar.mjs` imprime os três PDFs pelo Chrome, e
`node scripts/cartilha/prints.mjs <pedido> <agendamento> <avaliação>` refaz os prints 60 a 73 (vendedor, funcionário,
confirmações), com os códigos de um pedido com entrega, de um agendamento futuro e de um concluído sem avaliação.

> **O `npm install --no-save pptxgenjs` no Mac poda o `node_modules` compartilhado com o container** e leva junto o
> `@rollup/rollup-linux-arm64-musl`: o `npm run build` do container passa a falhar. Depois de gerar os decks, rode
> `docker compose exec node npm install` (e `git checkout package-lock.json`).

**Prints no tema escuro:** `MARCAI_THEME=dark node scripts/prints-landing.mjs` (e o mesmo no `prints-domicilio.mjs`) grava as
versões `-escuro` ao lado das claras, sem sobrescrever as que as cartilhas usam. A landing alterna as duas: as WEBP `*-escuro` saem
desses arquivos pelo `gerar-webp.mjs`.

Os prints de atendimento a domicílio (113 a 117) saem de `node scripts/cartilha/prints-domicilio.mjs <data>`, com a manicure local
(`manicure.localhost`) com regiões, o serviço "Manicure Simples" em "O cliente escolhe" e visitas a domicílio na data passada. Ele
**confirma um agendamento de verdade** (o 117 é a confirmação), e 113, 114, 116 e 117 viram a seção `#domicilio` da landing.

Os prints de arena (118 a 121) saem de `node scripts/cartilha/prints-arena.mjs <data>`, com a arena local `arena-areia-teste` (três quadras,
dono `arena@agenda.local`) e reservas na data passada. Ele **reserva de verdade** a Quadra 1 (o 120 é a confirmação), e o aviso de
reserva nova costuma aparecer no 121, de propósito. 118 a 120 e o `121-…-escuro` viram a aba Arena da landing.

### Vitrine para apresentar: barbearia, salão e arena

`php artisan db:seed --class=VitrineSeeder` refaz, sempre igual (semente fixa), os três negócios de vitrine locais: **Barbearia
Navalha de Ouro** (`barbearia`, `barbearia@agenda.local`), **Salão Aurora** (`salao-aurora`, `salao@agenda.local`) e **Arena Pé na
Areia** (`arena-areia-teste`, `arena@agenda.local`), todos com a senha `password`. Ele apaga e recria agendamentos (100 dias para trás e
10 para a frente, com hoje e amanhã cheios), clientes, clube com membros e mensalidades, promoção, avaliações e um bloqueio de férias,
e acerta serviços com as fotos de `resources/demo-photos`, profissionais e cores. Também apaga os "Fumaca…" e "Teste…" que os testes
deixam. Os logos do salão e da arena saem de `node scripts/apresentacoes/logos-vitrine.mjs` (desenhados em HTML, nada baixado).

Os prints saem de `node scripts/apresentacoes/prints-vitrine.mjs [barbearia|salao|arena] [painel]` para `docs/screenshots/vitrine/`,
alternando tema claro e escuro: o fluxo público no celular (390×844, ele **agenda de verdade**) e o painel no computador. O Pix da
arena só aparece com `ONLINE_PAYMENTS=true` local, a arena "conectada" a um token falso e `MERCADOPAGO_BASE_URL` apontando para lugar
nenhum; o script põe um Pix pendente de mentira para o QR aparecer. Desligue de novo depois.

As apresentações `Marcai-Apresentacao` (linha do tempo de um dia + seções de barbearia, salão e arena) e `Marcai-Barbearias`,
`Marcai-Saloes` e `Marcai-Arenas` saem de `node scripts/apresentacoes/deck-vitrine.mjs`. As dependências (pptxgenjs, react-icons,
react, sharp) ficam em `scripts/apresentacoes/node_modules`, instaladas com `npm install --prefix scripts/apresentacoes …` e fora do git:
assim o `node_modules` da raiz, compartilhado com o container, não é podado. Cada elemento tem nome (`aNN-t|i|s-…` = grupo de entrada,
`!!tl-…` = linha do tempo, `s-…` = fixo), e o `animate.py` lê esses nomes: entrada automática em cascata (fade e leve subida com
desaceleração) e **Transformar** entre paradas seguidas da linha do tempo, com fade de reserva. Slides sem nomes (decks antigos)
ganham a mesma entrada, na ordem dos elementos. Rode o `animate.py` depois de qualquer gerador.

Os prints de orçamento (108 a 112) saem de `node scripts/cartilha/prints-orcamento.mjs <id novo> <id conferir comprovante> <código aguardando sinal> <código rascunho enviado>`,
com os pedidos do estúdio local `tinta-viva-teste` nessas etapas.

Os prints das novidades (84 a 98: primeiros passos, sua semana, Divulgar e cartaz, clube em encomenda, pedido fixo,
módulos, área do vendedor) saem de `node scripts/cartilha/prints-novidades.mjs`; o cabeçalho diz que dados locais ele
espera.

Cada slide é um objeto no array `slides` do `deck.mjs` (etiqueta, `shot: 'phone'` ou `'screen'`, os
nomes dos PNG, título, texto, pontos ou citação, e as notas do apresentador). O `animate.py` roda
**depois** do gerador: ele acrescenta as transições e a entrada dos prints. Mudou produto que aparece
em print? Refaça o print, rode os dois geradores e o `animate.py`, e confira o PDF.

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

## Integrações externas: sempre com log

Toda integração com serviço de fora (gateway de pagamento, push, Telegram e o que vier) registra **cada chamada** (o quê, status,
tempo, ids), **cada aviso recebido** e **cada decisão** (pago, cancelado, liberado, recusado e por quê), num canal próprio quando o
volume pedir (`payments`). Nunca token, chave, copia e cola ou dado pessoal. Integração nova sem isso não está pronta.

## Feature nova: o que acompanha o código

Feature pronta não é só código no ar. Toda feature nova que muda o que o dono, a equipe, o cliente final ou o
vendedor veem leva junto:

1. **Cartilhas.** Atualizar `scripts/cartilha/cartilha.html` (vendedor) e `scripts/cartilha/cliente.html` (quem vai
   comprar, nas versões `servicos` e `produtos` quando couber), refazer os prints que mudaram, regerar os PDFs e
   rodar `scripts/publicar-materiais.sh`. As apresentações (`scripts/apresentacoes/`) entram quando a feature muda
   o argumento de venda.
2. **Landing page**, quando for um argumento de venda útil (não toda melhoria interna). Preço só pela seção de planos,
   que lê o Financeiro.
3. **Comunicado no sistema**, sempre, para os **vendedores** (público Vendedores) e para os **gestores** (Donos,
   filtrando por `TenantMode` quando a feature for de um modo só). O texto é escrito para quem lê: o que muda no dia
   a dia, onde fica, e — para o vendedor — como usar na venda. **Mostre o rascunho ao dono do projeto e só publique
   depois do ok dele**: comunicado sai por push e abre sozinho, não tem volta.

Correção de defeito e mudança interna não precisam de nada disso, a não ser que mudem o que alguém vê.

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

---

## Módulos Existentes

| Módulo | Contexto | Rota | Controller | Service |
|---|---|---|---|---|
| Landing / roteamento | central+tenant | `/` | `HomeController` | — |
| Login | ambos | `/login` | `Auth\LoginController` | — |
| Visão geral (admin) | central | `/admin/dashboard` | `Admin\DashboardController` | `TenantService` |
| Clientes | central | `/admin/tenants` | `Admin\TenantController` | `TenantService` |
| Agenda do dia | tenant | `/painel/dashboard` | `Panel\DashboardController` | `AppointmentService` |
| Agendamentos | tenant | `/painel/agendamentos` | `Panel\AppointmentController` | `AppointmentService`, `RecurrenceService` |
| Serviços | tenant | `/painel/servicos` | `Panel\ServiceController` | `ServiceService` |
| Profissionais | tenant | `/painel/profissionais` | `Panel\ProfessionalController` | `ProfessionalService` |
| Relatórios (cliente) | tenant | `/painel/relatorios` | `Panel\ReportController` | `ReportService`, `ReviewService` |
| Avaliações (cliente) | tenant | `/painel/avaliacoes` | `Panel\ReviewController` | `ReviewService` |
| Relatórios (admin) | central | `/admin/relatorios` | `Admin\ReportController` | `ReportService`, `ReviewService` |
| Financeiro (admin) | central | `/admin/financeiro` | `Admin\BillingController` | `BillingService` |
| Landing comercial | central | `/` | `HomeController` | — |
| Avaliação pública | tenant | `/avaliacao/{code}` | `PublicSite\ReviewController` | `ReviewService` |
| Locais | tenant | `/painel/locais` | `Panel\LocationController` | `LocationService` |
| Configurações (e Módulos) | tenant | `/painel/configuracoes` | `Panel\SettingsController` | `TenantService`, `BusinessHourService` |
| Equipe | tenant (dono) | `/painel/equipe` | `Panel\TeamController` | `TeamService` |
| Saúde do sistema (admin) | central (admin) | `/admin/saude` | `Admin\SystemHealthController` | `ErrorReportService` |
| Acessos e online (admin) | central (admin) | `/admin/acessos` | `Admin\AccessController` | `PresenceService`, `AccessLogService` |
| Histórico de alterações | tenant (dono) / central (admin) | `/painel/historico`, `/admin/acessos?aba=alteracoes` | `Panel\AuditController`, `Admin\AccessController` | `AuditService` |
| Funil da landing | central (admin) / central (público) | `/admin/acessos?aba=funil`, `POST /funil` | `Admin\AccessController`, `FunnelController` | `FunnelService` |
| Aviso de aba aberta | central+tenant | `POST /presenca`, `/presenca/sair` | `PresenceController` | `PresenceService` |
| Erros do navegador | central+tenant | `POST /erros-do-navegador` | `BrowserErrorController` | `ErrorReportService` |
| Clientes | tenant (dono) | `/painel/clientes` | `Panel\CustomerController` | `CustomerService` |
| Promoções | tenant (dono) | `/painel/promocoes` | `Panel\PromotionController` | `PromotionService` |
| Prévia de promoção | tenant (público) | `POST /promocao/previa` | `PublicSite\PromotionQuoteController` | `PromotionService` |
| Clube | tenant (dono) | `/painel/clube` | `Panel\ClubController` | `ClubService` |
| Divulgar (link, QR, cartaz) | tenant (dono) | `/painel/divulgar` | `Panel\OnboardingController` | `OnboardingService` |
| Materiais (vendedor) | central (admin e vendedor) | `/admin/materiais`, `/materiais/{chave}` | `Admin\MaterialController` | `MaterialService` |
| Avisos do vendedor | central (vendedor) | `/admin/avisos/{id}` | `Admin\SellerInboxController` | `AnnouncementService` |
| Prospecção | central (admin e vendedor) | `/admin/prospeccao` | `Admin\ProspectController` | `ProspectService` |
| Pedido fixo do clube | tenant (dono, produtos) | `/painel/clube/membros/{id}/pedidos-fixos`, `/painel/clube/pedidos-fixos/{id}` | `Panel\StandingOrderController` | `StandingOrderService` |
| Comunicados (negócio) | tenant (dono) | `/painel/comunicados` | `Panel\AnnouncementController` | `AnnouncementService` |
| Comunicados recebidos | tenant | `/painel/avisos/{id}` | `Panel\ReceivedAnnouncementController` | `AnnouncementService` |
| Comunicados (plataforma) | central (admin) | `/admin/comunicados` | `Admin\AnnouncementController` | `AnnouncementService` |
| O de sempre (aparelho lembrado) | tenant (público) | `/este-aparelho/esquecer`, `/atalho/{id}`, `/atalho/confirmar` | `PublicSite\DeviceController` | `CustomerDeviceService` |
| Minha conta (funcionário) | tenant | `/painel/minha-conta` | `Panel\AccountController` | — |
| Pedido pelo painel | tenant (produtos) | `/painel/pedidos/novo` | `Panel\OrderController` | `OrderService` |
| Agendamento público | tenant (serviços) | `/`, `/agendar` | `PublicSite\BookingController` | `AvailabilityService`, `AppointmentService` |
| Pedido público | tenant (produtos) | `/`, `/pedido` | `PublicSite\BookingController` | `AvailabilityService`, `OrderService` |

Ao criar um módulo novo no painel, adicione o link no array `navigation` de `PanelLayout.vue`
(ou de `AdminLayout.vue`, se for do administrador).

---

## Testes

Toda mudança em escopo de tenant, disponibilidade ou autenticação precisa de teste. A suíte usa
SQLite em memória e cache `array`.

```bash
docker compose exec app php artisan test
```

> **`phpunit.xml` fixa o `APP_KEY`.** Sem isso a suíte só passa em máquina que já tem `.env`
> com chave — e quebra inteira (`MissingAppKeyException` em 152 dos 202 testes) em clone novo ou
> dentro do build de produção, que ignora o `.env`. A chave ali é descartável e de teste, não tem
> nada a ver com a de produção.

> **No ambiente local a senha é sempre `password`** — é o que o `DatabaseSeeder` grava tanto para
> `admin@agenda.local` quanto para o dono de cada cliente (`barbearia@`, `manicure@`, `cookies@`,
> `personal@agenda.local`). Precisa entrar no painel para conferir alguma tela? Use essa senha.
> A barbearia tem ainda um funcionário, `rodrigo@agenda.local`, ligado ao profissional Rodrigo Lima,
> e a plataforma tem um vendedor, `vendedor@agenda.local`, ligado à parceira Camila Ferraz.
> **Não redefina senha para entrar**: além de ser desnecessário, deixa o ambiente diferente do que
> o seeder promete e o dono do projeto descobre o descompasso por acidente.

`tests/TenantTestCase.php` traz os helpers: `makeTenant()`, `makeService()`, `makeOwner()`,
`tenantUrl()` e `nextWeekday()`. Para simular subdomínio basta usar a URL absoluta:

```php
$this->get('http://barbearia.localhost/painel/servicos');
```

Asserções de página usam `assertInertia()` — `assertSee()` não funciona bem porque o Inertia
serializa o nome do componente dentro do atributo `data-page`.

### Teste de fumaça no navegador

A suíte PHP **não enxerga o navegador**. Três defeitos foram para produção passando por ela:
o menu do `PanelLayout` apagado (painel de todos os clientes sem navegação), a tela de Clientes
preta para o vendedor (`metrics: null` com `default: () => ({})`) e o 419 no login por cookie
duplicado. Nos três casos a rota respondia 200 e os 319 testes ficavam verdes.

```bash
npm run test:smoke
```

Roda com Playwright contra o **stack local já de pé** (`docker compose up`). O Vite de desenvolvimento
(container `node`) vigia arquivos por polling: `vite.config.js` ignora `vendor`, `storage`, `docs`, `public`,
`tests` e `test-results`. Sem isso ele chegou a 98% de CPU por dias e deixava a suíte inteira lenta, com
testes estourando o tempo sem defeito nenhum. Também nunca rode duas suítes de navegador ao mesmo tempo: elas
dividem o banco local.

A suíte dirige o Chrome
instalado na máquina — por isso o `channel` padrão é `'chrome'` no `playwright.config.js` e nada de
baixar Chromium. Onde não há Chrome (CI, container), `MARCAI_BROWSER_CHANNEL=` **vazio** tira o
`channel` e usa o Chromium empacotado do Playwright (`npx playwright install chromium` antes). Os
arquivos ficam em `tests/Browser/`, fora dos testsuites do `phpunit.xml`.

O `Dockerfile.prod` define `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` antes do `npm ci`. Hoje isso é
só precaução — o `@playwright/test` 1.63 não baixa navegador no postinstall, e o build de assets
passa sem a variável (conferido). Versões antigas baixavam, e os binários não rodam em Alpine.

O que ele cobre:

| Arquivo | Garante |
|---|---|
| `panel.spec.js` | o menu lateral do dono tem **18 links**, `--brand` chega na tela, as 17 telas do painel abrem sem erro de JavaScript, nenhuma rola para o lado, corta texto (`expectNothingTruncated`) nem deixa a gaveta fechada aparecer na borda — em **375px e 320px**, para o dono e para o funcionário —, o título "Agenda do dia" aparece inteiro em 390px, o modo produtos troca o vocabulário, o funcionário vê **4 links** e toma **403** (sem redirect) nas telas do dono, e abre um comunicado pelo sino — a modal trava a rolagem e destrava ao fechar; o dono anexa um PNG e um GIF e o funcionário vê as duas imagens carregadas na modal (o teste remove o comunicado no fim) |
| `admin.spec.js` | as 12 telas do administrador (Acessos com as abas Registro, Funil e Alterações) e as 4 do vendedor renderizam, a lista de online muda **sozinha** pelo Reverb quando chega um aviso de aba, sem rolar para o lado nem cortar texto em 375px e 320px, e o vendedor toma **403** no Financeiro (nunca redirect, nunca tela preta), e um erro provocado na página pública aparece em `/admin/saude` |
| `public.spec.js` | a landing abre, o assistente público percorre o funil até **oferecer horário**, quem agenda e volta no mesmo contexto vê "Repetir o da última vez" e chega à escolha de horário com tudo preenchido (outro contexto não vê; "Não é você?" esquece), a página pública de serviço e a de pedido não cortam nem rolam em 320px, e `/termos` e `/privacidade` abrem nos dois contextos. O teste do "de sempre" **cria um agendamento de verdade** na barbearia local a cada execução |

Quatro regras para não perder o valor dele:

1. **A contagem de links do menu é proposital.** Item novo no `navigation` do `PanelLayout`
   quebra o teste de propósito — atualize o número no `panel.spec.js` junto. É esse número que
   teria impedido o painel de subir sem menu.
2. **`expectRendered()` é o que pega tela preta.** Ele confere que o `#app` tem texto; uma quebra
   de render do Vue devolve 200 com a página vazia, e nenhuma asserção de status pega isso.
3. **Não alargue o filtro de erros de console.** `ignoredMessages` já foi amplo demais uma vez
   (ignorava todo 404 e toda falha de conexão) e teria escondido asset quebrado. Só entram ali
   ruídos conhecidos: WebSocket do Reverb, favicon, manifest e o cliente do Vite.
4. **`central()` e `tenant()` devolvem a origem sem barra final.** Com barra, `${origin}/login`
   vira `//login` e todo login do teste falha por um motivo que não tem nada a ver com o código.

O assistente público é percorrido **sem presumir a ordem dos passos**: ele clica na primeira
opção disponível até aparecer um horário. Cliente com unidades começa em Local, não em Serviço —
fixar a ordem quebraria o teste a cada cliente com configuração diferente.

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
