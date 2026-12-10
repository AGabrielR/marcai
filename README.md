# Marcaí — Agendamentos e pedidos para pequenos negócios

> **Projeto descontinuado.** O Marcaí deixou de operar como serviço e este repositório é mantido só como
> demonstração e material de estudo. Não há suporte, e a pasta de apresentações, cartilhas e materiais de venda foi
> removida. Os dados de exemplo (telefones, e-mails, IPs e nomes) são fictícios.
> Licença: ver [LICENSE](LICENSE) (código aberto para leitura, uso educacional).

Plataforma de agendamentos para múltiplos negócios (barbearias, manicures, personal trainers, etc).
Cada cliente tem seu próprio **subdomínio**, suas cores, seu logotipo, seus serviços e sua agenda.

**Stack:** Laravel 12 · Vue 3 (Composition API) · Inertia.js · Tailwind CSS 4 · MySQL 8 · Valkey 8 · Laravel Reverb · Docker Compose

---

## Subindo o projeto

```bash
docker compose up -d --build
```

Na primeira subida o container `app` instala as dependências do Composer, gera a `APP_KEY`,
roda as migrations, popula o banco com dados de demonstração e cria o link de `storage`.
O container `node` instala as dependências do npm e sobe o Vite em modo dev.

Acompanhe o progresso com:

```bash
docker compose logs -f app node
```

### Portas

| Serviço | Porta host | Variável |
|---|---|---|
| Aplicação (nginx) | `8080` | `APP_PORT` |
| Vite (dev server) | `5173` | `VITE_PORT` |
| Reverb (WebSocket) | `8083` | `REVERB_FORWARD_PORT` |
| MySQL | `3307` | `DB_FORWARD_PORT` |
| Valkey | `6379` | `REDIS_FORWARD_PORT` |

> Se alguma porta já estiver ocupada, altere a variável correspondente no `.env`.
> Ao mudar `APP_PORT`, ajuste também `APP_URL` e `APP_TENANT_PORT` — é esse último valor
> que monta os links dos subdomínios no painel do administrador.

---

## Endereços e acessos

Com `APP_PORT=8080`:

| Contexto | URL | Acesso |
|---|---|---|
> As URLs usam a porta de `APP_PORT` no seu `.env`. Aqui ela é **8081**, porque a 8080 já está
> ocupada por outro projeto. O padrão do `docker-compose.yml` é 8080 quando a variável não existe.

| Base / administrador | http://localhost:${APP_PORT} | `admin@agenda.local` / `password` |
| Barbearia | http://barbearia.localhost:${APP_PORT} | `barbearia@agenda.local` / `password` |
| Cookies (modo produtos) | http://cookies.localhost:${APP_PORT} | `cookies@agenda.local` / `password` |

A raiz (`http://localhost:${APP_PORT}`) é a **landing comercial**, com o contato para novos clientes.
| Manicure | http://manicure.localhost:${APP_PORT} | `manicure@agenda.local` / `password` |
| Personal trainer | http://personal.localhost:${APP_PORT} | `personal@agenda.local` / `password` |

O macOS e os navegadores modernos resolvem `*.localhost` para `127.0.0.1` automaticamente.
Se o seu ambiente não resolver, adicione ao `/etc/hosts`:

```
127.0.0.1 barbearia.localhost manicure.localhost personal.localhost cookies.localhost
```

O formato com hífen também é aceito (`http://barbearia-localhost:${APP_PORT}`).

---

## Os três perfis

### 1. Administrador (domínio base)

- Visão geral com métricas da plataforma e agendamentos recentes de todos os clientes
- **Relatórios** agregados e quebrados por cliente: atendimentos, cancelamentos, faturamento e eNPS
- **Financeiro**: catálogo de planos, assinaturas, parceiros que vendem por comissão, custos de
  infraestrutura, MRR e lucro líquido — tudo em `/admin/financeiro`
- **Contrata o plano de cada cliente na própria tela de cadastro do cliente**, com parceiro, preço,
  comissão e data de início — e vê ali mesmo quantos profissionais e unidades o plano ainda permite
