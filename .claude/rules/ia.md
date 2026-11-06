---
paths:
  - "app/Services/Assistant/**"
  - "**/AssistantController.php"
  - "app/Http/Requests/Assistant/**"
  - "app/Models/AssistantMessage.php"
  - "resources/js/Pages/Panel/Assistant.vue"
  - "resources/js/Components/AssistantActionCard.vue"
  - "config/services.php"
---

## Marcaí IA (módulo `assistant`)

Desde 06/11/2026 o dono configura o negócio conversando: `/painel/assistente` (grupo `tenant.owner` + `module:assistant`,
`Panel\AssistantController` → `App\Services\Assistant\AssistantService`, com as propostas em `AssistantActions`). É um **módulo**
como os outros (`TenantModules`, nasce ligado, desliga em Configurações → Módulos) e a **única integração com IA** do Marcaí,
também a única que manda dado para fora do Brasil (Anthropic, nos EUA). A política de privacidade (seções 1 e 4) diz isso.

### Regra de ouro: a IA só propõe

A resposta da IA é JSON (`outputConfig.format`): `messages` (1 a 3 mensagens curtas), `actions` e `suggestions` (até 4 respostas
prontas). Cada `action` vira um **cartão** (`AssistantActionCard.vue`) que o dono edita e **confirma ou descarta**; só o confirmar
grava, pela mesma porta do painel. Nada é gravado direto da resposta da IA.

| Proposta | Grava por | Observação |
|---|---|---|
| `examples` | `ServiceService::delete()` / `toggleActive()` | tirar exemplos da demonstração: some se nunca teve agendamento, senão fica desativado |
| `services` | `ServiceService::create()` | duração arredondada para cima em blocos (1 a 20) |
| `hours` | `BusinessHourService::sync()` | **substitui** o expediente; dia ausente fica fechado |
| `contact` | `TenantService::update()` (`phone`, `address`) | campo vazio não apaga o que existe |
| `rules` | `TenantService::update()` | intervalo, antecedência mínima e até quantos dias |
| `team` | `ProfessionalService::create()` | respeita `PlanLimitService`, liga `professionals_enabled`, serviços pelo nome |
| `colors` | `TenantService::updateAppearance()` | só hexadecimal |
| `appointments` | `RecurrenceService::create()` (uma ocorrência) | importar a agenda: só de hoje em diante, telefone obrigatório (`BrazilianPhone`), serviço do próprio negócio; ocupado ou fora do expediente fica de fora e o resultado lista |

Modo produtos só recebe `services`, `hours`, `contact` e `colors` (`AssistantActions::allowed()`). `normalize()` desconfia de tudo
o que a IA devolve (tipo fora da lista, preço, duração, horário, data passada, cor) e `ApplyAssistantActionRequest` valida de novo o
que o dono confirmou, pelo tipo guardado na mensagem. Proposta já resolvida não aplica de novo.

### Negócio que veio da prospecção

A página de demonstração nasce com os itens e o horário do modelo do segmento (`ProspectService::applyTemplate()`), e o "Tornar
cliente" mantém tudo. Para o guia não dar isso como pronto: `exampleServices()` (negócio com `Prospect` apontando para ele, item
ativo com nome igual a algum item de `DemoTemplates`) e `exampleHours()` (expediente idêntico ao modelo do `niche` do contato).
Havendo exemplo, o guia abre com **Trocar os exemplos da página de demonstração pelos seus**, "Serviços" só conta os que não são
exemplo e o horário aparece como "o atual veio da demonstração". No estado que vai para a IA, os dois levam a marca `[EXEMPLO da
demonstração]`, e o prompt manda começar por eles. Locais (quadras da Arena) e regiões a domicílio de exemplo não entram: o
assistente não mexe nesses cadastros.

### Guia, limite e custo

- **Guia** (`guide()`): a lista do que dá para configurar, com o que já está pronto e **Fazer agora** em todos os itens (preenche a caixa de texto com o pedido), aparece no topo; com a conversa vazia, a tela
  abre com três mensagens fixas (sem chamar a IA) e sugere o próximo passo pendente. A cada mensagem vai junto o **estado atual** do
  negócio, para a IA saber o que falta e guiar um passo por vez.
- **Limite explícito**: `DAILY_LIMIT` (15) mensagens enviadas por negócio por dia, contadas no banco (dia no fuso do negócio,
  convertido para o fuso do app), e "Restam X de 15 mensagens hoje" na tela. Confirmar e descartar não contam; falha da API apaga a
  mensagem e não conta. `throttle:assistant`: 4 por minuto.
- **Modelos**: sem anexo, `claude-haiku-5-5` (esforço `low`); com foto ou PDF, `claude-sonnet-5-5` (esforço `medium`). Trocáveis por
  `ANTHROPIC_TEXT_MODEL` / `ANTHROPIC_IMAGE_MODEL`. Chave em `ANTHROPIC_API_KEY`, só no `.env` do servidor, num workspace com limite de
  gasto no console da Anthropic. Sem chave, a tela diz que não está disponível e nada é chamado.
- **Foto** acima de 1568px ou 3,5 MB é reduzida com GD antes de ir (`shrink()`); PDF vai como `document`. Arquivo até 10 MB, **não é
  guardado**: só vai na mensagem em que foi enviado.

### Histórico sem bloco de raciocínio

O histórico vai como **texto puro** (últimas 30 mensagens, começando por uma do dono): a mensagem do dono com "[anexou uma foto]", e
a resposta da IA com o resumo das propostas e do que o dono fez com elas. **Nunca reenvie blocos de `thinking`**: nos modelos 5.5 eles
ficam presos à conversa e ao modelo, e editar o histórico (tirar a foto, trocar Haiku por Sonnet) faria a API recusar a chamada.

### Dados

`assistant_messages` (sem `SoftDeletes`, fora da auditoria) pode ter nome e telefone de clientes da agenda importada: "Apagar
conversa" apaga de verdade e `marcai:purgar` apaga o que passou de `RETENTION_DAYS` (30). O log `ai` (`storage/logs/ai.log`, 90 dias)
guarda negócio, modelo, anexo, tempo, tokens, `stop_reason` e os tipos de proposta; falha guarda só a classe do erro. **Nunca** o
texto, a foto, o PDF, a chave ou o conteúdo das propostas.

**Nome:** na tela é **Marcaí IA** ("o agente de configuração"), nunca "Assistente com IA" (pedido do dono do projeto em 06/11/2026).
**Menu:** fica **sempre em destaque** (`highlight`: só contorno na cor da marca, sem fundo) e leva o selo **Novo** até a primeira visita
(lembrado no `localStorage`, `marcai_seen_badges`; `badge` no `navigation` do `PanelLayout`).
**Tela:** é um chat e nada mais. Uma linha com "Sua configuração: X de Y" (abre a lista; cada item é um **Fazer agora** que preenche a
caixa de texto), uma mensagem de abertura sem chamar a IA, as sugestões logo acima da caixa de texto, e o limite numa linha discreta
embaixo dela. O cartão de proposta mostra um **resumo** com Confirmar, Editar e Descartar; os campos só aparecem em Editar (a
importação da agenda já abre editando quando falta telefone ou serviço). Não volte a empilhar blocos antes do chat. Serviços tem "Configurar com IA" no cabeçalho e no estado vazio, e o passo "Cadastre
seus serviços" dos primeiros passos aponta para o assistente quando ele está disponível. `AssistantTest` cobre com o `request()`
falso: nenhum teste chama a API de verdade.
