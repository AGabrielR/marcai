---
paths:
  - "**/*Prospect*"
  - "**/DemoTemplates*"
  - "**/*FreePage*"
  - "**/*Demo*"
  - "resources/demo-photos/**"
---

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
- **Cada item de exemplo tem foto** (5º campo do item em `DemoTemplates`): 61 fotos do Unsplash (licença livre, sem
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
  aula experimental nascem como turma, e o personal no box é individual. A aula em grupo
  da Arena também é turma (4). A categoria do Maps com crossfit, cross training ou funcional cai nele antes de `personal`.
- **Academia** (`academia`, desde 29/10/2026): aulas em grupo como turma por horário (spinning 20, ritmos 25, barra 20, funcional 15, experimental 10), com
  preço de diária para quem não é aluno, mais avaliação e personal individuais. Antes "academia" caía em `personal`, que só tem aula
  individual; hoje `personal` pega só personal e pilates.
- **Confeitaria**: o primeiro item é **Bolo personalizado**, sem preço e com `QuoteForm::Bolo` (o 6º campo vale também em modo
  produtos); os outros produtos vão para o carrinho como sempre.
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
