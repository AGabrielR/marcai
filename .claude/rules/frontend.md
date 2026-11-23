---
paths:
  - "resources/js/**"
  - "resources/css/**"
  - "resources/views/**"
---

## Padrões de Frontend

### Regra absoluta: NUNCA usar `<table>`

Listagens são sempre cards, e o card é o utilitário `surface-row` — não uma pilha de classes:

```html
<div class="surface-row px-5 py-4">
```

### Superfícies: sombra no lugar de borda

A linguagem visual é **sem borda**. Profundidade vem de sombra suave e raio grande; borda cinza
(`border border-zinc-200`) em card é considerado regressão. Os utilitários estão em
`resources/css/app.css`:

| Utilitário | Onde usar |
|---|---|
| `surface` | bloco de conteúdo — card de formulário, painel, caixa de relatório |
| `surface-row` | item de listagem (o card que substitui a linha de tabela) |
| `surface-quiet` | bloco secundário dentro de um `surface`, com traço interno em vez de sombra |
| `surface-sunken` | fundo rebaixado, tingido com 5% da marca — área de destaque calma |
| `dock` | a barra lateral flutuante, escura e arredondada |
| `glass` | cabeçalho fixo translúcido com `backdrop-filter` |

A sidebar não encosta na borda da tela: é `fixed inset-y-3 left-3 w-[248px] ... dock`, e o conteúdo
compensa com `lg:pl-[272px]`. Ao criar tela nova, herde de `PanelLayout` ou `AdminLayout` — os dois
já trazem dock, `glass` no cabeçalho e o respiro do `main`.

### Tema claro e escuro

O tema **não** é uma varredura de `dark:` pelos componentes — é uma troca de variáveis.
O Tailwind 4 gera toda utilidade de cor como `var(--color-*)`, então redefinir a rampa dentro
de `.dark` vira a interface inteira de uma vez. Isso vive em `resources/css/app.css`:

| Camada | O que faz |
|---|---|
| `@custom-variant dark` | habilita `dark:` para os poucos casos que precisam de ajuste fino |
| `.dark { --color-zinc-* ... }` | inverte a rampa neutra e clareia teal/verde/azul/vermelho de texto |
| `.dark .bg-white` | único override de classe: `bg-white` vira `--surface-1` |
| `.dark .theme-static` | **escape hatch**: restaura a rampa clara |

Três regras:

1. **`--color-white` continua branco de verdade.** `text-white` está em botão teal, no dock e em
   avatar colorido — inverter quebraria os três. Quem muda é só `bg-white`, pela regra dedicada.
2. **Elemento escuro por desenho usa `theme-static`.** O dock, a landing e as páginas de erro são
   escuros nos dois temas; sem `theme-static` o `text-zinc-300` deles vira cinza-escuro sobre preto.
   É por isso que `bg-zinc-900/50` de backdrop virou `bg-black/50` — preto não está na rampa.
3. **Fundo translúcido não pode ser `bg-white/90`.** O modificador de opacidade lê `--color-white`,
   que não inverte, então o cabeçalho público ficava branco no escuro. Use `glass`, que lê
   `--glass-bg`.

O `.dark` só redefine algumas cores de teal (50 vira fundo escuro, 700 e 800 viram texto claro). **`text-teal-900` sobre
`bg-teal-50` some no escuro**: texto escuro sobre fundo que escureceu (já aconteceu nas "Frases" do guia do vendedor e no link do
Cobrar). Texto sobre `bg-teal-50` é `text-teal-700` ou `text-teal-800`.

O tema é aplicado por um script inline no `app.blade.php` **antes** do CSS, senão a tela pisca
branca a cada navegação. `resources/js/theme.js` guarda a escolha no `localStorage` (com
`try/catch`: aba anônima lança) e, sem escolha salva, segue o `prefers-color-scheme` do sistema.

### Cores do sistema — padrão obrigatório

Paleta **teal + zinc**. Teal é a cor do produto; zinc é a escala neutra (texto, bordas, fundos).

