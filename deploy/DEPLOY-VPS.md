# Deploy do backend Dommus numa VPS da Hostinger

## Contexto (para quem for me ajudar)

- **Projeto:** backend da Dommus, um site de anúncios de imóveis. É uma API em Laravel 13 com PHP 8.5, MySQL 8.4 e autenticação JWT.
- **Repositório:** `git@github.com:risoaldo/dommus-backend.git`, branch `main`.
- **Como roda:** tudo em Docker, pelo arquivo `docker-compose.prod.yml` do repositório. Ele sobe 4 containers:
  - `app`: PHP-FPM com o Laravel;
  - `scheduler`: as tarefas agendadas do Laravel;
  - `mysql`: o banco, sem porta aberta para fora;
  - `caddy`: o servidor web, que tira o certificado HTTPS sozinho com Let's Encrypt.
- **Configuração:** fica no `.env` da pasta do projeto. O modelo é `deploy/.env.vps.example`.
- **O site (front):** fica em outra hospedagem e chama a API por `https://api.<domínio>/api`.
- **Servidor:** uma VPS da Hostinger com Ubuntu 24.04.

Nos comandos abaixo, troque:
- `IP_DA_VPS` pelo IP da VPS;
- `seudominio.com.br` pelo domínio do site;
- `api.seudominio.com.br` pelo domínio da API;
- `SEU_EMAIL` pelo e-mail que vai ser o login do admin.

---

## 1. Dados da VPS (hPanel)

1. Entre no hPanel → **VPS** → sua VPS.
2. Anote o **IP** da VPS.
3. Confira se o sistema é **Ubuntu 24.04**. Se for reinstalar, escolha o "Ubuntu 24.04" simples.

## 2. Chave SSH para entrar na VPS (no seu computador)

Use a sua chave `id_ed25519`. A `id_ed25519_github` fica só para o GitHub.

```bash
cat ~/.ssh/id_ed25519.pub
```

- Copie a linha inteira e cole no hPanel → VPS → **Chaves SSH**.
- Se a VPS já foi criada com senha, rode isto no seu computador. Ele pede a senha do root uma única vez:

```bash
ssh-copy-id -i ~/.ssh/id_ed25519.pub root@IP_DA_VPS
```

> Nunca copie a chave **privada** (o arquivo sem `.pub`) para a VPS nem para qualquer outro lugar.

## 3. Apontar o domínio da API para a VPS

No lugar onde o domínio é gerenciado (na Hostinger: **Domínios → DNS / Nameservers**), crie um registro:

| Tipo | Nome | Aponta para | TTL |
|---|---|---|---|
| A | `api` | `IP_DA_VPS` | padrão |

Para conferir se já propagou (pode levar de alguns minutos a algumas horas):

```bash
ping api.seudominio.com.br     # tem que responder com o IP da VPS
```

## 4. Entrar na VPS e preparar o servidor

```bash
ssh root@IP_DA_VPS
```

Já dentro da VPS:

```bash
# Atualiza o sistema
apt update && apt upgrade -y

# Instala o Docker (script oficial)
curl -fsSL https://get.docker.com | sh

# Cria o usuário que vai rodar o projeto e dá acesso ao Docker
adduser deploy
usermod -aG docker deploy
id -u deploy          # TEM que mostrar 1000

# Firewall: só SSH, HTTP e HTTPS
ufw allow OpenSSH
ufw allow 80
ufw allow 443
ufw enable
```

- Se o painel da VPS na Hostinger tiver um **firewall próprio**, libere as portas 22, 80 e 443 nele também.
- Se o `id -u deploy` não mostrar `1000`, pare aqui e peça ajuda: os containers esperam esse número de usuário.

## 5. Chave da VPS para o GitHub (Deploy key)

Ainda na VPS, troque para o usuário `deploy` e crie uma chave só para a VPS:

```bash
su - deploy
ssh-keygen -t ed25519 -C "vps-dommus"     # aperte Enter em todas as perguntas
cat ~/.ssh/id_ed25519.pub
```

Cadastre essa chave no GitHub:

1. Abra o repositório **dommus-backend** → **Settings** → **Deploy keys** → **Add deploy key**.
2. Em **Title**, coloque `VPS Hostinger`. Em **Key**, cole a linha que apareceu.
3. **Não** marque "Allow write access" e clique em **Add key**.

Teste:

```bash
ssh -T git@github.com     # na primeira vez, responda "yes"
```

Deve aparecer uma mensagem de "successfully authenticated".

## 6. Baixar o código

Como usuário `deploy`:

```bash
cd ~
git clone git@github.com:risoaldo/dommus-backend.git
cd dommus-backend
```

## 7. Criar o `.env` de produção

```bash
cp deploy/.env.vps.example .env
nano .env
```

