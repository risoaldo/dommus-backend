#!/usr/bin/env bash
# Gera o pacote do backend para a hospedagem compartilhada da Hostinger: dommus-backend-deploy.zip
#
# - Copia o projeto para build/ sem arquivos de desenvolvimento, segredos e uploads locais.
# - Instala as dependências SEM as de desenvolvimento, dentro do container (mesmo PHP do projeto).
#   O vendor/ da sua máquina não é tocado.
# - Inclui um .htaccess na raiz que manda tudo para public/, para o caso de o subdomínio
#   não poder apontar direto para public/ (se apontar, esse arquivo é simplesmente ignorado).
#
# Uso: ./deploy/build-zip.sh          zip com a pasta dommus-backend/ (para extrair FORA do public_html)
#      ./deploy/build-zip.sh --flat   arquivos direto na raiz do zip (para extrair DENTRO do public_html,
#                                     quando o Gerenciador de Arquivos não deixa sair dele; o .htaccess
#                                     da raiz manda tudo para public/ e o código não fica acessível)
# Precisa do Docker ligado.
set -euo pipefail

FLAT=false
[[ "${1:-}" == "--flat" ]] && FLAT=true

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
BUILD="$ROOT/build/dommus-backend"
ZIP="$ROOT/dommus-backend-deploy.zip"

echo "→ Copiando o projeto para build/"
rm -rf "$ROOT/build" "$ZIP"
mkdir -p "$BUILD"
rsync -a \
  --exclude='/build/' \
  --exclude='/vendor/' \
  --exclude='/node_modules/' \
  --exclude='/.git/' \
  --include='/.env.example' \
  --exclude='/.env' \
  --exclude='/.env.*' \
  --exclude='/tests/' \
  --exclude='/docker/' \
  --exclude='/docker-compose.yml' \
  --exclude='/deploy/' \
  --exclude='/docs/' \
  --exclude='/.claude/' \
  --exclude='/.mcp.json' \
  --exclude='/boost.json' \
  --exclude='/AGENTS.md' \
  --exclude='/CLAUDE.md' \
  --exclude='/phpunit.xml' \
  --exclude='/.phpunit.cache/' \
  --exclude='/.phpunit.result.cache' \
  --exclude='/dommus-backend-deploy.zip' \
  --exclude='/public/storage' \
  --exclude='/public/hot' \
  --exclude='/storage/logs/*.log' \
  --exclude='/storage/app/public/*/' \
  --exclude='/storage/app/private/*' \
  --exclude='/storage/framework/cache/data/*' \
  --exclude='/storage/framework/sessions/*' \
  --exclude='/storage/framework/views/*' \
  --exclude='/storage/framework/testing/' \
  --exclude='/bootstrap/cache/*.php' \
  "$ROOT/" "$BUILD/"

# Pastas que o Laravel precisa encontrar vazias no servidor
mkdir -p "$BUILD/storage/logs" "$BUILD/storage/app/public" "$BUILD/storage/app/private" \
  "$BUILD/storage/framework/cache/data" "$BUILD/storage/framework/sessions" "$BUILD/storage/framework/views" \
  "$BUILD/bootstrap/cache"

echo "→ Instalando dependências de produção (composer install --no-dev) no container"
docker compose run --rm --no-deps -T \
  -v "$BUILD:/build" -w /build \
  app composer install --no-dev --optimize-autoloader --no-interaction --no-progress

# package:discover gera bootstrap/cache com caminhos de dentro do container: o servidor gera os dele
rm -f "$BUILD"/bootstrap/cache/*.php

echo "→ Criando o .htaccess da raiz (redireciona para public/)"
cat > "$BUILD/.htaccess" <<'HTACCESS'
# Só é usado se o subdomínio apontar para a raiz do projeto em vez de public/.
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>

# Nunca servir arquivos ocultos (.env, .git...)
<FilesMatch "^\.">
    Require all denied
</FilesMatch>
HTACCESS

echo "→ Compactando"
if $FLAT; then
  (cd "$BUILD" && zip -qr "$ZIP" .)
else
  (cd "$ROOT/build" && zip -qr "$ZIP" dommus-backend)
fi
rm -rf "$ROOT/build"

SIZE=$(du -h "$ZIP" | cut -f1)
echo "✓ Pacote pronto: $ZIP ($SIZE)"
if $FLAT; then
  echo "  Extraia DENTRO do public_html do subdomínio (apague o default.php)."
else
  echo "  Extraia na Hostinger FORA do public_html."
fi
echo "  Próximos passos: deploy/.env.production.example"
