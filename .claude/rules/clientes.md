---
paths:
  - "**/*Customer*"
  - "**/*FamilyNames*"
  - "**/*Device*"
  - "**/ReturningShortcuts.vue"
  - "resources/js/remembered.js"
  - "**/Phone.php"
  - "**/*Purge*"
---

## Clientes (quem agenda)

`Customer` é a pessoa que agenda ou pede, **dentro de um negócio**. Antes dele, a mesma cliente de
toda semana era 40 linhas soltas em `appointments`; agora ela tem histórico, total gasto e dá para
saber quem parou de vir. É a fundação de um futuro clube de assinatura — que **não** existe ainda.

### A chave é `Phone::normalize()`, dentro do negócio

`customers.phone` guarda os dígitos de `Phone::normalize()` (mutator no model), e o índice é
`unique(tenant_id, phone)`. Por isso `(67) 9999-0002`, `6799990002` e `(67) 99999-0002` são o
**mesmo** cliente, e `(11) 3333-1010` continua um fixo de 10 dígitos.

**Nunca** único na plataforma: quem corta cabelo na barbearia A e faz unha no salão B são dois
clientes, um de cada negócio — é a divisão de LGPD de *Paginas legais*: o dado de quem agenda
pertence ao negócio. E nunca reimplemente a normalização: variação nova entra no `Phone`.

### O retrato fica, o vínculo entra ao lado

`appointments.customer_id` e `appointment_series.customer_id` são anuláveis, com `nullOnDelete`.
`customer_name`, `customer_phone` e `customer_email` **continuam** em `appointments`: são o retrato
do que foi digitado naquele agendamento, e WhatsApp, lembrete, push, relatórios, avaliações e o
payload do Reverb leem essas colunas. Editar o cliente não reescreve agendamento antigo.

### Um lugar só para resolver o cliente

`CustomerService::resolve($tenant, $phone, $name, $email)` é chamado em **todo** caminho que cria
agendamento, dentro do lock/transação que já existia: `AppointmentService::book()`,
`OrderService::place()` e `RecurrenceService::create()` (painel, com ou sem recorrência — liga a
série e cada agendamento). Caminho novo de criação passa por ele.

| Situação | O que o `resolve` faz |
|---|---|
| telefone novo no negócio | cria com o nome digitado |
| cliente existente | **não** troca o nome (o dono pode ter corrigido "Ju" para "Juliana Alves"); só preenche e-mail vazio |
| cliente removido (soft) | restaura com nome e e-mail recém-digitados e **apaga as observações** antigas |
| telefone fora de 10–11 dígitos | não cria cliente; o agendamento nasce com `customer_id` nulo |

Duas criações simultâneas do mesmo telefone em dias diferentes usam locks diferentes: a segunda
toma `UniqueConstraintViolationException`, e o `resolve` busca de novo em vez de dar 500.

### Família no mesmo telefone (só no modo serviços)

O pai agenda para o filho com o próprio telefone e o nome do filho. O telefone acha o **responsável** (`customers.guardian_id`
nulo, dono do telefone); o nome decide **quem da família** é, em `CustomerService::resolveDetailed()` com as regras de
`App\Support\FamilyNames::match()`. Dependente é um `Customer` com `guardian_id` e **`phone` nulo** (o índice `unique(tenant_id,
phone)` não pode repetir o número); o contato dele é `Customer::contactPhone()`, o do responsável. Em modo produtos nada disso
acontece: o pedido é da casa, e o telefone continua sendo o cliente.

| Nome digitado (normalizado: sem acento, minúsculas, sem "da/de/do/dos/das/e") | Vai para |
|---|---|
| igual ao nome ou a um apelido (`customers.aliases`) de alguém da família | essa pessoa |
| uma palavra, e só um da família começa assim ou é o começo dela ("Ju" × "Juliana") | essa pessoa, e o nome vira apelido |
| uma palavra, e dois ou mais começam assim ("Antonio" com Antonio Reis e Antonio Gabriel) | o responsável, com `appointments.customer_unsure` |
| duas ou mais palavras, iguais nas duas primeiras a alguém ("Antonio Gabriel" × "Antonio Gabriel Reis") | essa pessoa, e vira apelido |
| duas ou mais palavras, e só alguém de nome com **uma** palavra igual à primeira ("Carlos" × "Carlos Mendes") | essa pessoa, com `customer_unsure` |
| nada disso | **pessoa nova** na família, com `reviewed_at` nulo ("Novo na família") |

