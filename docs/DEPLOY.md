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

---

## 7. Backup

O serviço `backup` do compose faz um dump comprimido por dia em `./backups` e apaga o que
passa de 14 dias. Isso protege contra erro de operação, **não** contra perder o servidor.

Leve os dumps para fora da máquina:

```bash
# no seu computador, via cron ou manualmente
rsync -avz marcai@<IP>:~/app/backups/ ~/backups-marcai/
```

Restaurar:

```bash
gunzip -c backups/marcai-20260921-0300.sql.gz \
  | docker compose -f docker-compose.prod.yml exec -T mysql mysql -u root -p"$DB_ROOT_PASSWORD" marcai
```

E ative o **backup automático da Hetzner** (20% do valor do servidor, ~R$ 5/mês). É o único
que salva quando o disco morre.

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
