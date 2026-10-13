---
paths:
  - "**/Phone*"
  - "**/*Phone*"
  - "**/BrazilianPhone*"
  - "**/*Customer*"
  - "**/LoginController.php"
  - "**/*Request.php"
---

## Telefone

### Telefone é sempre o `PhoneInput`

Todo campo de telefone de cliente usa `Components/PhoneInput.vue` (`variant="public"` nas telas
públicas, padrão no painel). Ele mascara enquanto digita, corta em 11 dígitos e emite o valor já
formatado — `(67) 99999-0001`.

No back, a regra é `App\Rules\BrazilianPhone`: 10 ou 11 dígitos, DDD a partir de 11, e o nono
dígito precisa ser 9. Isso não é frescura de formato — `WhatsAppMessage::normalizePhone()` monta o
link do `wa.me` a partir desses dígitos, então telefone torto vira link quebrado, e o dono do
negócio só descobre na hora de avisar o cliente.

### Telefone de 10 dígitos de celular = faltou o nono dígito

`App\Support\Phone::normalize()` é a **única** forma de transformar um telefone em chave. Ela
devolve só dígitos, DDD + número, e faz duas correções:

| Entrada | Saída | Por quê |
|---|---|---|
| `(67) 9999-0002` | `67999990002` | 10 dígitos começando com **6 a 9** é celular antigo sem o nono dígito |
| `(11) 3333-1010` | `1133331010` | começando com **2 a 5** é fixo, e fixo não tem nono dígito |
| `+55 67 99999-0001` | `67999990001` | o 55 do país sai; quem põe de volta é o `wa.me` |
| `067999990003`, `0 15 67 99999-0003` | `67999990003` | o zero do DDD e o código de operadora (dois dígitos depois do zero) saem |

A faixa 6–9 é o que separa uma coisa da outra: celular de 8 dígitos sempre começou com 6, 7, 8 ou 9, e
fixo com 2, 3, 4 ou 5. Pôr o 9 num fixo cria um número que não existe — por isso a regra não é
"todo telefone de 10 dígitos".

Onde ela age:

- **Login e `unique`** (`users.phone`, só dígitos): o mutator do `User`, o `LoginController` e o
  `prepareForValidation()` dos Form Requests usam `normalize()`. Sem isso, quem digita o número
  antigo não entra, e o mesmo telefone passa duas vezes pela validação de `unique`.
- **Telefone exibido** (`tenants`, `professionals`, `partners`, `appointments`,
  `appointment_series`): mutator com `Phone::format()`, que normaliza antes de mascarar.
- **`BrazilianPhone`** valida o número já normalizado, e o `wa.me` sai do número normalizado —
  inclusive para o que foi gravado antes da regra existir.

**Nunca use `Phone::digits()` para chave nem para comparação.** Ele só tira a máscara. Ficou em
`Phone` porque `normalize()` parte dele.
