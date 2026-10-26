#!/usr/bin/env bash
# Preparação ÚNICA da VM do TPost (rode uma vez, como root, no "Executar comando" do Azure).
# Cria a rede do proxy, os .env de produção e homologação (senhas e APP_KEY geradas aqui,
# nunca passam pelo GitHub) e sobe o Caddy. Rodar de novo não sobrescreve os .env existentes.
set -euo pipefail

# ---- Endereços --------------------------------------------------------------
# Os registros A do domínio (@, homolog, m, m.homolog, grafana) precisam apontar para a VM
# ANTES de rodar: o Caddy pede os certificados HTTPS logo que sobe.
# Sem domínio, dá para usar DOMINIO=<ip-com-traços>.sslip.io (ex.: 20-226-123-158.sslip.io).
DOMINIO="${DOMINIO:-tpost.com.br}"
PROD_HOST="$DOMINIO"
HOMOLOG_HOST="homolog.$DOMINIO"
PROD_MOBILE_HOST="m.$DOMINIO"
HOMOLOG_MOBILE_HOST="m.homolog.$DOMINIO"
GRAFANA_HOST="grafana.$DOMINIO"
REGISTRY="ghcr.io/projeto-qualidade-software-2026"
BASE=/srv/tpost

docker network inspect tpost-edge >/dev/null 2>&1 || docker network create tpost-edge
mkdir -p "$BASE/prod" "$BASE/homolog" "$BASE/caddy" "$BASE/observabilidade"

# ---- .env de cada ambiente (só cria se não existir) -------------------------
criar_env() {
  local pasta="$1" tag="$2" app_env="$3" host="$4"
  local arq="$BASE/$pasta/.env"
  if [ -f "$arq" ]; then echo "$arq já existe, mantido."; return; fi
  umask 077
  cat > "$arq" <<EOF
COMPOSE_PROJECT_NAME=tpost-$pasta
ENV_TAG=$tag
APP_ENV=$app_env
APP_URL=https://$host
REGISTRY=$REGISTRY
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(openssl rand -hex 24)
DETECT_API_KEY=$(openssl rand -hex 24)
EOF
  echo "$arq criado."
}
criar_env prod production production "$PROD_HOST"
criar_env homolog homolog homolog "$HOMOLOG_HOST"

# ---- docker-compose dos ambientes (o pipeline do Backend mantém atualizado) --
for pasta in prod homolog; do
  [ -f "$BASE/$pasta/docker-compose.yml" ] || cat > "$BASE/$pasta/docker-compose.yml" <<'COMPOSE_APP'
# Um ambiente do TPost (produção OU homologação) na VM.
# O mesmo arquivo serve para os dois: cada pasta (/srv/tpost/prod e /srv/tpost/homolog)
# tem o seu .env, com senhas, chave do Laravel e a tag das imagens (production | homolog).
#
# O pipeline do Backend copia este arquivo para a pasta do ambiente a cada deploy.
# Cada repositório atualiza só o seu serviço: Backend -> api, Frontend -> web, Mobile -> mobile.

