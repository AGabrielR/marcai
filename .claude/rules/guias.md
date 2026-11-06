---
paths:
  - "resources/js/guides/**"
  - "resources/js/Components/Guide/**"
  - "resources/js/Pages/Central/Guide.vue"
  - "resources/js/Pages/Admin/SellerGuide.vue"
  - "resources/images/guia/**"
  - "**/GuideController.php"
  - "**/MaterialService.php"
  - "scripts/guia/**"
  - "scripts/test-guides.mjs"
---

## Guias na web (no lugar das cartilhas em PDF)

Desde 05/11/2026 os manuais são **páginas do sistema**, não PDF: atualizam no deploy, abrem no celular, cada parte tem link próprio
e a busca acha o assunto. Só as apresentações continuam para baixar (`.pptx`/`.pdf`, em Materiais). As cartilhas antigas
(`scripts/cartilha/*.html` e os PDFs "Conheça") não são mais o material oficial; o texto delas virou o conteúdo dos guias.

| Guia | Endereço | Quem vê | Conteúdo |
|---|---|---|---|
| Guia do Marcaí | `/guia/servicos` e `/guia/pedidos` (domínio central, `GuideController`) | qualquer pessoa; indexável e no `sitemap.xml` | `resources/js/guides/owner.js` |
| Guia do vendedor | `/admin/guia-do-vendedor` (grupo `sales`, `MaterialController::guide`) | vendedor e administrador; `noindex` | `resources/js/guides/seller.js` |

- `/guia` redireciona para `/guia/servicos`; modo desconhecido e endereço de negócio dão 404. Os links antigos
  `/materiais/conheca-agendamentos` e `conheca-pedidos` respondem **301** para o guia (`MaterialService::MOVED`): já foram mandados
  para clientes no WhatsApp.
- **Materiais** lista os três guias primeiro, com **Abrir** e, nos públicos, **Copiar link para o cliente** (entradas com `link` no
  `CATALOG`, sem arquivo). O guia do vendedor tem comissão e processo de venda: nunca público.
- **Ajuda dentro do painel** (desde 06/11/2026): o item "Ajuda" do menu (`data-help-link`, depois de "Página pública") **não abre outra
  aba**. Ele leva a `/painel/ajuda` (`Panel\HelpController`, grupo `tenant.user`: dono e funcionário), que mostra o mesmo Guia do Marcaí
  do modo do negócio dentro do `PanelLayout`, com o menu e a cor do negócio (`GuideArticle` com `embedded`: índice lateral só a partir de
  `xl`, porque o menu já ocupa a esquerda, e `top-24` no índice para não ficar sob o cabeçalho). Abre na parte da tela atual por
  `HELP_SECTIONS` em `resources/js/guides/render.js` (prefixo do endereço → id da seção, ou `{ s, p }` quando muda com o modo). Tela nova
  no painel ganha a entrada dela lá. O `GuideArticle` usa `brand-*` (no domínio central eles caem no teal). O guia público
  `/guia/{modo}` continua para quem ainda não é cliente e para o link mandado no WhatsApp.

### Como o conteúdo é escrito

Cada guia é um objeto com `groups` → `sections` → `blocks`, renderizado pelo `GuideArticle.vue` (índice lateral no computador,
"Neste guia" recolhível no celular, busca sem acento, "Copiar link" por parte, "Salvar em PDF" pela impressão do navegador).

| Bloco | Vira |
|---|---|
| `p`, `h`, `list`, `steps` | parágrafo, subtítulo, lista, passos numerados |
| `tip` / `quote` | quadro "Bom saber" / "Na conversa" |
| `image` (+ `phone: true` para print de celular), `gallery` | figura com legenda; print largo abre em tamanho real com um toque |
| `faq` | perguntas e respostas sempre abertas (para a busca e a impressão acharem) |
| `compare` | quadro comparativo em cartões, **nunca `<table>`** |

- **Texto que muda com o modo** é `{ s: '…', p: '…' }` (agendamentos / pedidos); seção ou grupo de um modo só leva `modes: ['s']`.
  Vocabulário da tela: "Assinaturas", nunca "clube". **Sem preço**: o guia aponta para `/#planos`, que lê o Financeiro.
- **Marcação permitida:** `**negrito**` e `[texto](#id-da-secao)` ou `[texto](/caminho)`. `rich()` escapa todo o resto antes do
  `v-html`; link externo e `javascript:` ficam como texto. Não amplie isso para aceitar HTML.
- Os ids de seção são o link público de cada parte (`/guia/servicos#assinaturas`), mandados por WhatsApp e usados pela Ajuda:
  **não renomeie id** sem manter o antigo apontando para algum lugar.

### Imagens

Os prints do guia são WEBP versionados em `resources/images/guia/` (os da landing, em `resources/images/vitrine/`, são reaproveitados
com o prefixo `vitrine/`). Saem de `python3 scripts/guia/imagens.py` a partir de `docs/screenshots/` (celular com 600 px, tela com
1400 px), e o mesmo script grava **`resources/js/guides/image-sizes.json`**: largura e altura de cada imagem. Sem elas, as imagens
acima de uma parte carregavam depois e empurravam a página uns 2.000 px, e o link direto (`#assinaturas`) parava no lugar errado.
Print novo: refaça o PNG (ver *Material comercial*), acrescente a linha em `JOBS` e rode o script.

### Testes

- `npm run test:guides` (`scripts/test-guides.mjs`, **no build de produção**, ao lado do contraste): ids únicos, toda imagem existe e
  tem medida, todo link `#` aponta para seção visível no modo, nenhum texto sem a versão do modo, `rich()` escapa HTML e o mapa da
  Ajuda só aponta para seções que existem. O `Dockerfile.prod` copia o script para o estágio de assets.
- `GuideTest` (rotas, SEO, sitemap, 301 dos links antigos, guia do vendedor só com login) e o teste de Materiais no `SellerAreaTest`.
- No navegador: os dois guias em 375 e 320 px sem rolar nem cortar, a busca, o link direto de uma parte, o "Ajuda" da Agenda do dia
  e o guia do vendedor na lista de telas do vendedor.

### Feature nova

Muda o que o dono, a equipe ou o cliente veem? **Atualize o guia no mesmo commit** (`owner.js`; e `seller.js` se muda a venda),
no lugar de regerar cartilha em PDF. Não há mais `publicar-materiais.sh` para os guias: eles vão ao ar no deploy.
