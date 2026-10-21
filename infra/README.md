# Infraestrutura do TPost (VM no Azure)

Uma VM Ubuntu 24.04 (Standard D2as v6, 2 vCPU / 8 GB, Brazil South, IP fixo `20.226.123.158`) roda tudo em Docker:

```
Internet ──► Caddy (80/443, HTTPS automático Let's Encrypt)
               ├─ tpost.com.br            ─► production-web   (+ /api e /docs ─► production-api)
               ├─ homolog.tpost.com.br    ─► homolog-web      (+ /api e /docs ─► homolog-api)
               ├─ m.tpost.com.br          ─► production-mobile
               ├─ m.homolog.tpost.com.br  ─► homolog-mobile
               └─ grafana.tpost.com.br    ─► grafana (login obrigatório)

/srv/tpost/prod             db (Postgres 17 + pgaudit) · api · web · mobile      .env próprio
/srv/tpost/homolog          db (Postgres 17 + pgaudit) · api · web · mobile      .env próprio
/srv/tpost/caddy            proxy reverso compartilhado
/srv/tpost/observabilidade  Prometheus · node-exporter · cAdvisor · blackbox · Loki · Alloy · Grafana
```

Só o Caddy publica portas (80/443). Bancos, APIs e observabilidade ficam em redes internas do Docker.

| Pasta / arquivo | O que é | Como chega na VM |
|---|---|---|
| `app/docker-compose.yml` | Um ambiente (prod ou homolog) | pipeline do Backend, a cada deploy |
| `caddy/` | Proxy reverso e HTTPS | workflow **Infra** (main, com aprovação) |
| `observabilidade/` | Métricas, logs, auditoria e alertas | workflow **Infra** (main, com aprovação) |
| `bootstrap-vm.sh` | Preparação única da VM (rede, `.env` dos ambientes, Caddy) | colar no *Executar comando* do Azure |
| `observabilidade/preparar-vm.sh` | Preparação única da observabilidade (senhas, usuário só-leitura nos bancos) | colar no *Executar comando* do Azure |

Os `.env` com senhas são gerados **na própria VM** e nunca passam pelo GitHub.

## Fluxo de deploy (governança)

1. PR para `develop` ou `main`: CI roda (qualidade, testes com cobertura mínima de 90%, segurança). Branch protegida exige CI verde e revisão.
2. Merge na `develop`: job `deploy` no environment **homolog** (automático).
3. Merge na `main`: job `deploy` no environment **production**, que **espera aprovação**.
4. O job faz build da imagem, publica no `ghcr.io` (tag do ambiente + SHA), entra na VM por SSH
   com o usuário `deploy` e roda `docker compose pull` + `up -d` só do serviço daquele repositório.
   O Backend também roda as migrations antes de trocar a versão.
5. Mudanças em `infra/caddy` ou `infra/observabilidade` disparam o workflow **Infra**: valida tudo
   (Compose, Caddyfile, promtool, Loki, Alloy, JSON do painel) e, na `main`, publica com aprovação.

## Observabilidade (requisito 4)

Painel **TPost — Visão geral** em `https://grafana.tpost.com.br`:

- **Disponibilidade:** sondas HTTPS a cada 15s em API, site e mobile dos dois ambientes (passando pelo Caddy, com o certificado real), tempo de resposta, histórico e dias até o certificado vencer.
- **VM:** CPU, memória, disco e rede (node-exporter).
- **Containers:** CPU e memória de cada container, com rótulos `ambiente` e `servico` (cAdvisor).
- **Logs:** todos os containers no Loki (coletados pelo Alloy), filtráveis por ambiente; requisições por status HTTP; erros e avisos.
- **Alertas:** API fora do ar (1 min), CPU acima de 80% (5 min), disco acima de 85% (5 min).

Para testar o alerta: `cd /srv/tpost/homolog && docker compose stop api`. Em ~1 minuto o alerta
"API fora do ar" vai para *Alerting*; `docker compose start api` e ele volta a *Normal*.

## Auditoria e logs (requisito 5)

- **Aplicação:** `owen-it/laravel-auditing` grava quem alterou o quê (valores antigos e novos, usuário, IP real, URL) na tabela `audits`. O Grafana mostra a tabela de cada ambiente com o usuário `grafana_leitura`, que só pode ler `audits` e `id/nome/identificador` de `users` (não lê senha, não altera nada).
- **Banco:** `pgaudit` registra no log do Postgres toda escrita, DDL e mudança de permissão, além das conexões. O log vai para o Loki (rótulo `tipo="auditoria_banco"`) e aparece no painel. Fica fora do banco de propósito: quem tem acesso SQL não consegue apagar o rastro.
- O ruído do healthcheck do banco (`pg_isready` a cada 15s) é descartado no Alloy; conexões reais continuam registradas.

## Acesso ao banco (só por túnel SSH)

Os bancos não têm porta aberta. Para inspecionar com um cliente (HeidiSQL, DBeaver):

```powershell
# IP interno do banco: docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}' tpost-prod-db-1
ssh -i "$env:USERPROFILE\.ssh\tpost-vm_key.pem" -o ServerAliveInterval=60 -N -L 5433:<ip-interno>:5432 azureuser@20.226.123.158
```

Depois conecte em `127.0.0.1:5433` (PostgreSQL, banco `tpost`). Toda escrita feita assim aparece no log do pgaudit.

## Rollback

Toda imagem também recebe a tag do SHA do commit. Para voltar uma versão na VM:

```bash
cd /srv/tpost/prod
docker pull ghcr.io/projeto-qualidade-software-2026/backend:<sha-anterior>
docker tag  ghcr.io/projeto-qualidade-software-2026/backend:<sha-anterior> ghcr.io/projeto-qualidade-software-2026/backend:production
docker compose up -d --no-deps api
```