| Elemento | Área do administrador | Painel do cliente e página pública |
|---|---|---|
| Botão primário | `bg-teal-600 hover:bg-teal-700` | `brand-solid` |
| Botão primário desabilitado | `disabled:opacity-60` | `disabled:opacity-60` |
| Botão secundário | `bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50` | idem |
| Focus ring de inputs | `focus:ring-2 focus:ring-teal-500` | idem |
| Aba ativa (badge contador) | `bg-teal-100 text-teal-700` | `brand-soft` |
| Opção selecionada (intervalo, nº de blocos) | `bg-teal-600 text-white border-teal-600` | `brand-solid` |
| Hover em botão de ação (editar, ativar) | `hover:text-teal-600 hover:bg-teal-50` | `brand-hover` |
| Hover em botão destrutivo | `hover:text-red-500 hover:bg-red-50` | idem |
| Estado vazio (ícone) | `brand-soft` no fundo, `brand-text` no ícone | idem |
| Sidebar | `bg-zinc-900` | `secondary_color` do cliente |
| Texto / bordas / fundos | escala `zinc-*` | escala `zinc-*` |

> **NUNCA use `orange`, `indigo`, `violet`, `purple` ou `slate` como cor de sistema.**
> `blue` e `emerald`/`green` são permitidos apenas em badges de tipo e status.
> Vermelho (`red`) só para ação destrutiva.

Hex padrão: primária `#0D9488`, secundária `#18181B`, cinza de fallback `#a1a1aa`.

### Cor do cliente vem de CSS variable, não de classe

`--brand` e `--brand-dark` são definidas em `:root` (teal do sistema) e **sobrescritas** por
`PanelLayout` e `PublicLayout` com as cores do cliente:

```js
const brandStyle = computed(() => ({
    '--brand': tenant.value?.primary_color || '#0D9488',
    '--brand-dark': tenant.value?.secondary_color || '#18181B',
}))
```

Em cima disso, `resources/css/app.css` define utilitários que leem a variável:

| Utilitário | Efeito |
|---|---|
| `brand-solid` | fundo e borda na cor da marca, texto branco, clareia no hover |
| `brand-soft` | fundo com 14% da marca, texto escurecido — badges e fundos de ícone |
| `brand-text` | cor do texto |
| `brand-border` | cor da borda |
| `brand-hover` | aplica cor e fundo da marca só no `:hover` |
| `brand-ring` | anel de foco na cor da marca |

`brand-solid`, `brand-soft`, `brand-text` e `brand-border` são declarados com `@utility`,
então aceitam variantes (`hover:brand-text`, `hover:brand-border`). `brand-hover` e `brand-ring`
são classes CSS comuns e **não** aceitam prefixo de variante.

Regra prática:

- Telas em `Pages/Panel` e `Pages/PublicSite` → use os utilitários `brand-*`. Nunca `bg-teal-600`
  fixo em elemento de destaque, senão a marca do cliente é ignorada.
- Telas em `Pages/Admin` e `Pages/Central` → use as classes teal fixas.
- Componentes compartilhados (`EmptyState`, etc) → use `brand-*`. Como `--brand` cai no teal do
  `:root` quando ninguém sobrescreve, eles ficam teal no admin e na cor do cliente no painel,
  sem precisar de prop.

### Contraste: a cor é do cliente, a legibilidade é nossa

O cliente escolhe duas cores quaisquer. Um salão real escolheu `#f2d8b5` (creme) como principal, e
o item ativo do menu — `text-white` sobre a cor da marca — virou branco no branco. **Nunca fixe
`text-white` sobre fundo que vem do cliente.**

`resources/js/contrast.js` calcula a luminância relativa (fórmula WCAG) e devolve a cor do texto.
Os layouts publicam o resultado como variável CSS, ao lado de `--brand`:

| Variável | O que é | Onde usar |
|---|---|---|
| `--brand-contrast` | texto legível **sobre** `--brand` | botão sólido, item ativo, avatar |
| `--brand-dark-contrast` | texto legível sobre `--brand-dark` | barra lateral, rodapé do pedido |
| `--brand-dark-muted` | o mesmo, a 70% | texto secundário da barra lateral |
| `--brand-ink` | a marca **escurecida** até ler sobre fundo claro | `brand-text`, `brand-border` |
| `--brand-ink-dark` | a marca **clareada** até ler sobre fundo escuro | os mesmos, dentro de `.dark` |

