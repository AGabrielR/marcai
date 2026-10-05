# Deploy do Marcaí

Guia completo para colocar o sistema no ar em um servidor próprio, com HTTPS automático
para o domínio central **e para cada subdomínio de cliente**.

---

## 1. Onde hospedar

Sem o crédito do Google Cloud, a conta muda de figura. Comparativo do mesmo servidor
(2 vCPU, 2 GB, ~40 GB de disco):

| Opção | R$/mês | Latência do Brasil | Observação |
|---|---|---|---|
| **Hetzner CPX11 (Ashburn)** | **~28,64** | ~130 ms | Melhor custo/benefício. Recomendado. |
| Oracle Cloud Always Free (SP) | 0,00 | ~15 ms | Grátis de verdade, mas a capacidade em SP vive esgotada. |
| Hostinger VPS Brasil | 30 a 55 | ~15 ms | Datacenter e nota fiscal no Brasil. |
| AWS Lightsail (São Paulo) | 66 a 75 | ~15 ms | Previsível, com suporte contratável. |
| Google Cloud e2-small (SP) | 124,85 | ~15 ms | Sem o crédito, não compensa. |

**Recomendação:** tente o Oracle Always Free em São Paulo por uma semana. Se não conseguir
criar a instância (é comum), vá de Hetzner e não perca mais tempo com isso.

Custo fixo total com Hetzner, já incluindo backup e domínio: **~R$ 32/mês**, para qualquer
número de clientes até ~40.

### Oracle Cloud Always Free: o que descobrimos na prática

Tentamos e vale registrar, porque economiza tempo de quem repetir o caminho.

**A micro não serve.** A `VM.Standard.E2.1.Micro` do free tier tem **1 GB de RAM**. Só MySQL,
PHP-FPM, Reverb, fila, agendador, Valkey, Caddy e nginx já passam disso antes do primeiro cliente —
o kernel mata o MySQL. A máquina que serve é a **`VM.Standard.A1.Flex` (ARM Ampere)**, também
Always Free, com até 4 OCPU e 24 GB.

**A A1 vive esgotada.** Em São Paulo a resposta da API é:

```
"code": "InternalError"
"message": "Out of host capacity."
```

E não adianta trocar de região: **Always Free só vale na região de origem** da conta. São Paulo
também tem um único domínio de disponibilidade, então "tente outro AD" não se aplica.

**A saída é insistir por script.** `~/marcai-oracle/tentar-a1.sh` chama `compute instance launch`
em laço até a capacidade liberar, avisa no macOS e grava o IP em `ip-publico.txt`:

```bash
cd ~/marcai-oracle && nohup ./tentar-a1.sh 180 > saida.log 2>&1 &
tail -f ~/marcai-oracle/tentativas.log
```

Ele só para em dois casos: sucesso, ou cinco erros seguidos que **não** sejam de capacidade (para
não girar em falso com credencial vencida). Precisa de Docker rodando e do `~/.oci/config` com a
chave de API.

Duas armadilhas que custaram tempo:

1. **O contêiner da CLI usa `/oracle` como HOME.** Montar em `/root/.oci` não funciona. Monte o
   diretório no **mesmo caminho absoluto** do host e aponte `OCI_CLI_CONFIG_FILE`.
2. **O assistente novo do console não tem campo de chave SSH.** Sem chave, a instância sobe
   inacessível. A saída é injetar por cloud-init (`ssh_authorized_keys`), e ignorar o aviso
   "No SSH access" que aparece antes de criar — ele olha só o campo do formulário.

**Enquanto a A1 não libera, não fique parado.** Um servidor pago de R$ 28 no ar vale mais que uma
máquina grátis que talvez venha semana que vem.

---

## 2. Domínio e DNS

