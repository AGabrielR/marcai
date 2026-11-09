---
paths:
  - "**/*Announcement*"
  - "**/*Inbox*"
  - "**/*Material*"
  - "**/SafeLink*"
  - "**/*Attachment*"
  - "scripts/publicar-materiais.sh"
  - "resources/js/announcements.js"
---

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

O remetente vê "lido por X de Y" e **quem** leu. O dono vê o nome de cada pessoa da equipe; o administrador, desde
09/11/2026 (a pedido do dono do projeto), vê o nome e o negócio de cada destinatário (ou "Vendedor"), para saber quem
abriu o comunicado da plataforma. Antes ele só via a contagem.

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
máquina que gerou os arquivos em `docs/`. Os **guias** entram no topo como links (`link` no `CATALOG`, sem arquivo; ver
`guias.md`): os dois Guias do Marcaí são públicos e o Guia do vendedor exige login. As antigas cartilhas "Conheça" saíram;
`/materiais/conheca-*` responde 301 para o guia. As apresentações exigem login. A apresentação de planos saiu em 06/11/2026: o preço está na landing, aberto para todos. Material novo entra no `CATALOG` e na lista do script. O script sobrescreve os mesmos nomes (o disco não
cresce a cada publicação), e o backup diário **não** copia `materiais/` — os arquivos se regeram a partir de `docs/`.