Quatro regras:

1. **`brand-solid` já define a cor do texto.** Escrever `brand-solid text-white` **anula** o
   cálculo, porque a classe do Tailwind vence na cascata. Já estava assim em 32 lugares.
2. **O padrão é branco; escuro é a exceção.** `readableOn()` só troca quando o branco cai abaixo de
   3:1 (o mínimo do WCAG AA para texto grande). Sem esse piso, o teal do produto (3,74) passaria a
   ter texto escuro e a interface inteira mudaria de cara por causa de uma regra de acessibilidade.
3. **Cor livre de item** (serviço, profissional, cliente na lista do admin) não tem variável — use
   `readableOn(item.color)` direto no `:style`. Só aceita hexadecimal: passar `rgba(...)` cai no
   cinza de fallback e o resultado fica errado sem avisar.
4. **`--brand-ink` existe porque o problema tem dois lados.** Texto *sobre* a marca é um caso;
   a marca *como* texto sobre branco é outro. Creme sobre branco some — daí a tinta escurecida.
5. **Cor de contraste vai no elemento que está sobre a marca, nunca no contêiner que só a pinta de
   fundo.** Em `Login.vue` o `readableOn(brandDark)` ficou na raiz e **desceu por herança para
   dentro do card**: com secundária clara, o texto virava escuro e o card, no tema escuro, também —
   quem digitava não enxergava o que escrevia. O card tem fundo próprio (do tema), então tem que
   manter a cor própria. Hoje o contraste está só no cabeçalho e no rodapé, que ficam de fato sobre
   a cor do cliente.

`npm run test:contrast` roda dez asserções sobre isso e **está no build de produção**, no estágio de
assets. Cor nova no `ColorPicker` sem contraste suficiente quebra o deploy, de propósito.

### As telas do cliente final são um app, não um painel

`Pages/PublicSite/*` e `PublicLayout` seguem uma linguagem visual **própria e deliberadamente
diferente** do administrador e do painel. Não replique os padrões de painel aqui.

| Painel / admin | Telas públicas |
|---|---|
| Card branco com `border border-zinc-200 rounded-2xl` | Superfície `bg-zinc-50 rounded-3xl`, **sem borda** |
| Tudo visível na mesma página | Wizard de 4 passos, um por vez, com barra de progresso |
| Botão no meio do formulário | CTA fixo no rodapé (`sticky bottom-0`) |
| Seções numeradas com título | Título do passo no header + "2 de 4" |
| Largura total | Coluna `max-w-md`; no desktop vira um painel flutuante com cantos de 32px |

Outras regras das telas públicas:

- O shell (header compacto, progresso, rodapé fixo) mora em `PublicLayout`, via slots
  `progress` e `footer`. A página só preenche o conteúdo.
- Navegação para trás é a seta do header (`:show-back` + `@back`), não um botão no corpo.
- Alvos de toque grandes: linhas de 56px+, `rounded-2xl`/`rounded-3xl`, `active:scale` ou
  `active:opacity` no lugar de `hover:`
- Inputs sem borda: `rounded-2xl bg-zinc-50 px-4 py-3.5` + `brand-ring`
- A data é escolhida em grade de mês de verdade (7 colunas), não em lista horizontal
- Escolher o serviço já avança o passo; escolher a data e a unidade também. Horário e dados exigem o CTA.
- Quando o cliente usa unidades, **a unidade é o primeiro passo**, antes do serviço — é ela que
  define qual agenda será consultada.
- O header tem um acesso discreto ao login (`Entrar`, ou `Meu painel` se já estiver logado). É o
  único ponto de entrada do dono do negócio a partir do endereço público.

### Botão tem cara de botão

