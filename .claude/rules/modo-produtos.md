---
paths:
  - "**/*Order*"
  - "**/TenantMode*"
  - "**/ServiceService.php"
  - "**/ServiceController.php"
  - "resources/js/Pages/PublicSite/Order.vue"
  - "resources/js/Pages/Panel/Services/**"
  - "resources/js/Pages/Panel/Orders/**"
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
