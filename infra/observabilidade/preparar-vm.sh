#!/usr/bin/env bash
# Preparação ÚNICA da observabilidade na VM (rode uma vez, como root, no "Executar comando" do Azure).
# Cria só o que é segredo e fica fora do Git:
#   - /srv/tpost/observabilidade/.env  (senha do admin do Grafana e dos usuários só-leitura)
#   - usuário grafana_leitura nos bancos de produção e homologação (SELECT só em audits e
#     em id/nome/identificador de users; não lê senha nem altera nada)
#   - GRAFANA_HOST no .env do Caddy
# Depois disso, o workflow "Infra" (main, com aprovação) publica e sobe a stack.
# Rodar de novo é seguro: não troca senhas já criadas.
set -euo pipefail

BASE="${BASE:-/srv/tpost}"
GRAFANA_HOST="${GRAFANA_HOST:-grafana.tpost.com.br}"
OBS="$BASE/observabilidade"
mkdir -p "$OBS"

# ---- .env da observabilidade --------------------------------------------------
if [ ! -f "$OBS/.env" ]; then
  umask 077
  cat > "$OBS/.env" <<EOF
GRAFANA_HOST=$GRAFANA_HOST
GRAFANA_ADMIN_PASSWORD=$(openssl rand -base64 18 | tr -d '/+=')
GRAFANA_DB_PROD_PASSWORD=$(openssl rand -hex 24)
GRAFANA_DB_HOMOLOG_PASSWORD=$(openssl rand -hex 24)
EOF
  echo "$OBS/.env criado."
else
  echo "$OBS/.env já existe, mantido."
fi
# shellcheck disable=SC1091
. "$OBS/.env"

# ---- usuário só-leitura em cada banco -----------------------------------------
criar_leitor() {
  local pasta="$1" senha="$2"
  ( cd "$BASE/$pasta" && docker compose exec -T db \
      psql -v ON_ERROR_STOP=1 -q -U tpost -d tpost -v senha="$senha" ) <<'SQL'
DO $$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'grafana_leitura') THEN
    CREATE ROLE grafana_leitura LOGIN;
  END IF;
END $$;
ALTER ROLE grafana_leitura WITH LOGIN PASSWORD :'senha' CONNECTION LIMIT 5;
GRANT CONNECT ON DATABASE tpost TO grafana_leitura;
GRANT USAGE ON SCHEMA public TO grafana_leitura;
GRANT SELECT ON audits TO grafana_leitura;
GRANT SELECT (id, name, identificador_publico) ON users TO grafana_leitura;
SQL
  echo "grafana_leitura pronto no banco de $pasta."
}
criar_leitor prod "$GRAFANA_DB_PROD_PASSWORD"
criar_leitor homolog "$GRAFANA_DB_HOMOLOG_PASSWORD"

# ---- endereço do Grafana no Caddy ---------------------------------------------
if ! grep -q '^GRAFANA_HOST=' "$BASE/caddy/.env"; then
  echo "GRAFANA_HOST=$GRAFANA_HOST" >> "$BASE/caddy/.env"
  echo "GRAFANA_HOST adicionado ao .env do Caddy."
fi

chown -R deploy:deploy "$OBS" "$BASE/caddy"
chmod 600 "$OBS/.env" "$BASE/caddy/.env"

echo
echo "Pronto. Agora rode o workflow \"Infra\" (merge na main ou Actions > Infra > Run workflow)."
echo "Login do Grafana: usuário admin. Para ver a senha (não cole em chat ou documento):"
echo "  grep GRAFANA_ADMIN_PASSWORD $OBS/.env"
