# Infraestrutura do TPost (VM no Azure)

Uma VM Ubuntu 24.04 (Standard D2as v6, 2 vCPU / 8 GB, Brazil South) roda tudo em Docker:

```
Internet ──► Caddy (80/443, HTTPS automático)
               ├─ <domínio>            ─► production-web  (+ /api e /docs ─► production-api)
               ├─ homolog.<domínio>    ─► homolog-web     (+ /api e /docs ─► homolog-api)
               ├─ m.<domínio>          ─► production-mobile
               └─ m.homolog.<domínio>  ─► homolog-mobile
/srv/tpost/prod     ─► db (Postgres 17 + pgaudit) · api · web · mobile   (.env próprio)
/srv/tpost/homolog  ─► db (Postgres 17 + pgaudit) · api · web · mobile   (.env próprio)
```

| Pasta | O que é |
|---|---|
| `app/docker-compose.yml` | Um ambiente (prod ou homolog). O pipeline do Backend copia para a VM a cada deploy. |
| `caddy/` | Proxy reverso compartilhado pelos dois ambientes. |
| `bootstrap-vm.sh` | Preparação única da VM (rede, `.env` com senhas geradas na própria VM, Caddy). |

## Fluxo de deploy

1. PR para `develop` ou `main`: CI roda (qualidade, testes, segurança). Branch protegida exige CI verde e revisão.
2. Merge na `develop`: job `deploy` no environment **homolog** (automático).
3. Merge na `main`: job `deploy` no environment **production**, que **espera aprovação**.
4. O job faz build da imagem, publica no `ghcr.io` (tag do ambiente + SHA), entra na VM por SSH
   com o usuário `deploy` e roda `docker compose pull` + `up -d` só do serviço daquele repositório.
   O Backend também roda as migrations antes de trocar a versão.

## Auditoria e logs

- Aplicação: `owen-it/laravel-auditing` grava quem alterou o quê (valores antigos e novos, IP, URL) na tabela `audits`.
- Banco: `pgaudit` registra no log do Postgres escritas, DDL e mudanças de permissão, além de conexões.
- Todos os containers logam no stdout (Laravel com `LOG_CHANNEL=stderr`, Caddy em JSON) com rotação no Docker.

## Rollback

Toda imagem também recebe a tag do SHA do commit. Para voltar uma versão na VM:

```bash
cd /srv/tpost/prod
docker pull ghcr.io/projeto-qualidade-software-2026/backend:<sha-anterior>
docker tag  ghcr.io/projeto-qualidade-software-2026/backend:<sha-anterior> ghcr.io/projeto-qualidade-software-2026/backend:production
docker compose up -d --no-deps api
```