- Define o **modo** de cada cliente (serviços ou produtos) e se ele faz entrega
- CRUD de clientes: criar, editar, **inativar/ativar** e remover
- Define para cada cliente: subdomínio, cores, fuso horário, intervalo entre agendamentos,
  antecedência mínima, janela de agendamento, plano contratado e o login do responsável

Quando um cliente é inativado, seu subdomínio passa a responder uma página de indisponibilidade (HTTP 403).

### 2. Cliente (subdomínio, área logada em `/painel`)

- **Agenda do dia** — grade de horários do dia com quem agendou, navegação por dia/semana e ações rápidas (confirmar, concluir, cancelar)
- **Agendamentos** — lista completa com filtros por período, status e busca por nome/telefone/código
- **Serviços / Produtos** — CRUD do catálogo; em modo serviços cada item diz quantos blocos consome (ex: *Cabelo e Barba* consome 2 seguidos)
- **Profissionais** — CRUD da equipe; ligando a opção, cada pessoa ganha a própria agenda
- **Novo agendamento** — agendamento manual pelo painel, com **recorrência** (semanal, quinzenal,
  mensal ou diária) para pacotes fechados
- **Relatórios** — atendimentos, cancelamentos e faturamento de hoje, dos últimos 7 dias e do mês,
  com gráfico de 14 dias
- **Avaliações** — eNPS de quem agendou e espaço para o próprio dono avaliar o sistema
- **Locais** — CRUD das unidades de atendimento (loja, parque, domicílio), cada uma com agenda própria
- **Aviso em tempo real** — um toast aparece no painel alguns minutos antes de cada atendimento, com
  quem agendou, o serviço, o local e o telefone
- **Configurações** — em abas:
  - *Horários*: abertura e fechamento por dia, com vários períodos por dia (ex: manhã e tarde) e botão **Replicar** para copiar o mesmo horário para outros dias
  - *Agendamento*: intervalo entre um agendamento e outro, antecedência mínima, janela máxima,
    fuso horário, **quantos minutos antes o aviso dispara** (padrão 20), se o cliente final escolhe
    a unidade, se cada profissional tem agenda própria e se o convite de avaliação aparece
  - *WhatsApp*: a mensagem que abre no `wa.me`, com marcadores e pré-visualização
  - *Aparência*: cor principal, cor secundária e logotipo

### Pagamento e cobrança

Cada atendimento ou pedido entregue é marcado como **pago** ou fica **em aberto**, com a forma de
pagamento registrada. O que ficou em aberto vira a tela "A receber", com o total somado — e um
aviso automático (no celular, mesmo com o app fechado) depois do prazo que você escolher. A
cobrança sai pronta no WhatsApp, com nome, valor e data.

### Férias e bloqueios

Feche um dia, uma semana ou só o fim da tarde — os horários somem da página pública na hora. Antes
de salvar, a tela já mostra **quem tinha agendado naquele período**, e depois você remarca cada um
em dois cliques ou cancela, sempre com a mensagem pronta do WhatsApp. Dá para fechar só uma unidade
ou só um profissional.

### Tema claro e escuro

Botão no cabeçalho do painel, do administrador e da página pública. Sem escolha salva, o sistema
segue o tema do aparelho. A preferência fica no navegador de quem usa, não no cadastro.

### Aplicativo no celular (PWA)

Cada cliente tem o **próprio aplicativo instalável**: o manifesto é gerado na hora com o nome, a
cor e o logotipo dele. No Android e no desktop aparece o botão "Instalar"; no iPhone, as instruções
do Safari. Instalado, abre em tela cheia, com o ícone do negócio — sem passar por loja de aplicativos.

### 3. Visitante (subdomínio, sem login)

Tela desenhada como app mobile: um passo por vez, com barra de progresso e botão fixo no rodapé.
No topo há um acesso discreto ao login, para o dono do negócio chegar ao painel pelo próprio endereço.
Escolher a unidade → escolher o profissional → escolher o serviço → escolher o dia numa grade de
mês → escolher o horário → informar os dados. Unidade e profissional só aparecem quando o cliente
usa esses recursos e há mais de uma opção.
Ao confirmar, recebe um comprovante com código de acompanhamento.

