#!/bin/sh
# Inicialização do container de produção (Fly.io).
# As migrations rodam antes, no release_command do fly.toml.
set -e

# Fotos e vídeos enviados ficam em storage/app/public (volume da VM, ver infra/app) e são
# servidos em /storage pelo link public/storage, que a imagem não traz pronto.
mkdir -p storage/app/public
php artisan storage:link --force

# Cache de config/rotas com as variáveis de ambiente reais da máquina.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec frankenphp php-server --listen :8080 --root public/
