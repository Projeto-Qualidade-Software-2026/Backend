#!/bin/sh
# Inicialização do container de produção (Fly.io).
# As migrations rodam antes, no release_command do fly.toml.
set -e

# Cache de config/rotas com as variáveis de ambiente reais da máquina.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec frankenphp php-server --listen :8080 --root public/