No desktop a mesma tela vira um painel centrado em formato de celular. Tudo é pintado com a cor
e o logotipo do próprio cliente.

Horários indisponíveis aparecem desabilitados, com o motivo no *tooltip*: já reservado,
sem tempo suficiente antes do fechamento, ou fora da antecedência mínima.

---

## Como funciona a resolução por subdomínio

`App\Http\Middleware\ResolveTenant` é o **primeiro** middleware do grupo `web` — ele roda antes do
*route model binding*, o que garante que todo registro resolvido por rota já venha filtrado pelo cliente correto.

1. Lê o `Host` da requisição e remove o sufixo `.localhost` (ou `-localhost`), definido em `APP_CENTRAL_DOMAIN`
2. Sem sufixo → contexto **central** (administrador)
3. Com sufixo → busca o `Tenant` pelo slug; se não existir devolve 404, se estiver inativo devolve 403
4. Cliente encontrado → registra em `App\Support\TenantContext` e aplica o fuso horário dele

A partir daí, o trait `App\Models\Concerns\BelongsToTenant` aplica um *global scope* em `Service`,
`BusinessHour` e `Appointment`, e preenche o `tenant_id` automaticamente na criação. Um cliente
nunca enxerga nem grava dados de outro.

As rotas são separadas pelos middlewares `central` e `tenant`; o painel ainda exige `auth` + `tenant.user`,
e a área do administrador exige `auth` + `admin`.

---

## Motor de disponibilidade

`App\Services\AvailabilityService` monta a grade de horários de um dia:

1. Busca os períodos de funcionamento do dia da semana (podem ser vários)
2. Fatia cada período em blocos de `slot_interval_minutes`, descartando o que não couber antes do fechamento
3. Marca como ocupados os blocos cobertos por agendamentos não cancelados — **por unidade**, quando
   o cliente usa unidades
4. Para um serviço de N blocos, um horário só é oferecido se os N blocos seguintes estiverem livres
   **dentro do mesmo período** — ou seja, um combo nunca atravessa o intervalo de almoço

O resultado é cacheado no Valkey por 5 minutos, com chave versionada por cliente
(`tenant:{id}:v{versão}:day:{data}`). Qualquer mudança em horários, serviços ou configurações
incrementa a versão e invalida o cache inteiro daquele cliente; um novo agendamento invalida
apenas o dia afetado.

A gravação acontece dentro de um *lock* no Valkey por cliente + data, e a disponibilidade é
reconferida dentro do lock — duas pessoas não conseguem reservar o mesmo horário.

---

## Aviso em tempo real

O container `scheduler` roda `appointments:remind` a cada minuto. O comando procura, para cada
cliente, os agendamentos que começam dentro da janela configurada (`reminder_minutes_before`,
padrão 20 minutos), dispara o evento `AppointmentReminder` e marca `reminded_at` para não repetir.

O evento é `ShouldBroadcast`: vai para a fila no Valkey, o worker publica no **Reverb** e o painel,
que está assinando o canal privado `tenant.{id}.appointments`, mostra o toast na hora — sem
recarregar a página.

O canal é privado e por cliente: a autorização em `routes/channels.php` confere que o usuário
pertence àquele cliente **e** que o subdomínio acessado é o dele.

Para testar sem esperar:

```bash
docker compose exec app php artisan appointments:remind
```

> Em Docker o navegador fala com o Reverb em `localhost:8083` e o PHP fala em `reverb:8080`.
> Por isso existem as variáveis `REVERB_API_HOST` / `REVERB_API_PORT` separadas das `REVERB_HOST` /
> `REVERB_PORT`. Trocar uma pela outra faz o evento sumir em silêncio.

---

## Unidades