Toda ação clicável tem fundo ou borda: texto solto (só cor, sublinhado ou `hover:bg-*`) parece rótulo e ninguém clica.
O secundário é `bg-white border border-zinc-300 text-zinc-600 hover:bg-zinc-50`; o destrutivo secundário acrescenta
`hover:text-red-600 hover:border-red-200 hover:bg-red-50`. Nas telas públicas, sem borda: `bg-zinc-100` em pílula.
Link de navegação dentro de texto ("Saiba mais") continua link. Campo de arquivo nunca é o `<input type="file">` cru
(o "Escolher arquivo" do navegador): use `FilePicker.vue` (botão + nome do arquivo) ou um `<label>` com estilo de botão.

### Seletor de Cor

`ColorPicker.vue` — 10 presets + input color + label hex:

```js
const presetColors = [
    '#0D9488', '#0EA5E9', '#6366F1', '#8B5CF6', '#EC4899',
    '#F43F5E', '#EA580C', '#F59E0B', '#22C55E', '#52525B',
]
```

### Bloco de Pré-visualização

Todo formulário que define identidade visual (cliente, serviço, aparência) termina com:

```html
<div class="rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-4">
  <p class="text-xs font-semibold text-zinc-500 uppercase tracking-wider mb-2">Pré-visualização</p>
  <div class="flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-white font-bold shrink-0"
      :style="{ backgroundColor: form.color || '#a1a1aa' }">
      <span v-if="form.name">{{ form.name.charAt(0).toUpperCase() }}</span>
      <span v-else>?</span>
    </div>
    <div>
      <p class="font-semibold text-zinc-800 text-sm">{{ form.name || 'Nome' }}</p>
      <p class="text-xs text-zinc-500">{{ form.description || 'Sem descrição' }}</p>
    </div>
  </div>
</div>
```

### Toggle de Status

Componente `StatusToggle.vue` para qualquer campo booleano de ativação.

### Responsividade do painel

O painel é usado no celular, no balcão. Regras:

- O layout tem sidebar fixa em `lg:` e gaveta com backdrop abaixo disso. A gaveta fecha sozinha ao
  navegar (`watch(currentPath)`).
- **O menu lateral guarda a rolagem entre telas** (`resources/js/sidebarScroll.js`, `useSidebarScroll`): cada tela monta o layout
  de novo, então sem isso o menu voltava para o topo a cada clique. A posição é gravada ao sair da tela e na rolagem, e o item
  ativo (`data-active`) é trazido para a vista só se tiver ficado escondido.
- A gaveta fechada sai com `-translate-x-[calc(100%+1rem)]`, não `-translate-x-full`: ela fica em
  `left-3`, e recuar só a própria largura deixava 12px escuros na borda esquerda de toda tela.
  `expectDrawerHidden()` no teste de fumaça trava isso.
- Linha de card: `flex flex-col sm:flex-row` (ou `flex-wrap sm:flex-nowrap`) quando há ações.
  **Nunca** esconda ação em `hidden sm:flex` — no celular ela fica inalcançável. As ações descem
  para uma linha própria com `border-t` no mobile.
- Cartões de número: `grid-cols-2 lg:grid-cols-4`, nunca `sm:grid-cols-2` sozinho. Valor em dinheiro
  dentro deles usa `text-base min-[360px]:text-xl sm:text-2xl`: o `formatMoney` junta "R$" e o número
  com espaço inquebrável, e em 320px um `text-xl` transborda o cartão.
- Abas e seletores horizontais: **`HorizontalScroll.vue`**, não `overflow-x-auto` cru. Ele esmaece a
  borda do lado em que ainda há itens (é a única indicação de que existe mais para arrastar) e rola o
  item com `data-active="true"` para o meio ao abrir. Itens com `whitespace-nowrap shrink-0`; a largura
  (`w-fit`, `max-w-full`) vai no componente, nunca em `inner-class` — senão a parte que rola cresce
  com o conteúdo e a página estoura.
- Botão do header: texto curto no mobile (`<span class="sm:hidden">Novo</span>`).
- **Campo com letra menor que 16px faz o iPhone dar zoom ao focar**, e o zoom não volta sozinho depois. Em tela de toque
  (`@media (pointer: coarse)` no `app.css`) todo `input`, `select` e `textarea` fica com pelo menos 16px; no computador os `text-sm`
  continuam valendo. Não resolva com `maximum-scale=1` no viewport: isso tira o zoom de quem precisa dele para ler.