O princípio é **na dúvida, separa ou marca "Confira", nunca junta**: juntar errado gasta o clube de outra pessoa sem ninguém ver;
separar errado vira a sugestão "Parece ser…?" na ficha (`FamilyNames::suggestion()`, pelo primeiro nome, nunca pelo sobrenome, senão
todo mundo da família se pareceria) e um clique resolve. **Juntar** (`merge()`) move agendamentos, séries, orçamentos e assinaturas,
transforma o nome em apelido e recobre o clube do que ainda não foi pago; **"É outra pessoa"** grava `reviewed_at`. No detalhe do
agendamento, "Para quem é" (`reassign()`, `PATCH /painel/agendamentos/{id}/cliente`) troca a pessoa, aprende o nome digitado e
recobre o clube; "Outra pessoa" cria o dependente com o nome digitado. O aparelho lembrado fica com o **responsável** (a família
divide o celular), e o histórico dos atalhos junta a família. Remover o responsável remove os dependentes; cada um é anonimizado pelo
`marcai:purgar`, porque `guardian_id` é `nullOnDelete`. `CustomerFamilyTest` cobre as regras, o caso Antonio × Antonio Gabriel e o
que a página pública não pode mostrar.

### A página pública não pode vazar nada

Ela **nunca** busca cliente pelo telefone, nem para preencher o nome. Qualquer um digita o telefone
de outra pessoa; isso viraria consulta pública de "de quem é este número". A associação acontece só
no servidor, depois do envio, e `AppointmentService::format()` — que alimenta a confirmação pública —
**não** leva nada do cliente: mostra o retrato digitado. Dado do cliente vai para o painel pelo
`CustomerController`, nunca pelo `format()`. `CustomerTest::test_the_public_pages_never_show_customer_data`
trava isso com alguém digitando o telefone de outra pessoa.

O único reconhecimento que a página pública faz é **pelo aparelho** (cookie), nunca pelo telefone — e
mesmo o aparelho só enxerga o que foi agendado **nele**. Ver *O de sempre*.

### Tela e regras de consulta

`/painel/clientes` é **só do dono** (grupo `tenant.owner`): a base de clientes é o dado mais sensível
do negócio, e o funcionário já vê nome e telefone de quem atende no próprio agendamento.

| Conceito | Regra |
|---|---|
| visita | agendamento **não cancelado** com data **até hoje** (fuso do cliente) |
| última / primeira visita | máximo / mínimo das visitas |
| total gasto | soma do preço dos **concluídos** — mesma regra de `revenue` no `ReportService` |
| sem vir há N dias | tem visita, e **nenhum** agendamento não cancelado a partir de hoje − N — quem já está marcado para a semana que vem não "sumiu". Atalhos 15/30/60/90 (`INACTIVE_DAYS`) e **Outro prazo**, de `INACTIVE_MIN` (5) a `INACTIVE_MAX` (365) dias, desde 22/11/2026 |

**Observações do cadastro no atendimento** (desde 22/11/2026): `formatForPanel()` leva `customer_notes` (as `customers.notes`) **só
para o dono** (`isCliente()`); funcionário recebe nulo, porque a ficha é da tela de Clientes, que ele não vê. O detalhe do atendimento
mostra no topo ("Observações do cadastro", separado de "Observações deste agendamento") e a Agenda do dia ganha o selo **Tem
observação**. As listas carregam `customer` junto (`with`), sem consulta por linha.

A busca procura no nome e, quando o termo parece telefone, no telefone pelos dígitos **e** pelo
`normalize()` do termo — digitar o número antigo sem o 9 acha o cliente. O link de "chamar de volta"
é `WhatsAppMessage::comebackLink()`.

### Backfill: `CustomerBackfill`

A migration 000039 roda o backfill no `migrate --force` do deploy. A mesma classe é usada pelo
`DatabaseSeeder` (que cria agendamento direto, sem `book()`) e pelo comando `php artisan
marcai:clientes`, que imprime o que fez.

