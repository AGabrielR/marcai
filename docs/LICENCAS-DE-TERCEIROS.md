# Licenças de terceiros

Auditoria das dependências do Marcaí. Resumo: **nada obriga você a abrir o código.**

Data da auditoria: 22/09/2026.

---

## Dependências PHP (Composer, produção)

| Licença | Pacotes |
|---|---|
| MIT | 89 |
| BSD-3-Clause | 5 |
| Apache-2.0 | 1 |
| BSD-3 **ou** GPL-2.0 **ou** GPL-3.0 | 2 (`nette/schema`, `nette/utils`) |

Os dois pacotes da Nette são **licença tripla à sua escolha**. Você usa sob
BSD-3-Clause e nenhuma obrigação de GPL se aplica. Eles entram como dependência
indireta do Laravel, não por escolha sua.

## Dependências JavaScript (npm, produção)

| Licença | Pacotes |
|---|---|
| MIT | 61 |
| BSD-3-Clause | 2 |
| BSD-2-Clause | 1 |
| ISC | 1 |
| Unlicense | 1 |

Todas permissivas.

## O que MIT e BSD exigem de você

Uma coisa só: **preservar o aviso de copyright e o texto da licença** de cada
pacote. Isso já acontece sozinho — os arquivos de licença vivem dentro de
`vendor/` e `node_modules/`, e a imagem de produção copia `vendor/` inteiro.

Não exigem abrir seu código, não exigem citar os autores na interface, não
exigem pagar nada.

## Serviços de infraestrutura (containers)

Rodam como **processos separados**, conversando por rede. Não há vínculo de
código com a sua aplicação, então a licença deles não alcança o Marcaí.

| Imagem | Licença | Observação |
|---|---|---|
| `nginx:1.27-alpine` | BSD-2-Clause | Sem obrigação |
| `caddy:2-alpine` | Apache-2.0 | Sem obrigação |
| `node:20-alpine` | MIT e outras | Só no build |
| `mysql:8.0` | GPL-2.0 | Processo separado; o PHP fala por protocolo de rede, não por linking |
| `valkey/valkey:8-alpine` | BSD-3-Clause | Substituiu o Redis — ver abaixo |

### Por que Valkey no lugar do Redis

O Redis deixou de ser BSD na versão 7.4: passou a RSALv2 / SSPLv1. A SSPL só
cria obrigação para quem **oferece o Redis como serviço** a terceiros — não é o
seu caso, você usa como cache interno. Ou seja: continuar no Redis não seria
ilegal.

A troca foi feita mesmo assim, porque é barata agora e cara depois: se um dia
você vender o sistema, licenciar para um parceiro hospedar ou passar por uma
auditoria de terceiros, ninguém precisa entrar nessa discussão.

**Valkey** é o fork do Redis mantido pela Linux Foundation, sob BSD-3-Clause,
compatível no protocolo — o `phpredis` do Laravel fala com ele sem mudar
nenhuma linha de código.

> **Atenção ao migrar um Redis que já rodou.** O Valkey 8 não lê o arquivo RDB
> gravado pelo Redis 7.4 ("Can't handle RDB format version 12") e o container
> fica reiniciando em loop. Como aqui só há cache, sessão e fila, a saída é
> apagar o volume:
>
> ```bash
> docker compose stop redis && docker compose rm -f redis
> docker volume rm sistema-agendamentos_redis_data
> docker compose up -d redis
> ```
>
> Em produção isso derruba as sessões: todo mundo precisa entrar de novo. Faça
> fora do horário de pico, e **nunca** com a fila cheia de jobs pendentes.

## Fontes e imagens

- **Figtree** (Bunny Fonts): SIL Open Font License 1.1 — uso comercial liberado,
  inclusive embutida em PDF e apresentação.
- **Logotipo do Marcaí**: seu, sob o copyright do `LICENSE`.

---

## Como refazer esta auditoria

```bash
docker compose exec app composer licenses --no-dev
docker compose exec node npx license-checker-rseidelsohn --production --summary
```

Rode de novo sempre que adicionar uma dependência nova de peso.