Cada cliente decide se quer trabalhar com unidades, num botão em *Configurações → Agendamento*.
Com a opção ligada, **cada unidade tem a própria agenda**: reservar 14:00 na Unidade Centro não
ocupa 14:00 na Unidade Pinheiros.

| `locations_enabled` | Unidades ativas | O que o visitante vê |
|---|---|---|
| desligado | qualquer | fluxo normal, sem unidade |
| ligado | nenhuma | fluxo normal; o painel avisa para cadastrar uma |
| ligado | uma | unidade pré-selecionada, sem passo extra |
| ligado | duas ou mais | **a unidade é a primeira escolha**, antes do serviço |

A unidade escolhida aparece no comprovante, na agenda do painel (com seletor no topo, uma unidade
por vez) e no aviso em tempo real.

> Horário de funcionamento e serviços continuam sendo do cliente, não da unidade. Unidades com
> expediente ou catálogo próprios seriam o próximo passo.

---

## Aviso no WhatsApp

Não há integração com a API do WhatsApp — e para o volume de um salão isso não faz falta. O painel
monta um link `wa.me` com a mensagem já escrita: o dono toca em **Avisar no WhatsApp**, o app abre
com o texto pronto no número do cliente e ele só dá enviar. Sem custo, sem aprovação de template,
e a mensagem sai do número real do negócio.

O botão aparece em três lugares: na agenda do dia, na lista de agendamentos e no próprio aviso de
horário que chega em tempo real.

A mensagem é editável por cliente em *Configurações → WhatsApp*, com pré-visualização ao vivo e
estes marcadores:

`{cliente}` · `{negocio}` · `{servico}` · `{data}` · `{hora}` · `{local}` · `{codigo}`

O telefone é normalizado automaticamente (só dígitos, com DDI 55 quando faltar).

---

## Profissionais e recorrência

**Agenda por pessoa.** Uma barbearia com cinco barbeiros liga a opção em *Configurações →
Agendamento* e cada um passa a ter a própria agenda: reservar 14:00 com o Marcos não ocupa 14:00 com
o Rodrigo. No wizard público a ordem fica **unidade → profissional → serviço → data → horário**, e
cada passo só aparece quando há mais de uma opção.

Profissional pode ser fixo de uma unidade ou volante (atende em todas).

**Recorrência.** Pelo painel dá para agendar manualmente e repetir: semanal, quinzenal, mensal ou
diária, de 1 a 52 vezes. É o caso do pacote de manicure toda quinta ou do cliente fixo da barbearia.

A tela mostra as datas geradas antes de salvar, marcando quais estão livres. Datas ocupadas são
**puladas, não travam o pacote inteiro** — e o aviso diz quantas foram. Cancelar a recorrência
remove os agendamentos futuros e preserva o histórico.

---

## Relatórios e avaliações

O painel do cliente e o do administrador têm o mesmo relatório, em escalas diferentes:

| Métrica | O que conta |
|---|---|
| Atendimentos | tudo que não foi cancelado |
| Cancelamentos | só os cancelados |
| Faturamento | preço dos **concluídos** — o que entrou |
| Previsto | preço dos não cancelados — o que deve entrar |

Três janelas fixas (hoje, últimos 7 dias, mês atual) e um gráfico dos últimos 14 dias alternando
entre as três métricas. No admin, tudo isso também **quebrado por cliente**.

**eNPS.** Quem agenda recebe um convite opcional na tela de confirmação: uma nota de 0 a 10 mais
praticidade, sistema e funcionalidades. O dono do negócio avalia o sistema pelo próprio painel. O
admin vê os dois lados, agregados e por cliente.

O cálculo é o padrão: `%promotores (9–10) − %detratores (0–6)`.

---

## Dois modos: serviços ou produtos

Cada cliente nasce com um modo, escolhido **por você no painel do administrador**:

| | Serviços | Produtos |
|---|---|---|
| Para quem | barbearia, manicure, personal | confeitaria, marmita, artesanato |
| O visitante | escolhe um serviço e um horário | monta um carrinho com quantidades |
| Recebimento | vai até o local | retirada ou entrega, com taxa configurável |
| Bloco de tempo | horário do atendimento | janela de retirada/entrega |
| O painel diz | "Agenda do dia", "Serviços" | "Pedidos do dia", "Produtos" |