- Padding: `p-4 sm:p-5 lg:p-8` no main, `px-4 sm:px-5` nos cards.

#### Faixa de números, ação de lista e lista de produtos no celular

- **`KpiStrip.vue`** é a faixa de números do celular (`sm:hidden`, `data-kpi-strip`): os números que importam numa linha só, com o botão de
  atualizar (slot) ao lado, e os cartões grandes ficam `hidden sm:grid`. Está na Agenda do dia, em A receber e em Prospecção. Tela nova com
  quatro cartões de número usa a faixa, no lugar de empilhar 2×2 e empurrar a lista para baixo. O `RefreshButton` que vai na faixa sai do slot
  `actions` do cabeçalho no celular (`<div class="hidden sm:block">`; `hidden` direto no botão não vence o `inline-flex` dele).
- **`RowAction.vue`** é o botão de ícone das listas (ligar/desligar, editar, remover): `kind` (`power`, `edit`, `trash`), `label` (vira `title` e
  `aria-label`) e, no celular, a primeira palavra do rótulo aparece ao lado do ícone, com borda; abaixo de 340 px some o texto, e a partir de
  `sm` fica só o ícone. Ícone sem texto no celular não tem tooltip, então ninguém adivinha o que faz.
- **Linha de produto do novo pedido** cabe numa linha em 375 px (foto de 40 px, botões de 40 px); abaixo de ~360 px o seletor desce de linha, e isso é esperado.

#### Cabeçalho em duas faixas abaixo de `sm`

O `<header>` de `PanelLayout` e `AdminLayout` é `flex flex-wrap`. Na faixa 1 ficam o hambúrguer, o
título (quebra em até duas linhas, subtítulo inteiro embaixo) e só o `NotificationBell`. O slot
`actions` vem num contêiner `w-full sm:w-auto` (`data-header-actions`), então no celular ele desce
para a faixa 2, com alvo de toque de 40px, e a partir de `sm` volta para o fim da linha. Sem
`actions`, a faixa 2 não existe (`v-if="$slots.actions"`). `ThemeToggle` e `InstallAppButton`
(`variant="dock"`) ficam **dentro da gaveta** no mobile, perto do nome do usuário.

Página com muita ação no cabeçalho tira do slot o que tiver lugar melhor no corpo: na Agenda do dia,
←, Hoje e → são `hidden sm:flex` no cabeçalho e aparecem (`sm:hidden`) na mesma linha da fileira de
dias. Só o `RefreshButton` fica na faixa 2. Antes disso, em 390px, o título aparecia como "A…".

#### Dado principal nunca é cortado

Nome de pessoa, telefone, serviço/produto, título, horário, valor e status **quebram linha**
(`break-words`, e `min-w-0` no próprio item quando ele está numa linha `flex-wrap`), nunca `truncate`.
Card de listagem no celular empilha: linha 1 com o nome e o badge (`flex-wrap`, o badge desce se não
couber), depois **uma linha por informação** — serviço + horário; telefone; profissional/unidade — em
vez de "a · b · c" numa linha só.

`truncate` (ou `line-clamp-*`) só vale para texto **secundário que existe inteiro a um toque de
distância**, e sempre com `title` e o atributo `data-truncate-ok`:

| Onde | Por que pode |
|---|---|
| Trecho do comunicado na lista (`Panel/` e `Admin/Announcements/Index.vue`) | o texto inteiro abre no detalhe (e na modal de quem recebeu) |
| Mensagem do erro na lista de `/admin/saude` (`line-clamp-2`) | a mensagem inteira e o stack estão no detalhe do grupo |
| Nome do negócio no menu lateral e no `PublicLayout` (`line-clamp-2`) | duas linhas cabem "Barbearia Navalha de Ouro" com folga; o nome inteiro está no `title` e na página pública. Em menos de 360px o `PublicLayout` põe o nome numa linha própria, de largura inteira |

```html
<p class="text-sm text-zinc-500 truncate" :title="announcement.excerpt" data-truncate-ok>{{ announcement.excerpt }}</p>
```

