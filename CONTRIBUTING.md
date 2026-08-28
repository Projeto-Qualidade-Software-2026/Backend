# Guia de Contribuição

Este documento descreve o fluxo de trabalho, convenções e comandos Git 
utilizados neste projeto. Leia antes de abrir sua primeira contribuição.

## Git Flow adotado

O projeto segue o modelo **Git Flow**, com as seguintes branches principais:

- **`main`** — Branch de produção. Contém apenas código estável, já testado
  e implantado (ou pronto para implantação). Todo push aqui dispara o
  deploy de produção (workflow `cd.yml`).
- **`develop`** — Branch de integração. Reúne as features já finalizadas
  que serão incluídas na próxima release. Todo push aqui dispara o
  deploy de staging (workflow `cd-staging.yml`).
- **`feature/*`** — Branches de desenvolvimento de novas funcionalidades.
  Criadas a partir da `develop` e mergeadas de volta nela via Pull Request.
- **`release/*`** — Branches de preparação de uma nova versão (ajustes finais,
  correções de última hora, atualização de changelog). Criadas a partir da
  `develop` e, quando finalizadas, mergeadas tanto na `main` quanto na `develop`.
- **`hotfix/*`** — Branches para correções urgentes em produção. Criadas a
  partir da `main` e, quando finalizadas, mergeadas tanto na `main` quanto
  na `develop`.

```
main      ──●───────────────●─────────────●──►
             \               \             \
release/*     \               ●─────●───────●
                \             /
develop    ──●───●───●───●───●───●───●───────►
              \     /   \     /
feature/*      ●───●     ●───●
```

## Passo a passo: criando uma feature branch e abrindo um PR

1. Atualize sua `develop` local:
   ```bash
   git checkout develop
   git pull origin develop
   ```
2. Crie a sua feature branch a partir da `develop`:
   ```bash
   git checkout -b feature/nome-da-feature
   ```
3. Desenvolva a funcionalidade, commitando em pequenos incrementos
   seguindo a [convenção de commits](#convenção-de-commits).
4. Mantenha sua branch atualizada com a `develop` periodicamente:
   ```bash
   git fetch origin
   git rebase origin/develop
   ```
5. Rode os testes e o code style localmente antes de subir:
   ```bash
   vendor/bin/phpunit
   vendor/bin/phpcs --standard=PSR12 src tests
   ```
6. Envie sua branch para o repositório remoto:
   ```bash
   git push origin feature/nome-da-feature
   ```
7. Abra um Pull Request no GitHub com destino à branch `develop`,
   preenchendo o template de PR (descrição, tipo de mudança, checklist).
8. Aguarde a aprovação de pelo menos um revisor e a execução do CI
   (workflow `ci.yml`) com sucesso.
9. Após aprovado, faça o merge (preferencialmente *squash and merge*)
   e exclua a branch da feature.

## Convenção de nomes para branches

| Tipo       | Padrão                         | Exemplo                          |
|------------|---------------------------------|-----------------------------------|
| Feature    | `feature/nome-da-feature`       | `feature/autenticacao-jwt`        |
| Fix        | `fix/nome-do-bug`               | `fix/erro-validacao-cpf`          |
| Release    | `release/x.y.z`                 | `release/1.2.0`                   |
| Hotfix     | `hotfix/nome-do-problema`       | `hotfix/corrige-timeout-api`      |
| Chore      | `chore/descricao`               | `chore/atualiza-dependencias`     |

Use nomes curtos, em minúsculas e separados por hífen (`kebab-case`),
descrevendo o objetivo da mudança.

## Convenção de commits

O projeto segue o padrão **[Conventional Commits](https://www.conventionalcommits.org/)**:

```
<tipo>(<escopo opcional>): <descrição breve>

<corpo opcional>

<rodapé opcional>
```

Tipos mais usados:

- `feat`: nova funcionalidade
- `fix`: correção de bug
- `docs`: alterações apenas de documentação
- `style`: formatação, ponto e vírgula faltando, etc. (sem mudança de lógica)
- `refactor`: refatoração de código sem alterar comportamento
- `test`: adição ou correção de testes
- `chore`: tarefas de build, configuração, dependências, CI/CD
- `perf`: melhoria de performance

Exemplos:

```
feat(auth): adiciona autenticação via JWT
fix(api): corrige validação de CPF no endpoint de cadastro
docs: atualiza instruções de instalação no README
chore(ci): adiciona workflow de deploy para staging
```

## Principais comandos Git usados no projeto

| Comando | Explicação |
|---------|------------|
| `git clone <url>` | Clona o repositório remoto para a máquina local, criando uma cópia completa com todo o histórico. |
| `git checkout <branch>` | Troca para outra branch existente. Use `git checkout -b <branch>` para criar e já trocar para uma nova branch. |
| `git pull` | Atualiza a branch local com as mudanças do repositório remoto (equivale a `git fetch` + `git merge`). |
| `git push` | Envia os commits locais para o repositório remoto. Use `git push origin <branch>` para especificar a branch de destino. |
| `git merge <branch>` | Mescla o histórico de outra branch na branch atual, criando um commit de merge (quando necessário). |
| `git rebase <branch>` | Reaplica os commits da branch atual sobre a ponta de outra branch, mantendo um histórico linear (evite rebase em branches compartilhadas). |
| `git stash` | Guarda temporariamente alterações não commitadas, limpando a working tree, para poder trocar de branch sem perder o trabalho. Use `git stash pop` para recuperá-las. |
| `git tag <nome>` | Cria uma referência fixa (tag) apontando para um commit específico, geralmente usada para marcar releases (ex: `v1.0.0`). |
| `git fetch` | Busca as atualizações do repositório remoto (branches, tags, commits) sem aplicá-las na branch local. |
| `git log` | Exibe o histórico de commits da branch atual. Use `git log --oneline --graph` para uma visualização compacta. |
| `git diff` | Mostra as diferenças entre o estado atual dos arquivos e o último commit (ou entre commits/branches especificados). |
| `git reset` | Desfaz commits ou altera o estado da staging area. `--soft` mantém as mudanças no working directory, `--hard` descarta tudo (use com cautela). |

## Dúvidas

Em caso de dúvidas sobre o fluxo de trabalho, entre em contato com o time
responsável pelo backend antes de abrir seu Pull Request.