O modo troca o vocabulário do painel inteiro e o fluxo público. O resto — marca, unidades,
relatórios, avaliações, lembretes e WhatsApp — funciona igual nos dois.

Internamente **um pedido é um agendamento com itens**: a mesma tabela, com `fulfillment`,
endereço de entrega e as linhas do carrinho. Foi essa decisão que deixou relatórios, avisos em
tempo real, WhatsApp e avaliações funcionarem no modo produtos sem nenhuma adaptação.

O tenant de demonstração `cookies` já vem configurado assim, com entrega a R$ 12,00.

---

## Notificações no navegador

Com o painel aberto — no computador ou no celular — cada pedido ou agendamento novo dispara:

1. um **card na tela**, na cor da marca do cliente
2. um **alerta sonoro** (tom gerado em código, sem arquivo de áudio)
3. uma **notificação do sistema operacional**, se o usuário permitir

O sino no topo do painel pede a permissão e liga/desliga o som. Cada camada degrada sozinha: sem
permissão, o card e o som continuam; sem áudio, o card continua.

> Notificação com o navegador **fechado** exige Web Push (service worker + chaves VAPID) e, no
> iPhone, que o site seja instalado na tela de início. Não está implementado.

---

## Material comercial

Em `docs/`:

| Arquivo | Para quem |
|---|---|
| `Marcai-Agendamentos.pptx` | Apresentação para barbearia, salão, manicure, personal |
| `Marcai-Pedidos.pptx` | Apresentação para confeitaria, marmita, encomendas |
| `Marcai-Custos-e-Precificacao.pdf` | **Uso interno** — preços, comissão, custos e margem |
| `screenshots/` | Prints reais do sistema, usados nas apresentações |

As apresentações têm transição e animação de entrada nos prints, e **não mencionam comissão,
custo nem margem**. Isso vive só no PDF interno.

Para recapturar os prints depois de mudar a interface:

```bash
docker compose exec node npm run build && rm -f public/hot && docker compose exec node node scripts/screenshots.mjs
```

> Depois de recapturar, rode `docker compose restart node` para voltar ao modo de desenvolvimento.

---

## Estrutura

```
app/
├── Enums/            UserRole, Weekday, AppointmentStatus, RecurrenceFrequency,
│                     ReviewAuthor  (backed int, com label())
├── Http/
│   ├── Controllers/
│   │   ├── Admin/    Dashboard, Tenant, Report
│   │   ├── Panel/    Dashboard, Appointment, Service, Location, Professional,
│   │   │              Report, Review, Settings
│   │   ├── PublicSite/ Booking, Review
│   │   └── Auth/     Login
│   ├── Middleware/   ResolveTenant, EnsureTenant, EnsureCentral, EnsureAdmin,
│   │                 EnsureTenantUser, HandleInertiaRequests
│   └── Requests/     Form Requests separados para Store e Update (mensagens em PT-BR)
├── Models/           Tenant, User, Service, Location, Professional, BusinessHour,
│                     Appointment, AppointmentSeries, Review
├── Events/           AppointmentReminder (broadcast)
├── Console/Commands/ SendAppointmentReminders
├── Services/         TenantService, ServiceService, LocationService, ProfessionalService,
│                     BusinessHourService, AppointmentService, AvailabilityService,
│                     RecurrenceService, ReminderService, ReportService, ReviewService
└── Support/          TenantContext, WhatsAppMessage

resources/js/
├── Layouts/          AdminLayout, PanelLayout, PublicLayout
├── Components/       Botões, inputs, ColorPicker, StatusToggle, EmptyState, ...
└── Pages/            Central, Admin, Panel, PublicSite, Auth, Errors
```

O fluxo é sempre **Rota → Controller (fino) → Service (regra de negócio) → Model**,
e todas as respostas passam por `Inertia::render()` — a única exceção é a rota
`GET /disponibilidade`, consumida via AJAX pela página pública.