`expectNothingTruncated()` do teste de fumaça falha em qualquer reticência sem `data-truncate-ok` e em
qualquer texto que **transborda** a própria caixa (o valor em dinheiro que saía do cartão, a data que
não cabia na coluna de 64px). Roda em 375px e 320px.

> **`--sunken` era calculado no `:root`**, com o `--brand` do `:root` (teal). Variável que depende de
> outra é resolvida onde é declarada e herdada já pronta: trocar `--brand` no layout não mudava nada, e
> o `surface-sunken` ficava cinza-azulado mesmo com a marca rosa. Hoje o utilitário faz o
> `color-mix(var(--brand) …)` no próprio elemento, com `--sunken-base` e `--sunken-mix` por tema.

> **Cuidado com busca e troca em massa de classe.** Um `sed` de `slate-` → `zinc-` já transformou
> `translate-x-full` em `tranzinc-x-full` e quebrou a gaveta no mobile sem erro nenhum no console.
> Depois de renomear cor, rode `grep -rnE "[a-z-]*zinc[a-z-]*" resources/ | sort -u` e confira se
> só sobraram utilitários legítimos.

### Itens de grid precisam de `min-width: 0`

`resources/css/app.css` tem uma regra curta e importante:

```css
.grid > * { min-width: 0; }
```

Item de grid nasce com `min-width: auto`, que significa *"não encolho abaixo do meu conteúdo"*. Uma
lista com hora, nome longo e badge numa linha só fazia a coluna calcular **461px dentro de um
contêiner de 343px** — a tela do administrador abria torta no celular, com rolagem lateral e sem
nenhum erro no console. O sintoma para quem usa é ter que afastar o zoom toda hora.

A regra é preventiva: vale para grid novo que ninguém testou no celular ainda. Depois de mexer em
listagem, meça em vez de olhar:

```js
document.documentElement.scrollWidth - document.documentElement.clientWidth
```

Tem que dar **0** em 375px de largura.

### Modais e sobreposições

| Componente | Papel |
|---|---|
| `AppointmentDetails.vue` | detalhe completo do agendamento ou pedido, aberto pela listagem |
| `ImageLightbox.vue` | amplia a foto do produto na tela pública de pedido |
| `RescheduleDialog.vue` | remarcação a partir da tela de conflitos |

Os três usam `<Teleport to="body">`, porque modal dentro de card com `overflow-hidden` fica cortado.

Duas regras:

1. **Linha de listagem com ação não vira clique inteiro.** Em `Appointments/Index.vue` quem abre o
   detalhe é um `<button>` em volta **só do conteúdo** — o `<select>` de status e os botões de
   remover ficam de fora. Clique na linha toda roubaria esses controles.
2. **Sobreposição que trava a rolagem precisa devolver.** O `ImageLightbox` põe
   `document.body.style.overflow = 'hidden'` ao abrir e limpa no fechar **e** no `onBeforeUnmount` —
   sem o segundo, sair da tela com ele aberto deixa a página inteira travada. Tudo em `try/catch`.

### Abas

```html
<div class="flex gap-1 mb-6 bg-zinc-100 p-1 rounded-xl w-fit">
  <button @click="activeTab = 'items'"
    class="flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-lg transition-all"
    :class="activeTab === 'items' ? 'bg-white text-zinc-800 shadow-sm' : 'text-zinc-500 hover:text-zinc-700'">
    Label
    <span class="px-1.5 py-0.5 rounded-md text-xs font-bold"
      :class="activeTab === 'items' ? 'bg-teal-100 text-teal-700' : 'bg-zinc-200 text-zinc-500'">
      {{ count }}
    </span>
  </button>
</div>
```

### Troca de senha

`PasswordForm.vue` é o mesmo componente nos dois lados: aba **Senha** em
`/painel/configuracoes` e página `/admin/minha-conta`. Só muda a rota passada em `action`.

**Todo campo de senha é o `PasswordInput.vue`**, que traz o olho de mostrar/ocultar. Nunca
`type="password"` cru — quem digita uma senha forte no celular precisa conferir o que escreveu.
O botão é `tabindex="-1"` de propósito: ele não pode entrar no caminho do Tab entre o campo e o
botão de enviar.

