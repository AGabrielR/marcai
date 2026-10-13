---
paths:
  - "**/*Team*"
  - "**/*Owner*"
  - "**/*Account*"
  - "**/*ProfilePhoto*"
  - "**/LoginController.php"
  - "**/EnsureTenant*"
  - "**/User.php"
  - "**/TenantService.php"
  - "**/Admin/TenantController.php"
  - "**/PasswordForm.vue"
  - "**/Avatar.vue"
  - "**/*PlanLimit*"
---

## Acesso do dono do negócio

Quem cria o usuário do cliente é `TenantService::syncOwner()`, chamado por `store()` e `update()`
do `Admin\TenantController`. Os campos vivem no mesmo formulário do cliente, em
`/admin/clientes/{id}/editar`: **nome, e-mail e senha do acesso são editáveis depois**, o que
resolve o caso real de ter cadastrado um e-mail temporário para demonstrar e precisar trocar pelo
do cliente.

| Campo | No cadastro | Na edição |
|---|---|---|
| `owner_name` | obrigatório | opcional; em branco mantém o atual |
| `owner_email` | obrigatório e único | opcional; **único ignorando o próprio dono** |
| `owner_password` | obrigatória | opcional; em branco mantém a senha |

> **O `unique` do `owner_email` no `Update` precisa do `ignore($ownerId)`.** Sem ele, salvar a tela
> sem mexer no e-mail acusa conflito do usuário consigo mesmo. E sem `unique` nenhum — como estava —
> um e-mail repetido passa pela validação e estoura na constraint do banco: o dono do negócio vê um
> erro 500 em vez da mensagem no campo.

> **`unique` nunca ignora linha apagada.** `Rule::unique(...)->withoutTrashed()` (ou
> `whereNull('deleted_at')`) numa coluna com índice `unique` no banco é bug: a validação deixa
> passar o contato de um registro apagado, o índice recusa e a pessoa vê **500**. Já esteve assim em
> `owner_email`/`owner_phone`, `seller_email`/`seller_phone` e no `slug` do cliente —
> `DeletedRecordUniquenessTest` cobre esses casos. O `slug` de cliente removido fica reservado até o
> `marcai:purgar` apagar em definitivo (90 dias), e a mensagem diz isso. `withoutTrashed()` continua
> certo em `exists`: ali a pergunta é "existe e não foi apagado".

`syncOwner()` também cria o usuário quando o cliente ainda não tem nenhum, desde que o e-mail venha
preenchido. Cliente cadastrado sem acesso não é erro: é o caso de quem ainda está em negociação.

## Equipe (login de funcionário)

`/painel/equipe` é onde o **dono** cria, edita e desativa logins para quem trabalha com ele. É o
que tira a objeção "cinco barbeiros, uma senha só". Funcionário é `UserRole::Funcionario` (4) com
`tenant_id` do cliente e, opcionalmente, `users.professional_id`.

| Quem | Vê |
|---|---|
| Funcionário ligado a um profissional | Agenda do dia, Agendamentos e Minha conta — **só os atendimentos daquele profissional** |
| Funcionário sem profissional (recepção) | as mesmas três telas, com a **agenda inteira** |
| Dono | tudo, inclusive Equipe |

Todo o resto — Clientes, Comunicados, Serviços, Profissionais, Locais, A receber, Férias, Relatórios, Avaliações,
Configurações e a própria Equipe — está no grupo `tenant.owner` em `routes/web.php` e responde
**403, nunca redirect**. Rota nova de painel que não seja agenda entra nesse grupo.

### O escopo da agenda mora no usuário, não no request

`User::agendaProfessionalId()` devolve o `professional_id` do funcionário ligado (ou `null` para
dono e recepção). É ele que decide, e o valor que vem do front é **ignorado**:

- `Panel\DashboardController` trava `professionals` e `selectedProfessional` no do funcionário, e as
  `metrics` passam a contar só a agenda dele (`?professional=` de outro não muda nada)
- `Panel\AppointmentController` filtra a listagem, força `professional_id` em `store`, `preview`,
  `availability` e `reschedule` (`withinAgenda()`), e dá 403 em `update`, `destroy`, `reschedule` e
  `destroySeries` de atendimento de outro (`guardAgenda()`)
- `/agendamentos/{id}/pagamento` é "A receber" e está no grupo do dono

### Tempo real e push seguem a mesma regra

| Aviso | Quem recebe |
|---|---|
| WebSocket de agendamento | canal do tenant (dono, recepção) + canal do profissional (quem está ligado a ele) |
| Push de agendamento | `WebPushService::sendToAgenda()` — exclui funcionário ligado a **outro** profissional |
| Push de cobrança | `WebPushService::sendToOwners()` — funcionário nunca recebe |

O `NotificationCenter` escolhe o canal por `auth.user.professional_id` e não assina
`payment.pending` para funcionário. A recepção ainda **recebe** esse evento pelo canal do tenant,
só não mostra; se isso virar problema, o evento precisa de um canal próprio do dono.

### Quatro armadilhas

1. **`users.email` e `users.phone` são únicos na plataforma inteira.** Dois negócios não podem ter
   funcionário com o mesmo telefone. `StoreTeamMemberRequest` valida com `Rule::unique` **sem**
   `withoutTrashed()` (ver *`unique` nunca ignora linha apagada*). No update, `ignore($id)` do
   próprio.
