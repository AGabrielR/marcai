---
paths:
  - "resources/js/Pages/Central/**"
  - "**/HomeController.php"
  - "**/SeedSalesTenant.php"
  - "resources/images/**"
---

## Agendar uma apresentação pela própria landing

O interessado marca a demonstração **usando o sistema**, não um formulário: a landing aponta para
um cliente normal, cujo único serviço é "Apresentação do Marcaí". A prova e o argumento viram a
mesma coisa, e não existe caminho de código novo para dar defeito.

`php artisan marcai:comercial` cria ou atualiza essa agenda, idempotente. Três regras:

1. **Ela nasce com `is_demo = true`.** Sem isso entraria na contagem de clientes ativos e inflaria
   a faixa de comissão, além de aparecer em "quem já usa" na própria landing.
2. **A landing procura pelo slug de `config('app.sales_slug')`.** Sem cliente ativo com esse slug,
   a seção e o botão do herói somem sozinhos — nada de variável de ambiente apontando para o vazio.
3. **O serviço tem preço zero, que o `formatPrice` mostra como "Gratuito"** — não "R$ 0,00" nem
   "Sob consulta", que soariam como cobrança ou enrolação numa demonstração.

Os horários são os do painel desse cliente, como em qualquer outro: mudar a disponibilidade é
Configurações → Horários, sem deploy.

## SEO (busca no Google)

Até 19/10/2026 **toda página saía com `noindex, nofollow`** (fixo no `app.blade.php` desde o primeiro commit), e o Marcaí não
aparecia em busca nenhuma. Hoje o padrão continua `noindex` e **só libera quem passa `indexable`** pelo `withViewData()` do
`SeoService`: a landing (`landing()`, com título, descrição, canonical e JSON-LD `SoftwareApplication` + `Organization`, preço
vindo dos planos), `/termos`, `/privacidade`, `/pagina-gratis` e os guias (`/guia/{modo}`) no domínio central, e a página inicial de **negócio ativo que não
é demonstração** (`tenant()`, JSON-LD `LocalBusiness`). Painel, login, admin, links com token e página de demonstração ficam fora.

- `GET /robots.txt` é rota (`SeoController`), não arquivo: no central e em negócio real bloqueia `/painel` e `/admin` e aponta o
  `Sitemap:`; em demonstração responde `Disallow: /`. Não recrie `public/robots.txt`; o `prod.conf` manda `/robots.txt` direto para o `index.php`, porque o volume `public/` de produção guarda o arquivo antigo (o entrypoint copia, não apaga).
- `GET /sitemap.xml` só no central: as páginas centrais (landing, página grátis, termos, privacidade e os dois guias, `/guia/servicos` e `/guia/pedidos`) e a página de cada negócio real (cross-host vale porque o robots.txt de
  cada subdomínio aponta para ele).
- O `<title>` do servidor vem de `pageTitle` (sem SSR, é o que WhatsApp e robô sem JavaScript leem); o do navegador continua no
  `<Head>` de cada página, com " · Marcaí" no fim.
- Falta do lado de fora, com o dono do projeto: cadastrar o domínio no Google Search Console e enviar o sitemap.

## Landing page e modo do cliente

`/` no domínio central é a landing comercial, com o contato de `config('app.contact_name')` e
`config('app.contact_phone')`. **Os planos aparecem na landing** (`#planos`, desde 01/10/2026; antes a regra era
nunca mostrar preço), com "o primeiro mês é grátis" e o **Anual** já selecionado. Eles **vêm do Financeiro** (`HomeController` manda os `Plan::active()`), nunca de número digitado
no `Welcome.vue`: mudou o preço no Financeiro, a landing muda junto. O cartão mostra pessoas, unidades e a `description`
do plano, e o botão abre o WhatsApp com o plano e o ciclo escolhidos. "Em todos os planos" só lista o que o Essencial
já tem — Relatórios, acesso por pessoa e comunicados são argumento do Profissional na apresentação de planos.

**A ordem da landing é enxuta de propósito** (reorganizada em 05/10/2026, de 13 blocos e quase 11 telas para 8 blocos e 6):
herói → **Feito para** (botões de segmento que levam à vitrine no modo certo ou à aba certa de `#jeito`) → vitrine em vídeo →
**um painel só** (`#gestao`, abas com uma imagem por vez; abre na aba **Marcaí IA** desde 06/11/2026, print `90-painel-marcai-ia` do `prints-landing.mjs`) → **Feito para o seu jeito de trabalhar** (`#jeito`: Arena, que abre primeiro,
Tatuagem, A domicílio e O de sempre) → **E tem mais** (6 cartões, só o que não aparece em outro lugar) → quem já usa → planos → chamada final. Funcionalidade
nova entra como **aba** de `panels` ou de `ways` no `Welcome.vue`, ou troca um dos 6 cartões; não abra seção nova nem repita o mesmo
argumento em dois lugares. Os prints alternam tema claro e escuro (ver *Material comercial*).

`TenantMode` decide o vocabulário e o fluxo (ver *Modo do cliente*). Três armadilhas já encontradas:

1. **`TenantService::create()` tem lista explícita de campos.** Adicionar coluna no model e no seeder
   não basta — se não entrar nessa lista, o valor some na criação. Já aconteceu com
   `locations_enabled` e com `orders_per_window`.
2. **Janela de produto não é exclusiva.** Em modo produtos a disponibilidade vem de
   `windowsForOrders()`, que conta pedidos contra `orders_per_window`, e não de `slotsForService()`.
   Confundir os dois faz um pedido bloquear a janela inteira.
3. **Rótulo de tela vem de `tenant.labels`**, não de `if` espalhado. Se um texto novo precisa mudar
   entre os modos, adicione a chave no enum.
