---
paths:
  - "**/SetupAssistant*"
  - "resources/js/Pages/Panel/SetupAssistant.vue"
  - "config/services.php"
---

## Preencher com IA (primeira configuração)

Desde 06/11/2026 o dono cadastra serviços (ou produtos) e horários escrevendo do jeito dele ou mandando a foto da tabela de preços:
`/painel/configurar-com-ia` (grupo `tenant.owner`, `Panel\SetupAssistantController` → `SetupAssistantService`). É a **única integração
com IA** do Marcaí e a única que manda dado para fora do Brasil (Anthropic, nos EUA); a política de privacidade (seção 4) diz isso.

| Peça | Regra |
|---|---|
| chave | `ANTHROPIC_API_KEY` só no `.env` do servidor (`services.anthropic.key`), workspace "Marcaí" com limite de gasto no console da Anthropic. Sem chave, `enabled()` é falso: a tela manda para o formulário, os links somem e nada é chamado |
| modelo | texto → `claude-haiku-5-5` (esforço `low`); foto → `claude-sonnet-5-5` (esforço `medium`). Trocáveis por `ANTHROPIC_TEXT_MODEL` / `ANTHROPIC_IMAGE_MODEL` |
| chamada | SDK oficial `anthropic-ai/sdk`, saída em JSON Schema (`outputConfig.format`), 90 s de limite e 1 nova tentativa. Só vai o que o dono escreveu ou fotografou, mais o segmento e o modo do negócio; **nunca dado de quem agenda** |
| resposta | `normalize()` desconfia de tudo: item sem nome sai, preço fora de 0–999.999,99 e duração fora de 5–600 min viram nulos, horário inválido ou fechando antes de abrir sai, no máximo 40 itens |
| rascunho | fica na sessão (`setup_draft`) até cadastrar ou "Começar de novo"; **nada é gravado antes da confirmação** |
| cadastrar | `apply()` cria pelo `ServiceService::create()` (slug, `normalizeSlots()`, `bumpVersion()`), com a duração arredondada para cima em blocos (1 a 20) e cores do `COLORS`; horários só com "Usar estes horários" marcado, pelo `BusinessHourService::sync()`, que **substitui** o expediente (dia ausente fica fechado) |
| limite | `throttle:setup-assistant` por negócio: 3 por minuto e `DAILY_LIMIT` (10) por dia, com erro em `text` |
| log | canal `ai` (`storage/logs/ai.log`, 90 dias): negócio, modelo, texto ou foto, tempo, tokens, `stop_reason` e quantos itens vieram; falha registra só a classe do erro. Nunca o texto, a foto nem a chave |

O passo "Cadastre seus serviços" dos primeiros passos aponta para cá quando a IA está ligada, e Serviços ganha **Preencher com IA**
no cabeçalho e no estado vazio. Falha da API (fora do ar, sem crédito, limite de gasto) vira "Não deu para ler agora..." e o
cadastro manual segue normal. `SetupAssistantTest` cobre com o `request()` falso (partial mock): nenhum teste chama a API de verdade.