1. Registre **marcaionline.com.br** no [Registro.br](https://registro.br) — R$ 40,00/ano.
2. Aponte os servidores de nome para o **Cloudflare** (plano gratuito).
3. Crie dois registros, ambos para o IP do servidor:

```
A    marcaionline.com.br      <IP>    (proxy DESLIGADO)
A    *.marcaionline.com.br    <IP>    (proxy DESLIGADO)
```

> **O proxy da Cloudflare (nuvem laranja) precisa ficar desligado.** O Caddy emite o
> certificado de cada subdomínio por conta própria; com o proxy ligado, o desafio não fecha.

**Subdomínio novo não exige nada.** O registro curinga já cobre qualquer cliente que você
cadastrar depois — custo marginal de domínio por cliente: R$ 0,00.

> **O DNS do Registro.br não aceita curinga, então o passo 2 não é opcional.** Está escrito no
> próprio editor de zona: *"Não são aceitos os caracteres `@` e `*` e nem entrada SRV"*. Como o
> modelo depende de `*.marcaionline.com.br`, hospedar o DNS fora do Registro.br é **requisito**.
>
> E cuidado com a ordem: entrar no "modo avançado" do Registro.br para ver o editor de zona coloca
> o domínio em transição e **trava a delegação de servidores externos por cerca de 2 horas**. Se o
> destino é o Cloudflare, vá direto para lá — entrar no modo avançado antes só queima essa janela.

---

## Magalu Cloud: o que muda em relação ao guia genérico

Foi onde o Marcaí subiu. Três diferenças que custam tempo se você não souber:

1. **Existe um grupo de segurança na frente da máquina.** O padrão libera só 22, 3389 e ICMP —
   **não libera 80 nem 443**. O sintoma é cruel: a aplicação responde por dentro do servidor e não
   responde pela internet, o que parece bug do Caddy. As regras ficam em
   *Virtual Machine → a instância → Rede → Grupo de segurança*, e são quatro: 80 e 443, em IPv4 e
   IPv6.
2. **A imagem Ubuntu não tem firewall local.** Ao contrário da Oracle, o `iptables` vem com
   política ACCEPT e o `ufw` inativo. Não perca tempo procurando o segundo firewall: aqui ele não
   existe.
3. **O tipo da instância já inclui o disco.** `BV2-2-40` é 2 vCPU, 2 GB e 40 GB — não precisa
   anexar Block Storage à parte. As versões com 10 GB não servem: só o Ubuntu mais as imagens
   Docker já passam de 6 GB.

> **Ao colar a chave SSH pública no console, confira o que ficou no campo.** A digitação
> automatizada engoliu um caractere e o campo ficou com 93 em vez de 94 — a instância subiria
> inacessível, e o erro não aparece em lugar nenhum. Conte os caracteres antes de criar.

---

## 3. Preparar o servidor

```bash
ssh root@<IP>

adduser marcai && usermod -aG sudo marcai
rsync --archive --chown=marcai:marcai ~/.ssh /home/marcai

apt update && apt upgrade -y
curl -fsSL https://get.docker.com | sh
usermod -aG docker marcai

ufw allow OpenSSH && ufw allow 80 && ufw allow 443 && ufw --force enable
```

---

## 4. Subir a aplicação

```bash
su - marcai
git clone git@github.com:<sua-conta>/marcai.git app && cd app

cp .env.production.example .env
nano .env            # senhas, chaves do Reverb, e-mail do Let's Encrypt

docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml run --rm app php artisan key:generate --force
docker compose -f docker-compose.prod.yml up -d
```

O container `app` roda sozinho, na subida: `migrate --force`, `storage:link` e os caches de
config, rotas, views e eventos.

Crie o administrador:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan tinker --execute="
  \App\Models\User::create([
    'name' => 'Antonio Gabriel',
    'email' => 'voce@exemplo.com',
    'password' => bcrypt('uma-senha-forte'),
    'role' => \App\Enums\UserRole::Admin,
    'active' => true,
  ]);"
```

---

### Dois erros que só aparecem na primeira subida

Os dois foram corrigidos no repositório, mas ficam registrados porque o sintoma não aponta a causa.

1. **`on_demand_tls` não aceita mais `interval`/`burst`.** O Caddy atual recusa o arquivo inteiro e
   o container entra em laço de reinício, com `Error: adapting config using caddyfile`. O bloco hoje
   tem só o `ask`.
2. **Entrypoint multilinha em YAML quebra o shell.** Com `entrypoint: >`, a linha do `| gzip`, por
   estar mais indentada, preserva a quebra e vira um comando começando com `|` — o contêiner de
   backup morre com `syntax error near unexpected token '|'`. A forma segura é lista
   (`["sh","-c","<comando em uma linha>"]`).

---

## 5. Como o HTTPS funciona aqui

Certificado curinga exige acesso à API do DNS. Para evitar isso, o Caddy usa **on-demand TLS**:
quando alguém abre `barbearia.marcaionline.com.br` pela primeira vez, ele pergunta ao Laravel
se aquele cliente existe:

```
GET /tls-check?domain=barbearia.marcaionline.com.br
```

A rota responde 200 só para o domínio central e para clientes **cadastrados e ativos**;
qualquer outro host leva 404 e o Caddy recusa emitir o certificado. Sem isso, qualquer um
apontando um domínio para o seu IP faria você gastar cota do Let's Encrypt.

Consequência prática: **cliente inativado perde o HTTPS na renovação**. É o comportamento
desejado, mas lembre que reativar pode levar alguns minutos até o certificado voltar.

---

## 6. Atualizar (deploy de uma versão nova)

### Automático (é o que está no ar)

Um timer do systemd roda `scripts/deploy.sh` a cada 2 minutos. Commit novo no `origin/main` só
entra no ar **à noite, entre 23:00 e 23:59 do horário do Amazonas** (meia-noite em Brasília), para
a troca de containers não causar oscilação durante o dia. A janela muda com `DEPLOY_WINDOW_TZ` e
`DEPLOY_WINDOW_HOUR` no ambiente do serviço.

Para publicar antes da noite:

- **Painel:** Saúde do sistema → **Publicar agora** (só administrador). O site grava o pedido, o
  script publica no ciclo seguinte (até 2 minutos) e o Telegram avisa quem pediu. A mesma tela mostra
  o que está no ar e o que está esperando a janela.
- **Servidor:** `cd ~/app && ./scripts/deploy.sh --now`.

Um deploy que falhou continua tentando a cada ciclo (até 3 vezes), mesmo fora da janela.

Instalar (uma vez, com o repositório já clonado em `~/app`):

```bash
sudo cp ~/app/scripts/systemd/marcai-deploy.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now marcai-deploy.timer
```

Acompanhar:

```bash
systemctl list-timers marcai-deploy.timer     # quando roda de novo
journalctl -u marcai-deploy -n 50 --no-pager  # o que aconteceu no último deploy
journalctl -u marcai-deploy -f                # acompanhar ao vivo
```

Refazer mesmo sem commit novo (reconstrói e sobe de novo):

```bash
cd ~/app && ./scripts/deploy.sh --force
```

Pausar (antes de mexer na mão no servidor):

```bash
sudo systemctl stop marcai-deploy.timer       # volta com "start"
```

### Como o script se protege

| Situação | O que acontece |
|---|---|
| **Algum teste falha** | para antes de construir a imagem; a versão anterior continua servindo |
| Build quebra | `up -d` **não** roda; a versão anterior continua servindo |
| `/login` não responde 200 em 60 s | o deploy é marcado como falho e fica registrado no journal |
| Commit já falhou | não é tentado de novo até vir commit novo — senão o servidor rebuildaria a cada 2 min |
| Dois deploys ao mesmo tempo | `flock` deixa só um passar |
| Alguém editou arquivo no servidor | vai para o `git stash` e o deploy segue (veja abaixo) |

### A suíte roda antes de subir

O `Dockerfile.prod` tem um estágio `test` que instala as dependências de desenvolvimento e roda
`php artisan test`. O build normal **não** passa por ele; o deploy chama de propósito:

```bash
docker build --target test -f docker/php/Dockerfile.prod .
```

Se um teste falhar, o `docker build` devolve erro, o script para ali e **nada é publicado**. Como
o estágio deriva da imagem final, ele reaproveita as camadas já construídas — o custo é instalar o
`vendor` de desenvolvimento e rodar a suíte, alguns segundos.

> **Isso funciona porque `pdo_sqlite` está na imagem de produção**, e o `phpunit.xml` usa SQLite em
> memória. Se um dia a suíte passar a exigir MySQL, esse estágio precisa de um banco ao lado e
> deixa de ser barato.

> **`docker-compose.prod.yml` precisa de `target: app`.** Sem isso o compose constrói o **último**
> estágio do arquivo, que passou a ser o `test` — e a imagem de produção iria para o ar com as
> dependências de desenvolvimento, a pasta `tests` e rodando como `root`, porque o estágio de
> teste faz `USER root` e nunca volta. Estágio novo depois do `app` exige conferir essa linha.

### Falha passageira não pode travar o deploy para sempre

O `pecl install redis` quebrou uma vez com *"does not have REST dependency information available"* —
metadado do canal PECL, nada a ver com o código. Num container limpo, minutos depois, instalou
normalmente.

O problema não foi a falha em si: era o script marcar o commit como falho e **não tentar de novo até
chegar commit novo**. Uma instabilidade de trinta segundos num repositório externo bloquearia todos
os deploys seguintes, com uma mensagem que não aponta para nada que você fez.

Hoje o contador fica no `.git/marcai-failed` (`<sha> <tentativas>`) e o script tenta **3 vezes**
antes de desistir. Commit novo zera a contagem. Teste que falha de verdade continua barrando — só
gasta três ciclos de dois minutos antes de parar.

A versão da extensão também está fixada (`pecl install redis-6.3.0`): build que depende do que o
PECL resolve servir naquele dia não é reproduzível.

### O volume que congelou o frontend

`app_public` é um volume nomeado montado sobre `public/` — é como o nginx alcança os arquivos
estáticos da imagem do PHP. **O Docker preenche um volume nomeado a partir da imagem só na primeira
vez**, quando ele ainda está vazio. Depois disso o volume manda, e `public/build` novo na imagem
nunca mais entra.

O resultado é cruel: o backend sobe atualizado (PHP não passa pelo volume), as rotas novas
respondem, as migrations rodam — e o navegador continua recebendo o JS e o CSS do **primeiro
deploy**. Nenhum erro, em lugar nenhum. Aqui ficou assim por dez horas e só apareceu porque uma
correção visual não surtia efeito em produção.

A imagem guarda uma cópia intacta em `/var/www/html/public-dist`, e o entrypoint sincroniza a cada
subida, limpando `public/build` antes para não acumular arquivo de build antigo. Uploads não são
afetados: eles vivem em `storage_data`, e `public/storage` é o symlink que o `storage:link` recria.

O deploy ainda confere: `assets_match()` compara o `manifest.json` servido com o da imagem e
**falha o deploy** se divergirem. Era exatamente o sintoma que não dava sinal.

### Alteração feita na mão no servidor

`git merge --ff-only` recusa avançar com a árvore suja. Sem tratamento, o deploy falharia, o commit
entraria na lista de falhos e **todo deploy seguinte ficaria travado** até alguém perceber.

O script resolve antes de tentar o merge: se houver mudança local, ele guarda tudo no `git stash`
(incluindo arquivo novo), grava um aviso no journal e segue. Nada é perdido:

```bash
git -C ~/app stash list
git -C ~/app stash show -p 'stash@{0}'
git -C ~/app stash pop
```

O repositório é a fonte da verdade: correção feita direto no servidor **vai ser revertida** no
próximo deploy. Se o conserto importa, ele precisa virar commit.

O controle fica em `.git/marcai-deployed` e `.git/marcai-failed` — dentro do `.git`, então não
sujam o `git status`. O SHA implantado é gravado **depois** do sucesso, de propósito: se o build
falhar com o `git merge` já feito, a próxima rodada tenta de novo em vez de achar que já subiu.

> **O health check bate no nginx, não no Caddy.** `docker compose exec -T nginx curl ... http://localhost/login`.
> Pelo Caddy a requisição dispara o on-demand TLS e trava enquanto o Let's Encrypt não validar o
> domínio — vira timeout de 2 minutos que não diz nada sobre a aplicação.

### Na mão

```bash
cd ~/app
git pull
docker compose -f docker-compose.prod.yml build app
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml restart queue scheduler reverb
```

> **Reiniciar o `queue` não é opcional.** O worker guarda as classes em memória; sem o
> restart, código novo convive com objetos velhos e os jobs falham com erros que não fazem
> sentido nenhum.

> **O build roda na mesma máquina que serve o site**, que tem 2 GB. O Vite é a parte pesada.
> Se um dia o build começar a morrer sem explicação, é memória — a saída é buildar em outro
> lugar e publicar a imagem num registry, não aumentar o servidor.

### Aviso de deploy no Telegram

Sem isso, **deploy que falha é silencioso**: o script guarda a falha em `.git/marcai-failed`,
desiste depois de três tentativas e você só descobre entrando por SSH.

O aviso é deliberadamente **fora da aplicação**. Dava para reaproveitar o Web Push que já
existe, mas aí o aviso dependeria justamente do container que acabou de falhar ao subir. Um
`curl` para o Telegram funciona mesmo com a aplicação quebrada.

**Criar o bot** (uma vez, no seu celular ou no Telegram Web):

1. Procure por `@BotFather` e mande `/newbot`
2. Escolha um nome (livre) e um usuário terminando em `bot` — ex.: `marcai_deploy_bot`
3. O BotFather responde com o token, no formato `123456789:AAF...`
4. Abra a conversa com o **seu** bot e mande qualquer mensagem — sem isso ele não pode te
   escrever primeiro, e o `getUpdates` volta vazio

**Descobrir o `chat_id`**, com o token no lugar de `<TOKEN>`:

```bash
curl -s "https://api.telegram.org/bot<TOKEN>/getMe"
```

```bash
curl -s "https://api.telegram.org/bot<TOKEN>/getUpdates"
```

> **Leia a resposta crua, não filtre com `grep`.** Token errado responde
> `{"ok":false,"error_code":401}` e caixa vazia responde `{"ok":true,"result":[]}` — um `grep`
> atrás do `chat_id` não acha nada nos dois casos e você fica sem saber qual é.

O `getMe` valida o token **e** devolve o `username` do bot. Confira que foi para esse username
que você mandou a mensagem: o erro mais comum é responder na conversa do `@BotFather`, que já
está aberta, em vez de abrir a do bot novo em `t.me/<username>`.

No `getUpdates`, o `chat_id` é o número em `"chat":{"id":...}`. Se vier `"result":[]` com o
token válido, faltou a mensagem — ou ela passou de 24h, prazo em que o Telegram descarta
update não lido.

**Configurar no servidor:**

```bash
cd ~/app
cp .env.deploy.example .env.deploy
nano .env.deploy      # preencha as duas variáveis, entre aspas
chmod 600 .env.deploy
./scripts/notify.sh "teste do aviso de deploy"
```

Se a mensagem chegou, está pronto — o próximo deploy avisa sozinho.

> **Silêncio não quer dizer falha.** Sem `.env.deploy`, ou com as variáveis em branco, o script
> sai calado e com código 0 de propósito — é o mesmo caminho do deploy que não deve avisar
> ninguém. Por isso o envio bem-sucedido **também** imprime uma linha: sem ela, "deu certo" e
> "não fez nada" ficariam idênticos na tela. Para conferir sem depender da saída:
> `./scripts/notify.sh "teste"; echo "exit=$?"`.

**O que chega no Telegram:**

| Momento | Mensagem |
|---|---|
| Ao começar | 🚀 quantos commits e o título de cada um (até 10) |
| Deu certo | ✅ a mesma lista, confirmando o que entrou no ar |
| Falhou | ⚠️ **a etapa** que quebrou, a tentativa (1, 2 ou 3) e as últimas linhas do log |
| Desistiu | ⛔ o mesmo, mais o comando do `journalctl` |

As etapas têm nome: `suite de testes`, `build da imagem de producao`, `subir os containers`,
`sincronizar os assets (volume app_public)`, `health check do /login`, entre outras — assim a
mensagem já diz se foi teste quebrado ou infraestrutura, sem precisar de SSH para descobrir.

> **A etapa é gravada num arquivo, não numa variável.** A saída do `deploy()` passa por um
> `tee` para o log, e pipeline em bash roda cada lado numa **subshell** — variável marcada lá
> dentro se perde na volta. O `$STEP_FILE` sobrevive. O `set -o pipefail` (já ligado no topo do
> script) é o que faz a falha atravessar o `tee` em vez de o `tee` devolver sucesso.

Três garantias que o script dá:

1. **Sem `.env.deploy`, ou com as variáveis em branco, nada acontece** e o deploy roda igual.
   O aviso é melhoria, não dependência.
2. **Falha no Telegram nunca derruba o deploy.** O `notify()` termina em `|| true`; no máximo
   sai uma linha no `journalctl`.
3. **`.env.deploy` não é versionado** (está no `.gitignore`) e não entra em container nenhum —
   quem lê é o script no host, não o `env_file` do compose. Rebuild do servidor a partir do
   repositório **não** recria esse arquivo.

### Aviso de erro novo no Telegram (monitoramento interno)

A aplicação grava os próprios erros — do servidor e do navegador — na tabela `error_reports`, e o
administrador vê tudo em `/admin/saude`. O aviso no Telegram sai **do host**, pelo mesmo
`notify.sh` do deploy, porque o token mora só no `.env.deploy` e nenhum container pode vê-lo.

| Peça | Papel |
|---|---|
| `php artisan marcai:saude --novos` | imprime os grupos de erro novos ou reabertos desde a última checagem e marca como avisados; sem nada novo, não imprime nada |
| `scripts/health-alert.sh` | roda o comando via `docker compose exec` e, se veio texto, manda pelo `notify.sh` |
| `marcai-health.timer` | chama o script a cada 15 minutos |

**Pré-requisito:** o aviso de deploy no Telegram já configurado (seção acima). Sem `.env.deploy`,
o script roda e não avisa ninguém — igual ao deploy.

**Instalar no servidor** (uma vez, depois que o deploy com o monitoramento estiver no ar):

```bash
cd ~/app
./scripts/health-alert.sh            # tem que imprimir "nenhum erro novo" ou a lista
sudo cp ~/app/scripts/systemd/marcai-health.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now marcai-health.timer
systemctl list-timers marcai-health.timer     # quando roda de novo
journalctl -u marcai-health.service -n 30     # o que a última checagem fez
```

Para ver chegar uma mensagem de verdade, provoque um erro e rode o script na mão:

```bash
docker compose -f docker-compose.prod.yml exec -T app php artisan tinker --execute="report(new RuntimeException('teste do monitoramento'));"
./scripts/health-alert.sh
```

Depois marque o grupo como resolvido em `/admin/saude`.

**O que chega no Telegram:** a origem (Servidor ou Navegador), a classe do erro, quantas vezes
aconteceu, o subdomínio do cliente e o arquivo e a linha — **nunca a mensagem do erro**. Mesmo
limpa, uma mensagem pode carregar um nome digitado por quem agendou, e o Telegram é de fora. A
mensagem fica só no banco, na tela `/admin/saude`.

Três coisas para saber:

1. **Avisar e enviar são dois passos.** O comando marca o grupo como avisado ao imprimir; se o
   Telegram falhar naquele instante, aquele lote não é reenviado. O erro continua na tela.
2. **Grupo resolvido que volta a acontecer é avisado de novo**, com "(reaberto)". Grupo aberto
   que só repete **não** avisa de novo — é o que evita receber o mesmo erro a cada 15 minutos.
3. **Durante o deploy a checagem pode falhar** (o container está reiniciando). O script só
   registra no `journalctl` e tenta no ciclo seguinte.

A limpeza (grupos resolvidos ou parados há mais de 30 dias) roda no container `scheduler`, às
03:45, com `marcai:saude --limpar`. Não precisa de nada no host.

## Desligar o servidor fora do horário

Faz sentido enquanto o sistema ainda é demonstração, mas tem armadilha. O que **não** é problema:

| Peça | Ao ligar de novo |
|---|---|
| Containers | voltam sozinhos — todos têm `restart: unless-stopped` |
| Banco | os dados ficam no volume `mysql_data`, no disco |
| Certificados | ficam no volume `caddy_data`; não são reemitidos |
| Deploy automático | o timer tem `OnBootSec=3min` e busca o que perdeu |
| Fotos e logos | volume `storage_data` |

E o que **é** problema:

1. **Confira se o IP continua seu.** O `203.0.113.10` é um IP flutuante: a máquina enxerga só o
   endereço privado `10.0.0.5`. Em boa parte dos provedores o IP flutuante é um recurso à parte,
   que continua reservado com a máquina desligada — mas isso precisa ser **confirmado no painel da
   Magalu antes do primeiro desligamento**. Se o IP for devolvido, ele volta diferente, e aí o DNS
   aponta para o nada até você editar o registro no Cloudflare.
2. **Desligue pelo sistema, não pelo painel.** `sudo shutdown -h now` fecha o MySQL direito. Corte
   abrupto em banco com escrita aberta é a forma clássica de corromper tabela.
3. **O agendador não recupera o que perdeu.** `payments:alert` roda às 19h; com a máquina desligada
   naquele minuto, o alerta daquele dia simplesmente não sai — o Laravel não executa tarefa
   atrasada. O lembrete de atendimento tem o mesmo comportamento.
4. **Cliente que tentar agendar de madrugada vê o site fora do ar.** Enquanto é só demonstração,
   tudo bem. A partir do primeiro cliente de verdade, não: quem marca horário costuma fazer isso à
   noite, depois do expediente.

Sobre economia: **desligar não zera a conta.** O disco continua alocado e cobrado, e o IP
flutuante costuma ser cobrado à parte — em alguns provedores ele custa *mais* solto do que
anexado. Confirme as duas linhas no painel antes de contar com a economia.

```bash
sudo shutdown -h now
```

---

## 7. Backup

O backup roda **no host**, pelo `marcai-backup.timer` (todo dia às 03:10 de Brasília, antes da limpeza
das 03:30). O `scripts/backup.sh`:

1. gera o dump do banco em `backups/marcai-AAAAMMDD-HHMM.sql.gz` e confere que ele termina em
   `Dump completed` (um dump pela metade nunca vira arquivo final);
2. copia `storage/app` (logos, fotos de produto, anexos de comunicado) para `backups/marcai-arquivos-*.tar.gz`;
3. **restaura o dump num banco temporário** (`marcai_restore_check`), compara tabelas, negócios e
   agendamentos com o banco em uso e apaga o temporário;
4. apaga o que passou de 14 dias.

Falhou em qualquer etapa: aviso no Telegram dizendo qual. Deu certo: silêncio, e um resumo toda
segunda-feira. Para ver o resumo agora: `sudo BACKUP_NOTIFY=sempre bash scripts/backup.sh`.

Instalação (uma vez):

```bash
sudo cp scripts/systemd/marcai-backup.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now marcai-backup.timer
```

Isso protege contra erro de operação e dado corrompido, **não** contra perder o servidor: os
backups ficam no mesmo disco. Para isso é preciso uma cópia fora da máquina (snapshot do disco ou
armazenamento de objetos no provedor), que tem custo.

Restaurar:

```bash
gunzip -c backups/marcai-20260921-0610.sql.gz \
  | docker compose -f docker-compose.prod.yml exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root "$MYSQL_DATABASE"'
docker run --rm --volumes-from "$(docker compose -f docker-compose.prod.yml ps -q app | head -n 1)" -v "$PWD/backups:/in" alpine \
  tar xzf /in/marcai-arquivos-20260921-0610.tar.gz -C /var/www/html/storage
```

---

## 7.1 Resumo diário e alertas no Telegram

Os alertas de negócio (cliente novo, pedido de aprovação, negócio parado) saem pelo mesmo
`marcai-health.timer` dos erros novos: nada a instalar. O resumo da manhã tem timer próprio:

```bash
sudo cp scripts/systemd/marcai-daily.* /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now marcai-daily.timer
```

Para ver o resumo agora: `bash scripts/daily-summary.sh`.

## 7.2 Atualização do sistema e reinício

O `unattended-upgrades` aplica sozinho as correções de segurança, mas **kernel e `containerd` só
valem depois de reiniciar** (`/var/run/reboot-required` existe). Reinício é às **03:00 de
Brasília (06:00 UTC)**: antes do backup (03:10) e da limpeza (03:30), e com a agenda vazia.

Os containers sobem sozinhos (`restart: unless-stopped`), e o `marcai-boot.service` avisa no
Telegram quando o `/login` volta a responder 200 — ou avisa que **não** voltou em 5 minutos:

```bash
sudo cp scripts/systemd/marcai-boot.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable marcai-boot.service
```

Para agendar a atualização com reinício na próxima madrugada:

```bash
sudo systemd-run --unit=marcai-manutencao --on-calendar='AAAA-MM-DD 06:00:00 UTC' \
    /bin/sh -c 'apt-get update; DEBIAN_FRONTEND=noninteractive apt-get -y -o Dpkg::Options::=--force-confold upgrade; /sbin/shutdown -r now'
```

A atualização roda **junto** com o reinício de propósito: atualizar o `containerd` reinicia os
containers no meio do dia. `systemctl list-timers marcai-manutencao` confere o agendamento;
`sudo systemctl stop marcai-manutencao.timer` cancela.

---

## 7.3 Espaço em disco

Cada build deixa a imagem anterior órfã e acumula cache. Por isso o `deploy.sh`, depois de um deploy
que deu certo, roda `cleanup_docker()`: apaga as imagens sem nome e deixa o cache de build em até 4 GB
(`DEPLOY_BUILD_CACHE` no `.env.deploy` muda o limite). O resumo diário do Telegram traz o uso do disco
e avisa acima de 85%.

Para conferir na mão: `docker system df`. Limpeza única, se precisar:

```bash
docker image prune -f
docker builder prune -a -f --reserved-space 4GB
```

---

## 8. Checklist pós-deploy

- [ ] `https://marcaionline.com.br` abre a landing com cadeado
- [ ] `https://<cliente>.marcaionline.com.br` abre a página de agendamento com cadeado
- [ ] Login do admin funciona em `/login` no domínio central
- [ ] Um agendamento feito pelo celular aparece no painel **sem F5** (WebSocket vivo)
- [ ] O aviso sonoro toca depois de clicar no sino uma vez
- [ ] `docker compose -f docker-compose.prod.yml logs -f queue` sem erro
- [ ] `ls backups/` mostra o primeiro dump no dia seguinte
- [ ] Instalar o app pelo celular: menu do navegador → Instalar / Adicionar à Tela de Início

---

## 9. Quando o servidor apertar

Sinal de alerta: memória acima de 70% de forma constante.

| Base de clientes | Servidor | R$/mês |
|---|---|---|
| até 40 | CPX11 (2 GB) | ~32 |
| 40 a 120 | CPX21 (4 GB) | ~60 |
| acima de 120 | CPX31 + banco em máquina separada | ~150 |

O custo por cliente **cai** conforme a base cresce — é a vantagem do modelo multi-inquilino.
