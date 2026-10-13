---
paths:
  - "**/*Legal*"
  - "**/*Privacy*"
  - "**/*Terms*"
  - "**/*Purge*"
  - "resources/js/Pages/Legal/**"
---

## Paginas legais e LGPD

`/termos` e `/privacidade` são **rotas compartilhadas**, como `GET /` — abrem tanto no domínio
central quanto no subdomínio de cada cliente. Isso não é detalhe: quem mais precisa da política é
o **cliente final**, que está no subdomínio ao digitar nome e telefone.

### A estrutura que define tudo

| Dado | Controlador | Operador |
|---|---|---|
| Do dono do negócio e da equipe | **Marcaí** | — |
| De quem agenda ou pede | **o negócio contratante** | **Marcaí** |

Por isso o pedido de exclusão de um cliente final vai **para o negócio**, não para nós. Mexeu em
algo que muda essa divisão? O texto das duas páginas precisa acompanhar.

### Três decisões que não são estéticas

1. **Não existe checkbox de consentimento no agendamento.** A base legal é execução de contrato
   (art. 7º, V) — os dados são indispensáveis para prestar o serviço que a pessoa está pedindo.
   Pedir consentimento aqui daria falsa impressão de escolha e enfraqueceria a base correta. O que
   existe é um **aviso** com link, abaixo do botão de confirmar.
2. **Nenhum campo de identidade legal tem valor padrão.** `APP_LEGAL_ENTITY`, `APP_LEGAL_DOCUMENT`
   e afins saem vazios e a linha some da página. Página pública vale como declaração: CNPJ de
   exemplo ali é pior que CNPJ nenhum.
3. **A política afirma que a exclusão vira definitiva em 90 dias, então isso precisa acontecer de
   verdade.** Soft delete sozinho não é eliminação (art. 18, VI). `marcai:purgar` roda todo dia às
   03:30 e apaga em definitivo o que passou da carência. **Se você mexer na carência do comando,
   mexa no texto da política junto** — os dois números são o mesmo compromisso, e dez testes
   cobrem o comando porque ele é destrutivo (cinco deles são da anonimização do cliente — ver
   *Clientes*).