---

## Modelo de dados

| Tabela | Observações |
|---|---|
| `tenants` | slug (subdomínio), `mode` (serviços/produtos), cores, logotipo, fuso, intervalos, `reminder_minutes_before`, `locations_enabled`, `professionals_enabled`, `reviews_enabled`, `delivery_enabled`, `delivery_fee`, `whatsapp_template`, `active` |
| `users` | `tenant_id` nulo para o administrador, `role` (enum), `active` |
| `services` | `slots` = quantos blocos o serviço consome, cor, preço, ordem |
| `business_hours` | um registro por período; vários por dia da semana |
| `locations` | unidades: nome, endereço, ponto de referência, `active`. Cada uma tem agenda própria |
| `professionals` | equipe: nome, função, unidade (opcional), cor, `active`. Cada um tem agenda própria |
| `appointment_series` | recorrências: frequência, nº de repetições, data inicial e final |
| `reviews` | eNPS de quem agendou e do próprio cliente, com notas por aspecto |
| `plans` / `subscriptions` | planos comerciais e o que cada cliente paga, com comissão congelada |
| `partners` / `platform_costs` | quem vende por comissão e os custos da plataforma |
| `appointment_items` | linhas do carrinho no modo produtos: produto, quantidade, preço unitário e total |
| `appointments` | agendamento **e** pedido: `code` público, dados do cliente, data, janela, preço total, status, `location_id`, `professional_id`, `series_id`, `fulfillment`, `delivery_address` e `reminded_at` |

Todas usam `SoftDeletes` e têm factory.

---

## Comandos úteis

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec app php artisan migrate:fresh --seed
```

```bash
docker compose exec app php artisan tinker
```

```bash
docker compose logs -f app
```

Para gerar os assets de produção em vez do Vite em modo dev:

```bash
docker compose exec node npm run build
```

### Publicar em produção

O deploy é automático: um timer do systemd no servidor olha o `origin/main` a cada 2 minutos e,
quando aparece commit novo, roda `scripts/deploy.sh` — `git pull`, `build`, `up -d`, restart do
`queue`/`scheduler`/`reverb` e um health check. Build quebrado não sobe: a versão anterior
continua servindo. `git push` é o deploy.

```bash
journalctl -u marcai-deploy -f          # acompanhar no servidor
cd ~/app && ./scripts/deploy.sh --force # forçar sem esperar o timer
```

Detalhes e instalação em [docs/DEPLOY.md](docs/DEPLOY.md).

---

## Testes

183 testes de feature cobrindo resolução de subdomínio, isolamento entre clientes, autenticação por
contexto, agendamento público, unidades e profissionais (agendas separadas, toggles, filtros do
painel), recorrência (geração de datas, conflitos pulados, cancelamento da série), relatórios
(janelas, faturamento vs previsto, agregação por cliente), avaliações (eNPS, uma por agendamento,
isolamento), lembretes em tempo real, a mensagem de WhatsApp e o modo produtos (carrinho, taxa de entrega,
endereço obrigatório, rotas que se recusam mutuamente e o evento de pedido novo) e os limites de
plano (bloqueio ao estourar profissionais ou unidades, plano ilimitado, cliente sem assinatura),
o manifesto do aplicativo por cliente, o freio de emissão de certificado por subdomínio, as
inscrições de push e os bloqueios de agenda (dia fechado, saída antecipada, bloqueio por unidade ou
profissional, conflitos e remarcação), a confirmação de pagamento com alerta de cobrança e o upload
de foto dos produtos e a troca de senha.

```bash
docker compose exec app php artisan test
```

---

## Licença

Software proprietário. Copyright (c) 2026 Antonio Gabriel — todos os direitos reservados. Ver
[LICENSE](LICENSE).

As dependências de terceiros são todas permissivas (MIT, BSD, Apache, ISC) e nenhuma exige abrir o
código. A auditoria completa está em
[docs/LICENCAS-DE-TERCEIROS.md](docs/LICENCAS-DE-TERCEIROS.md).
