---
paths:
  - "**/*WhatsApp*"
  - "resources/js/Pages/Panel/Settings/**"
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