2. **`User` não usa `BelongsToTenant`.** O administrador tem `tenant_id` nulo e o login consulta
   usuário sem contexto. Por isso `TeamService::query()` filtra `tenant_id` **e**
   `role = Funcionario` na mão, e as rotas recebem `int $member` em vez de binding: com binding,
   `/painel/equipe/{id do dono}` ou `{id de outro cliente}` abriria o registro.
3. **`users.professional_id` é `cascadeOnDelete`, não `nullOnDelete`.** O `marcai:purgar` apaga o
   profissional em definitivo depois de 90 dias; com `nullOnDelete`, o login dele viraria recepção
   e passaria a ver a agenda **inteira**. Profissional apagado (soft) deixa o login com a agenda
   vazia, e a lista da Equipe avisa "profissional removido".
4. **Não há exclusão, só desativação.** Com e-mail e telefone únicos, um login apagado continuaria
   ocupando o contato. Desativar tira o acesso na hora (`EnsureTenantUser` confere `active` a cada
   request); para reaproveitar o login com outra pessoa, o dono edita.

### Um login por pessoa

Cada profissional tem **no máximo um** login. `users.professional_id` é `unique` no banco e
`StoreTeamMemberRequest` valida com `Rule::unique('users', 'professional_id')->ignore($id)`; o
formulário marca "já tem acesso" no profissional ocupado (`login_id` em cada opção, vindo de
`TeamService::loginsByProfessional()`). Para trocar a senha ou a pessoa, o dono edita o login
existente.

### Limite do plano: pessoas, não logins

O `max_professionals` do plano é o total de **pessoas**:

| Quem | Ocupa vaga? |
|---|---|
| Profissional cadastrado (ativo ou inativo) | sim |
| Login ligado a um profissional | **não** — usa a vaga do profissional |
| Login sem profissional (recepção), ativo ou desativado | sim |

`PlanLimitService::peopleUsed()` soma profissionais e logins de recepção, e
`canAddProfessional()` usa essa soma — um login de recepção também trava o próximo profissional.
`canSaveStaff($tenant, $professionalId, $member)` libera de cara quem vem ligado a um profissional
ou quem já era recepção; só cobra vaga quando um login **passa a ser** de recepção (criado assim ou
desligado do profissional na edição). A checagem roda no `Store` e no `Update`. `quota()` devolve
`professionals.used` (pessoas), `.professionals` e `.reception`, que a tela da Equipe e o cadastro
do cliente no admin mostram.

### Senha

O dono **redefine**, não troca: no editar, "Nova senha" em branco mantém a atual e ele nunca vê a
senha em uso. O funcionário troca a própria em `/painel/minha-conta`, com a senha atual, pelo mesmo
`PasswordForm`.

`TenantService::syncOwner()` continua procurando o **primeiro `Cliente`** do tenant. Funcionário
tem outro papel e não interfere nesse caminho.

### Foto de perfil

Todo acesso tem foto: dono e funcionário (Configurações → Foto e senha, ou Minha conta), administrador e vendedor
(`/admin/minha-conta`). O bloco do usuário no menu lateral mostra a foto e leva para essa tela. A rota é a mesma nos dois
domínios (`POST`/`DELETE …/minha-conta/foto`, `ProfilePhotoController`) e quem decide onde gravar é o `ProfilePhotoService`:

| Quem | Onde a foto fica |
|---|---|
| Funcionário ligado a um profissional | `professionals.photo_path`: é a mesma pessoa, então trocar em Minha conta troca a foto que o cliente vê |
| Dono, recepção, administrador, vendedor | `users.photo_path` |

O dono também põe a foto do profissional no cadastro dele (`/painel/profissionais/{id}/foto`, grupo do dono; na criação ela vai
junto do formulário). A foto aparece na escolha do profissional da página pública, na confirmação, na Agenda do dia, em
Profissionais e na Equipe, pelo componente `Avatar.vue` (sem foto, a inicial colorida de sempre).

- **Quem escolhe o recorte é a pessoa** (`ImageCropper.vue`, ver *Recorte de imagem*), e o navegador manda um quadrado de até
  1024 px. O servidor ainda recorta pelo centro (sem efeito num quadrado) e grava de novo em 512 px com GD, girando pela
  orientação do EXIF. Regravar tira os metadados (inclusive a localização da foto).
  O GD da imagem **não lê WEBP**: se a conversão do navegador falhar e chegar um WEBP, a pessoa vê "Tente uma foto JPG ou PNG",
  nunca um 500.
- Arquivo no disco `public`, em `profiles/`, com nome aleatório. Trocar ou remover apaga o anterior. O `marcai:purgar` apaga
  arquivo de `profiles/` que nenhuma linha usa (`purgeOrphanFiles()`), o que cobre o profissional e o negócio apagados de vez.
- `photo_path` do usuário **não** está no `$fillable`: só o serviço grava, com `forceFill`.
- O envio pelo `ProfilePhotoPicker` usa `preserveState`, senão trocar a foto na edição do profissional apagaria o que o dono
  tinha digitado e não salvou.
