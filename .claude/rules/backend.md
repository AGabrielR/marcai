---
paths:
  - "app/**/*.php"
  - "database/**/*.php"
  - "routes/**/*.php"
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
- **`AssistantMessage` também não usa `SoftDeletes`**: a conversa do Assistente com IA pode ter nome e telefone de quem estava na
  agenda importada, então "Apagar conversa" e a retenção de 30 dias (`marcai:purgar`) apagam de verdade. Fica fora da auditoria
  (`AuditRules::EXCLUDED`). Ver *Assistente com IA*.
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
| Pedido fixo / horário fixo do clube | tenant (dono) | `/painel/clube/membros/{id}/pedidos-fixos` (produtos) e `/horarios-fixos` (serviços), `/painel/clube/pedidos-fixos/{id}`, `/painel/clube/horarios-fixos/{id}` | `Panel\StandingOrderController` | `StandingOrderService` |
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
