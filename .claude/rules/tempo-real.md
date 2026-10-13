---
paths:
  - "**/*Reminder*"
  - "**/*Push*"
  - "**/*Broadcast*"
  - "**/*Channel*"
  - "app/Events/**"
  - "app/Listeners/**"
  - "routes/channels.php"
  - "config/broadcasting.php"
  - "config/webpush.php"
  - "public/sw.js"
  - "resources/js/notifications.js"
  - "resources/js/echo.js"
  - "**/NotificationCenter.vue"
  - "**/NotificationBell.vue"
  - "**/ReminderToast.vue"
  - "**/*Vapid*"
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