**Trocar senha não usa e-mail.** O usuário está logado e informa a senha atual (regra
`current_password` do Laravel). O que dependeria de SMTP é *recuperar* senha esquecida, que **não
existe** no sistema — sem SMTP configurado, quem esquecer a senha precisa de você no servidor.

> **Bloco novo no `Settings/Edit.vue` vai antes de `</PanelLayout>`, nunca depois.** Colocar depois
> cria um segundo nó raiz fora do layout: o Vue não reclama, a aba acende e a tela fica em branco.

### Formulários

- Sempre `useForm` do Inertia — nunca `axios`. A exceção é a busca de disponibilidade na página
  pública, que usa `fetch` contra `GET /disponibilidade`.
- Upload: `forceFormData: true`; para `PUT` com arquivo, use `_method: 'PUT'` + `form.post()`
  (é o que `Settings/Edit.vue` faz na aba Aparência, via `POST /painel/configuracoes/aparencia`)
- Inputs: `rounded-xl border border-zinc-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent transition`
- Erros: `form.errors.campo` com `text-sm text-red-600`
- **Rótulo ligado ao campo** (leitor de tela e toque no rótulo): o `InputLabel` liga-se sozinho ao único `input`/`select`/`textarea` do
  mesmo contêiner, só quando ele é o único rótulo ali; com dois rótulos ou dois campos no mesmo bloco não liga nada, para não rotular o
  campo errado. Nesses casos, e em `<label>` escrito à mão (telas públicas), use `for` + `id`.
- Formulários compartilhados entre criar e editar ficam em `Pages/<Módulo>/Partials/<X>Form.vue`
  recebendo o `form` como prop

### Nunca use `type="number"`

A setinha de subir e descer é feia, muda o valor com a roda do mouse sem querer, e o
comportamento varia entre navegadores. **Todo campo numérico é `type="text"` com máscara.**

| Componente | Para que serve |
|---|---|
| `MoneyInput.vue` | dinheiro — prefixo `R$`, agrupa milhar, duas casas, emite número |
| `NumberInput.vue` | inteiro — só dígitos, `suffix` opcional ("minutos", "dias"), `max-digits` |

Os dois montam o valor a partir dos **dígitos**: o `MoneyInput` trata os dois últimos como
centavos, então digitar `1250` mostra `12,50` e emite `12.5`. Como o que sai é número, as regras
`numeric`/`integer` do Form Request continuam valendo sem mudança.

**Todo campo tem `placeholder`.** Formulário com campo vazio e sem exemplo obriga a pessoa a
adivinhar a unidade — minutos ou horas? reais ou centavos?

### Recorte de imagem

Toda foto que a pessoa escolhe para aparecer recortada (foto de perfil, do profissional, de serviço ou produto, logo do negócio e
da página de demonstração) passa antes pelo `ImageCropper.vue`: um quadro quadrado em que ela arrasta a imagem e aproxima ou afasta
(controle, roda do mouse ou dois dedos), com "Mostrar inteira" e "Preencher". Afastar além do quadro deixa a imagem inteira com
o fundo na cor média da borda dela; borda transparente continua transparente e sai em PNG, o resto sai em JPEG. Se o navegador não
consegue abrir o arquivo, a modal oferece "Enviar sem cortar". Não entram no recorte: QR code do Pix, comprovante, referências do
orçamento e anexos de comunicado, que precisam chegar inteiros. Campo novo de foto exibida em quadrado usa o mesmo componente:
o `input` só guarda o arquivo pendente, e o `@done` grava o recortado no formulário.

**"Ordem de exibição"** (serviços, profissionais, locais e planos) sempre leva o texto dizendo que o menor número vem primeiro e
qual é o desempate; campo novo de ordem segue igual.

### Upload de Imagem

`Storage::disk('public')` em `storage/app/public/<modulo>/`, servido em `/storage/<caminho>`.
Ao trocar o arquivo, apague o anterior. O accessor `logo_url` no model já monta a URL.

### Estado Vazio

Componente `EmptyState.vue`, com slot `action` para o botão de criar o primeiro registro.