services:
  # Postgres com pgaudit: registra no log escritas, DDL e mudanças de permissão.
  # Os logs vão para o stdout do container (docker logs) e daí para o Loki.
  db:
    image: tpost-postgres-pgaudit:17
    build:
      dockerfile_inline: |
        FROM postgres:17
        RUN apt-get update \
         && apt-get install -y --no-install-recommends postgresql-17-pgaudit \
         && rm -rf /var/lib/apt/lists/*
        RUN echo "CREATE EXTENSION IF NOT EXISTS pgaudit;" > /docker-entrypoint-initdb.d/10-pgaudit.sql
    command:
      - postgres
      - -c
      - shared_preload_libraries=pgaudit
      - -c
      - pgaudit.log=write,ddl,role
      - -c
      - pgaudit.log_relation=on
      - -c
      - pgaudit.log_parameter=off
      - -c
      - log_connections=on
      - -c
      - log_disconnections=on
      - -c
      - "log_line_prefix=%m [%p] user=%u db=%d client=%h "
    environment:
      POSTGRES_DB: tpost
      POSTGRES_USER: tpost
      POSTGRES_PASSWORD: ${DB_PASSWORD:?defina DB_PASSWORD no .env}
    volumes:
      - db_data:/var/lib/postgresql/data
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U tpost -d tpost"]
      interval: 15s
      timeout: 5s
      retries: 10
    restart: unless-stopped
    networks: [interna]

  # API Laravel (imagem do Dockerfile.fly: FrankenPHP na porta 8080).
  api:
    image: ${REGISTRY}/backend:${ENV_TAG}
    environment:
      APP_NAME: TPost
      APP_ENV: ${APP_ENV}
      APP_DEBUG: "false"
      APP_KEY: ${APP_KEY:?defina APP_KEY no .env}
      APP_URL: ${APP_URL}
      LOG_CHANNEL: stderr
      LOG_LEVEL: info
      DB_CONNECTION: pgsql
      DB_HOST: db
      DB_PORT: "5432"
      DB_DATABASE: tpost
      DB_USERNAME: tpost
      DB_PASSWORD: ${DB_PASSWORD}
      DB_SSLMODE: disable
      CACHE_STORE: database
      SESSION_DRIVER: database
      QUEUE_CONNECTION: sync
      # Moderação de texto pela IA própria (serviço "detect", só na rede interna).
      # Sem a chave a API ainda sobe; se a IA cair, os textos são liberados (ModeracaoService).
      DETECT_API_URL: http://detect:8000
      DETECT_API_KEY: ${DETECT_API_KEY:-}
    # A imagem base do FrankenPHP traz um healthcheck que consulta a porta de admin
    # do Caddy (2019), desligada no modo php-server: o container ficava "unhealthy"
    # mesmo funcionando. Aqui a saúde é a da própria API.
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://localhost:8080/api/health"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 20s
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped
    networks:
      interna: {}
      edge:
        aliases: ["${ENV_TAG}-api"]

  # IA de moderação (repositório Detect-Ofense-Model: FastAPI + PyTorch CPU, porta 8000).
  # Só a API Laravel fala com ela, pela rede interna; não passa pelo Caddy.
  detect:
    image: ${REGISTRY}/detect-ofense-model:${ENV_TAG}
    environment:
      DETECT_MODEL: ensemble
      DETECT_DEVICE: cpu
      DETECT_API_KEY: ${DETECT_API_KEY:-}
    healthcheck:
      test: ["CMD", "python", "-c", "import urllib.request; urllib.request.urlopen('http://localhost:8000/health', timeout=3)"]
      interval: 30s
      timeout: 5s
      retries: 3
      start_period: 60s
    restart: unless-stopped
    networks: [interna]

  # Front web (Vite + nginx na porta 8080).
  web:
    image: ${REGISTRY}/frontend:${ENV_TAG}
    restart: unless-stopped
    networks:
      edge:
        aliases: ["${ENV_TAG}-web"]

  # Versão web do app mobile (Expo export + nginx na porta 8080).
  mobile:
    image: ${REGISTRY}/mobile:${ENV_TAG}
    restart: unless-stopped
    networks:
      edge:
        aliases: ["${ENV_TAG}-mobile"]

networks:
  interna: {}
  # Rede compartilhada com o Caddy (criada uma vez: docker network create tpost-edge).
  edge:
    external: true
    name: tpost-edge

volumes:
  db_data: {}
COMPOSE_APP
done

# ---- Caddy ------------------------------------------------------------------
cat > "$BASE/caddy/Caddyfile" <<'CADDYFILE'
# Proxy reverso do TPost: um IP, vários endereços, HTTPS automático (Let's Encrypt).
# Os nomes vêm do .env ao lado (PROD_HOST, HOMOLOG_HOST, ...).
# Web e API ficam no mesmo endereço: /api e /docs vão para o Laravel, o resto para o front.

(comum) {
	encode zstd gzip
	header -Server
	# Log de acesso em JSON no stdout: o Loki coleta daqui.
	log {
		output stdout
		format json
	}
}

{$PROD_HOST} {
	import comum
	handle /api/* {
		reverse_proxy production-api:8080
	}
	handle /docs* {
		reverse_proxy production-api:8080
	}
	handle {
		reverse_proxy production-web:8080
	}
}

{$HOMOLOG_HOST} {
	import comum
	handle /api/* {
		reverse_proxy homolog-api:8080
	}
	handle /docs* {
		reverse_proxy homolog-api:8080
	}
	handle {
		reverse_proxy homolog-web:8080
	}
}

{$PROD_MOBILE_HOST} {
	import comum
	reverse_proxy production-mobile:8080
}

{$HOMOLOG_MOBILE_HOST} {
	import comum
	reverse_proxy homolog-mobile:8080
}

# Grafana (observabilidade): login obrigatório, sem cadastro aberto.
{$GRAFANA_HOST} {
	import comum
	reverse_proxy grafana:3000
}
CADDYFILE
cat > "$BASE/caddy/docker-compose.yml" <<'COMPOSE_CADDY'
# Caddy: único container com portas abertas na VM (80 e 443).
# Encaminha cada endereço para o container certo pela rede tpost-edge.

services:
  caddy:
    image: caddy:2
    ports:
      - "80:80"
      - "443:443"
      - "443:443/udp"
    env_file: .env
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - caddy_data:/data
      - caddy_config:/config
    restart: unless-stopped
    networks: [edge]

networks:
  edge:
    external: true
    name: tpost-edge

volumes:
  caddy_data: {}
  caddy_config: {}
COMPOSE_CADDY
umask 077
cat > "$BASE/caddy/.env" <<EOF
PROD_HOST=$PROD_HOST
HOMOLOG_HOST=$HOMOLOG_HOST
PROD_MOBILE_HOST=$PROD_MOBILE_HOST
HOMOLOG_MOBILE_HOST=$HOMOLOG_MOBILE_HOST
GRAFANA_HOST=$GRAFANA_HOST
EOF

chown -R deploy:deploy "$BASE"
chmod 600 "$BASE"/*/.env

cd "$BASE/caddy" && docker compose up -d
sleep 3
docker compose ps
echo
echo "Endereços configurados:"
echo "  produção:          https://$PROD_HOST"
echo "  homologação:       https://$HOMOLOG_HOST"
echo "  mobile (prod):     https://$PROD_MOBILE_HOST"
echo "  mobile (homolog):  https://$HOMOLOG_MOBILE_HOST"
echo "  grafana:           https://$GRAFANA_HOST (depois de preparar a observabilidade)"
echo "Bootstrap do TPost concluído. Próximo passo: infra/observabilidade/preparar-vm.sh"
