---
paths:
  - "**/*Throttle*"
  - "**/AppServiceProvider.php"
  - "**/*Presence*"
  - "**/*AccessLog*"
  - "**/*Access*"
  - "**/*Funnel*"
  - "**/*Online*"
  - "resources/js/presence.js"
  - "resources/js/funnel.js"
  - "**/*SecurityLimits*"
  - "**/LoginController.php"
  - "bootstrap/app.php"
---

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

A tela mostra **Hoje** (visitas e origem de cada uma), as três etapas com a taxa entre elas, o gráfico de visitas
**empilhado por origem** (`series[].by_source`), as origens do período e o **Dia a dia** (`daily`: só os dias com movimento, do
mais recente, com as origens de cada dia). Tudo sai das mesmas linhas de `funnel_daily`. Referrer de um subdomínio de negócio
vira **`paginas`** ("Páginas dos negócios"); só o domínio central (e o `www.`) continua "direto". TikTok, YouTube e LinkedIn
têm origem própria. "Direto" é também quem abre pelo app do WhatsApp ou do Instagram, que escondem o referrer: o texto da
tela explica isso e pede links com `?origem=`.

Link da bio do Instagram: `https://marcaionline.com.br/?origem=instagram`. A Prospecção usa `?origem=prospeccao`. A landing rola até
qualquer `#id` da URL depois de montar (`#planos`, `#vitrine`, `#gestao`, `#como-funciona`). `#arena`, `#tatuagem`, `#domicilio` e `#sempre` são
abas da seção `#jeito`: a landing abre a aba e rola até a seção.
