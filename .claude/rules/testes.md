---
paths:
  - "tests/**"
  - "phpunit.xml"
  - "playwright.config.js"
---

## Testes

Toda mudança em escopo de tenant, disponibilidade ou autenticação precisa de teste. A suíte usa
SQLite em memória e cache `array`.

```bash
docker compose exec app php artisan test
```

> **`phpunit.xml` fixa o `APP_KEY`.** Sem isso a suíte só passa em máquina que já tem `.env`
> com chave — e quebra inteira (`MissingAppKeyException` em 152 dos 202 testes) em clone novo ou
> dentro do build de produção, que ignora o `.env`. A chave ali é descartável e de teste, não tem
> nada a ver com a de produção.

> **No ambiente local a senha é sempre `password`** — é o que o `DatabaseSeeder` grava tanto para
> `admin@agenda.local` quanto para o dono de cada cliente (`barbearia@`, `manicure@`, `cookies@`,
> `personal@agenda.local`). Precisa entrar no painel para conferir alguma tela? Use essa senha.
> A barbearia tem ainda um funcionário, `rodrigo@agenda.local`, ligado ao profissional Rodrigo Lima,
> e a plataforma tem um vendedor, `vendedor@agenda.local`, ligado à parceira Camila Ferraz.
> **Não redefina senha para entrar**: além de ser desnecessário, deixa o ambiente diferente do que
> o seeder promete e o dono do projeto descobre o descompasso por acidente.

`tests/TenantTestCase.php` traz os helpers: `makeTenant()`, `makeService()`, `makeOwner()`,
`tenantUrl()` e `nextWeekday()`. Para simular subdomínio basta usar a URL absoluta:

```php
$this->get('http://barbearia.localhost/painel/servicos');
```

Asserções de página usam `assertInertia()` — `assertSee()` não funciona bem porque o Inertia
serializa o nome do componente dentro do atributo `data-page`.

### Teste de fumaça no navegador

A suíte PHP **não enxerga o navegador**. Três defeitos foram para produção passando por ela:
o menu do `PanelLayout` apagado (painel de todos os clientes sem navegação), a tela de Clientes
preta para o vendedor (`metrics: null` com `default: () => ({})`) e o 419 no login por cookie
duplicado. Nos três casos a rota respondia 200 e os 319 testes ficavam verdes.

```bash
npm run test:smoke
```

Roda com Playwright contra o **stack local já de pé** (`docker compose up`). O Vite de desenvolvimento
(container `node`) vigia arquivos por polling: `vite.config.js` ignora `vendor`, `storage`, `docs`, `public`,
`tests` e `test-results`. Sem isso ele chegou a 98% de CPU por dias e deixava a suíte inteira lenta, com
testes estourando o tempo sem defeito nenhum. Também nunca rode duas suítes de navegador ao mesmo tempo: elas
dividem o banco local.

A suíte dirige o Chrome
instalado na máquina — por isso o `channel` padrão é `'chrome'` no `playwright.config.js` e nada de
baixar Chromium. Onde não há Chrome (CI, container), `MARCAI_BROWSER_CHANNEL=` **vazio** tira o
`channel` e usa o Chromium empacotado do Playwright (`npx playwright install chromium` antes). Os
arquivos ficam em `tests/Browser/`, fora dos testsuites do `phpunit.xml`.

O `Dockerfile.prod` define `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` antes do `npm ci`. Hoje isso é
só precaução — o `@playwright/test` 1.63 não baixa navegador no postinstall, e o build de assets
passa sem a variável (conferido). Versões antigas baixavam, e os binários não rodam em Alpine.

O que ele cobre:

| Arquivo | Garante |
|---|---|
| `panel.spec.js` | o menu lateral do dono tem **20 links** (18 itens, mais Página pública e Ajuda), `--brand` chega na tela, as 18 telas do painel abrem sem erro de JavaScript, nenhuma rola para o lado, corta texto (`expectNothingTruncated`) nem deixa a gaveta fechada aparecer na borda — em **375px e 320px**, para o dono e para o funcionário —, o título "Agenda do dia" aparece inteiro em 390px, o modo produtos troca o vocabulário, o funcionário vê **4 links** e toma **403** (sem redirect) nas telas do dono, e abre um comunicado pelo sino — a modal trava a rolagem e destrava ao fechar; o dono anexa um PNG e um GIF e o funcionário vê as duas imagens carregadas na modal (o teste remove o comunicado no fim) |
| `admin.spec.js` | as 12 telas do administrador (Acessos com as abas Registro, Funil e Alterações) e as 4 do vendedor renderizam, a lista de online muda **sozinha** pelo Reverb quando chega um aviso de aba, sem rolar para o lado nem cortar texto em 375px e 320px, e o vendedor toma **403** no Financeiro (nunca redirect, nunca tela preta), e um erro provocado na página pública aparece em `/admin/saude` |
| `public.spec.js` | a landing abre, o assistente público percorre o funil até **oferecer horário**, quem agenda e volta no mesmo contexto vê "Repetir o da última vez" e chega à escolha de horário com tudo preenchido (outro contexto não vê; "Não é você?" esquece), a página pública de serviço e a de pedido não cortam nem rolam em 320px, e `/termos` e `/privacidade` abrem nos dois contextos. O teste do "de sempre" **cria um agendamento de verdade** na barbearia local a cada execução |

Quatro regras para não perder o valor dele:

1. **A contagem de links do menu é proposital.** Item novo no `navigation` do `PanelLayout`
   quebra o teste de propósito — atualize o número no `panel.spec.js` junto. É esse número que
   teria impedido o painel de subir sem menu.
2. **`expectRendered()` é o que pega tela preta.** Ele confere que o `#app` tem texto; uma quebra
   de render do Vue devolve 200 com a página vazia, e nenhuma asserção de status pega isso.
3. **Não alargue o filtro de erros de console.** `ignoredMessages` já foi amplo demais uma vez
   (ignorava todo 404 e toda falha de conexão) e teria escondido asset quebrado. Só entram ali
   ruídos conhecidos: WebSocket do Reverb, favicon, manifest e o cliente do Vite.
4. **`central()` e `tenant()` devolvem a origem sem barra final.** Com barra, `${origin}/login`
   vira `//login` e todo login do teste falha por um motivo que não tem nada a ver com o código.

O assistente público é percorrido **sem presumir a ordem dos passos**: ele clica na primeira
opção disponível até aparecer um horário. Cliente com unidades começa em Local, não em Serviço —
fixar a ordem quebraria o teste a cada cliente com configuração diferente.

**Falha em "quem volta no mesmo aparelho repete o da ultima vez" que fica na tela "Seus dados" e redireciona para `/`**: quase sempre é o
limite contra abuso (`public-booking`, 5 agendamentos por telefone na hora), porque o teste usa sempre o mesmo telefone e cada rodada agenda de
verdade. Várias rodadas seguidas na mesma hora estouram o limite. Apague os agendamentos "Fumaca …" do banco local e limpe o cache
(`php artisan cache:clear`), ou espere uma hora, antes de procurar defeito no código.

**Falha em "a confeitaria anota um pedido pelo painel, com carrinho" no passo da janela ("elemento desabilitado")**: também é acúmulo. O teste cria um
pedido de verdade ("Pedido do teste de fumaça") a cada rodada, e os dias e janelas da confeitaria local vão lotando. Apague esses pedidos do banco
local (`Appointment::withoutGlobalScope('tenant')->where('customer_name', 'like', 'Pedido do teste%')->forceDelete()`) e limpe o cache.