Preencha estes campos e deixe o resto como está:

| Campo | O que colocar |
|---|---|
| `API_DOMAIN` | `api.seudominio.com.br` (sem `https://`) |
| `APP_URL` | `https://api.seudominio.com.br` |
| `DB_PASSWORD` | uma senha forte |
| `DB_ROOT_PASSWORD` | outra senha forte, diferente da de cima |
| `CORS_ALLOWED_ORIGINS` | o endereço do site, ex: `https://seudominio.com.br` (mais de um: separe por vírgula) |

Não preencha `APP_KEY` nem `JWT_SECRET`: eles são gerados no próximo passo. No `nano`, salve com `Ctrl+O`, `Enter` e saia com `Ctrl+X`.

## 8. Subir a API

```bash
# Atalho para não digitar o comando longo (fica salvo para os próximos acessos)
echo "alias dc='docker compose -f docker-compose.prod.yml'" >> ~/.bashrc
source ~/.bashrc

# Sobe os containers (a primeira vez demora alguns minutos)
dc up -d --build

# Instala as dependências do Laravel
dc exec app composer install --no-dev --optimize-autoloader

# Gera os segredos (só na primeira vez)
dc exec app php artisan key:generate --force
dc exec app php artisan jwt:secret --force

# Cria as tabelas do banco
dc exec app php artisan migrate --force

# Libera as fotos enviadas em /storage
dc exec app php artisan storage:link

# Cria o seu login de admin (vai pedir a senha)
dc exec app php artisan dommus:create-admin --email=SEU_EMAIL

# Otimiza para produção
dc exec app php artisan optimize
```

> **Nunca** rode `php artisan db:seed` nem `migrate:fresh` em produção. O seed cria usuários de teste com senha `123456`, e o `migrate:fresh` **apaga o banco inteiro**.

## 9. Conferir se está no ar

```bash
dc ps        # os 4 containers (app, scheduler, caddy, mysql) têm que estar "Up"
```

No navegador, abra `https://api.seudominio.com.br/api/health`. Tem que aparecer `{"ok":true}`.

O certificado HTTPS sai sozinho no primeiro acesso, depois que o DNS do passo 3 propagar. Se der erro de certificado, espere alguns minutos e veja o log do Caddy (passo 12).

## 10. Ligar o site (front) à API

No projeto do front (`dommus-frontend`), no arquivo `.env`:

```
VITE_API_URL=https://api.seudominio.com.br/api
VITE_USE_MOCK=false
```

Depois:

```bash
pnpm build:zip
```

Envie o `dommus-dist.zip` para a hospedagem do site, como já é feito hoje. Abra o site e entre com o admin criado no passo 8.

## 11. Atualizar o backend depois (quando houver código novo no GitHub)

```bash
ssh deploy@IP_DA_VPS     # ou: ssh root@IP_DA_VPS e depois su - deploy
cd ~/dommus-backend
git pull
dc up -d --build
dc exec app composer install --no-dev --optimize-autoloader
dc exec app php artisan migrate --force
dc exec app php artisan optimize
```

## 12. Comandos úteis e problemas comuns

```bash
dc ps                          # situação dos containers
dc logs -f caddy               # log do servidor web / certificado HTTPS (Ctrl+C para sair)
dc logs -f app                 # log do PHP
dc exec app tail -n 50 storage/logs/laravel-$(date +%F).log   # erros do Laravel de hoje
dc restart                     # reinicia tudo
```

| Sintoma | O que verificar |
|---|---|
| Erro de certificado / site não abre em HTTPS | O DNS do passo 3 já aponta para a VPS? As portas 80 e 443 estão liberadas no `ufw` **e** no firewall do painel da Hostinger? Veja `dc logs caddy`. |
| `dc up` diz "Defina API_DOMAIN no .env" (ou DB_...) | Faltou preencher esse campo no `.env` (passo 7). |
| `Permission denied` ao gravar em `storage/` | O `id -u deploy` não é 1000, ou a pasta foi clonada como root. Clone de novo como `deploy`. |
| O site mostra erro de CORS no console do navegador | O endereço do site em `CORS_ALLOWED_ORIGINS` tem que ser **exatamente** o que aparece na barra do navegador (com `https://`, sem `/` no final). Depois de mudar o `.env`, rode `dc exec app php artisan optimize`. |
| Erro 500 | Veja o log do Laravel (comando acima). |
| `ssh -T git@github.com` dá "Permission denied (publickey)" | A Deploy key do passo 5 não foi cadastrada, ou foi gerada com outro usuário (tem que ser como `deploy`). |
| Mudei o `.env` e nada mudou | Rode `dc exec app php artisan optimize`. Se mudou `API_DOMAIN` ou as senhas do banco, rode também `dc up -d`. |