- agrupa por tenant + `Phone::normalize(customer_phone)`, **incluindo agendamentos apagados**
- nome = o do agendamento mais recente; e-mail = o mais recente não vazio
- telefone fora de 10–11 dígitos depois de normalizar fica com `customer_id` nulo e é contado em
  `skipped` — não inventa cliente
- liga também as `appointment_series`
- idempotente: só toca linha com `customer_id` nulo e reaproveita cliente existente (inclusive o
  apagado) pelo telefone

Ele usa só `DB::table` e grava **só as colunas da 000039**. Coluna nova e obrigatória em `customers`
precisa de default, senão a 000039 quebra num `migrate:fresh`.

### Remover cliente (LGPD, art. 18)

Remover é soft delete. `Customer` está no `marcai:purgar`, e **antes** do `forceDelete` o comando
chama `CustomerService::anonymizeHistory()` — depois, o `nullOnDelete` apagaria o vínculo que diz
quais agendamentos anonimizar:

| Onde | Vira |
|---|---|
| `appointments` | `customer_name` = `Customer::REMOVED_NAME` ("Cliente removido"), `customer_phone` = `Customer::REMOVED_PHONE` ("Removido"), e-mail, `delivery_address` e `notes` nulos |
| `appointment_series` | o mesmo, sem endereço |
| `reviews` do cliente final | `author_name` nulo (nota e comentário ficam) |

Preço, status e datas ficam: o faturamento não muda. `customer_name`/`customer_phone` continuam
`NOT NULL` de propósito — anular exigiria revisar todo leitor dessas colunas. "Removido" passa pelo
mutator (`Phone::format()` devolve o próprio texto quando não há dígito) e o `wa.me` não monta link
para ele. **Não use string vazia**: o `format()` a transforma em `null` e o `NOT NULL` estoura.

## O de sempre (aparelho lembrado)

Quem volta para agendar ou pedir **no mesmo aparelho** vê, no primeiro passo do assistente, até dois
atalhos: **"Repetir o da última vez"** (o último não cancelado) e **"O de sempre"** (a combinação mais
frequente entre os últimos 10, só se aconteceu 2+ vezes e é diferente do último). Um toque preenche
serviço, profissional e unidade — ou o carrinho com as quantidades e a unidade — e pula para a data
(ou para "Como receber", quando o negócio entrega: o endereço nunca é lembrado). **A ordem dos passos
não muda**, e quem é novo não vê nada diferente.

| Peça | Papel |
|---|---|
| `customer_devices` | `customer_id`, `token_hash` (sha256, `unique`), `trusted`, `last_used_at`, `expires_at` |
| `appointments.customer_device_id` | de qual aparelho veio o agendamento (`nullOnDelete`) |
| `customers.shortcut_link_version` | torna o link pessoal de uso único |
| `CustomerDeviceService` | emitir, reconhecer, esquecer, montar os atalhos, link pessoal |
| `PublicSite\DeviceController` | "Não é você?" e as duas rotas do link pessoal |
| `ReturningShortcuts.vue` | os atalhos no primeiro passo de `Booking.vue` e `Order.vue` |
| `resources/js/remembered.js` | nome, telefone e e-mail no `localStorage` do próprio aparelho |

### A regra que não pode quebrar: o aparelho só vê o que foi feito nele

O cookie é emitido depois de `book()`/`place()` pelo site, para o cliente resolvido **pelo telefone
digitado**. Se o atalho mostrasse o histórico inteiro desse cliente, bastaria agendar com o telefone de
outra pessoa para ganhar um aparelho "reconhecido" como ela e ver o primeiro nome e o que ela contrata.
Por isso existem dois tipos de aparelho:

| Aparelho | Como nasce | Atalhos e nome vêm de |
|---|---|---|
| `trusted = false` | agendamento ou pedido pelo site | **só** os agendamentos com `customer_device_id` deste aparelho; nome = o digitado neles |
| `trusted = true` | link pessoal que o **dono** mandou pelo WhatsApp | o histórico do cliente naquele negócio; nome = o do cadastro |

`CustomerDeviceTest::test_typing_someone_elses_phone_never_reveals_their_history` trava isso. Não troque
o filtro por `customer_id` sozinho.

### Cookie e token

- `marcai_aparelho`: `httpOnly`, `secure`, `SameSite=Lax`, 180 dias, **por host** (domínio nulo; o
  `SESSION_DOMAIN` vazio garante que cada negócio tem o seu). O servidor guarda **só o hash**.
- `recognize()` confere validade **e** que o cliente do token é do tenant do `TenantContext`: cookie de
  outro negócio nunca vale, nem para ser esquecido.
- O token é emitido **no controller público** (`BookingController::confirmed()`), não dentro do
  `book()`: criação pelo painel (`RecurrenceService`) nunca emite. Caminho novo de criação pelo site
  precisa chamar `rememberBooking()`.
- Mesmo cliente de novo: renova o prazo do mesmo token. Telefone de outra pessoa no mesmo aparelho:
  o token anterior é apagado e nasce outro — aparelho compartilhado fica com quem agendou por último.
- Remover o cliente (`CustomerService::delete`) apaga os aparelhos na hora. O `marcai:purgar` apaga os
  vencidos e os de cliente removido.

### O que vai para o navegador

A prop `returning` leva **só** `first_name` e, em cada atalho, `service`/`professional`/`location`
(id e nome) ou `items` (id, nome, quantidade), com o **preço de hoje** e `warnings`. Nunca telefone,
e-mail, datas, observações nem histórico. Nome e telefone chegam preenchidos no passo de dados porque
o **próprio navegador** guardou o que a pessoa digitou (`remembered.js`, `localStorage`); o servidor não
devolve esses dados. Sem `returning`, o front apaga o que tiver guardado.

Item que não existe mais ou está inativo cai fora com um aviso curto; sem serviço (ou sem nenhum
produto) o atalho some. Profissional que não faz mais o serviço (catálogo, "lista vazia = tudo") ou não
atende mais na unidade também cai fora. O atalho **só preenche escolhas**: dia e horário continuam
vindo do `AvailabilityService` pelo fluxo de sempre, e o `book()` reconfere tudo dentro do lock.

### Recusa: esquecer depois, não desmarcar antes

Não há checkbox no formulário — a mesma razão de não haver checkbox de consentimento no agendamento
(*Paginas legais e LGPD*), e quem é novo não pode perceber diferença. A confirmação avisa
("Da próxima vez, este aparelho lembra de você") com **"Não lembrar"**, e o primeiro passo tem **"Não
é você?"**. Os dois apagam o token no servidor, o cookie e o `localStorage` na hora.

### Link pessoal: `{atalho}`, de uso único

Para quem foi agendado pelo painel e nunca usou o site. O placeholder monta
`/atalho/{customer}?v={versão}&expires=…&signature=…` (assinatura **relativa**, 30 dias), só quando o
modelo do negócio usa `{atalho}` — senão nem consulta o cliente. **Está no modelo padrão**, no fim, como
"Para marcar de novo com um toque: {atalho}" (ou "Para pedir de novo…" em pedidos,
`WhatsAppMessage::SHORTCUT_SENTENCES`). Sem cliente ligado ao agendamento não há link, e a frase inteira sai
da mensagem (`withoutEmptyShortcut()`), para não sobrar "com um toque:" vazio. Os padrões antigos, sem a
frase, continuam reconhecidos por `isDefault()`.

- **Uso único**: abrir incrementa `customers.shortcut_link_version`, e todos os links já enviados para
  aquele cliente morrem. Link encaminhado depois de usado não reconhece ninguém.
- **Dois passos por causa da prévia do WhatsApp.** O aplicativo do dono busca a URL para montar a
  prévia; se o GET gastasse o link, ele chegaria morto. O GET só guarda o pedido na **sessão** e
  redireciona para `/`; a página, **com JavaScript**, faz `POST /atalho/confirmar`, e só aí o aparelho
  é emitido (`trusted`). Robô de prévia não roda JavaScript nem compartilha a sessão.
- Link inválido, vencido, de outro negócio ou já usado: redireciona para `/` sem dizer nada.
