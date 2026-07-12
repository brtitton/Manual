# Fluxo de Trabalho com Git

Guia prático de uso do Git para o projeto de helpdesk/chamados.

---

## 1. Configuração inicial (já realizada)

O repositório remoto já está configurado:

```bash
git remote -v
# origin  https://github.com/brtitton/Manual.git (fetch)
# origin  https://github.com/brtitton/Manual.git (push)
```

As credenciais também já estão salvas no Git Credential Manager:

```bash
git config --global credential.helper store
```

> Com isso, os próximos comandos `git push` e `git pull` não pedirão usuário/senha.

---

## 2. Fluxo diário básico

Sempre que for trabalhar no projeto, siga estes passos:

### 2.1. Atualizar o código local

```bash
cd /c/laragon/www/auto
git pull origin master
```

### 2.2. Verificar o que foi alterado

```bash
git status
```

### 2.3. Preparar as alterações

Adicionar arquivos específicos:

```bash
git add docs/procedimentos/fluxo_git.md
```

Adicionar todas as alterações de uma vez:

```bash
git add .
```

### 2.4. Criar o commit

```bash
git commit -m "tipo: descrição curta do que foi feito"
```

Exemplos:

```bash
git commit -m "feat: adiciona visibilidade avançada no painel admin"
git commit -m "fix: corrige envio de e-mail para contratos importados"
git commit -m "docs: atualiza procedimento de recuperação de senha"
```

### 2.5. Enviar para o GitHub

```bash
git push origin master
```

---

## 3. Padrões de mensagem de commit

Use o formato: `tipo: descrição`

| Tipo | Uso |
|------|-----|
| `feat` | Nova funcionalidade |
| `fix` | Correção de bug |
| `docs` | Alteração em documentação |
| `style` | Ajustes de formatação, CSS, espaços |
| `refactor` | Refatoração sem mudar comportamento |
| `test` | Adição/ajuste de testes |
| `chore` | Tarefas diversas (build, dependências, config) |

Exemplos no contexto do projeto:

```bash
git commit -m "feat: exporta relatório de chamados em Excel"
git commit -m "fix: corrige duplicata na importação de CPFs"
git commit -m "docs: adiciona procedimento de envio de contratos"
git commit -m "chore: atualiza composer.lock"
```

---

## 4. Trabalhando com branches

Branches são úteis para desenvolver funcionalidades maiores, testar ideias ou corrigir bugs sem arriscar o `master`.

### 4.1. Criar um novo branch

```bash
git checkout -b feature/nome-da-funcionalidade
```

Exemplos:

```bash
git checkout -b feature/relatorio-contratos
git checkout -b fix/correcao-envio-email
git checkout -b docs/atualiza-procedimentos
```

### 4.2. Ver em qual branch você está

```bash
git branch
```

### 4.3. Commitar dentro do branch

```bash
git add .
git commit -m "feat: descrição da mudança"
```

### 4.4. Enviar o branch para o GitHub

```bash
git push -u origin feature/relatorio-contratos
```

### 4.5. Voltar ao master e juntar as alterações

```bash
git checkout master
git pull origin master
git merge feature/relatorio-contratos
```

### 4.6. Enviar o master atualizado

```bash
git push origin master
```

### 4.7. Deletar o branch após o merge

Local:

```bash
git branch -d feature/relatorio-contratos
```

Remoto:

```bash
git push origin --delete feature/relatorio-contratos
```

---

## 5. Exemplo completo com branch

```bash
# 1. Atualiza o master
cd /c/laragon/www/auto
git pull origin master

# 2. Cria e entra no branch
git checkout -b feature/relatorio-contratos

# 3. Edita os arquivos...

# 4. Commita no branch
git add .
git commit -m "feat: adiciona relatório de contratos enviados"

# 5. Envia o branch para o GitHub (opcional)
git push -u origin feature/relatorio-contratos

# 6. Volta ao master e faz o merge
git checkout master
git pull origin master
git merge feature/relatorio-contratos

# 7. Envia o master atualizado
git push origin master

# 8. Remove o branch local
git branch -d feature/relatorio-contratos
```

---

## 6. Quando usar branch?

| Situação | Recomendação |
|----------|--------------|
| Mudança pequena e rápida | Pode usar `master` diretamente |
| Nova funcionalidade maior | Use branch `feature/` |
| Correção de bug | Use branch `fix/` |
| Teste de ideia que pode não vingar | Use branch separado |
| Alteração em schema do banco | Use branch separado e aplique via migration |

---

## 7. Cuidados específicos deste projeto

- **Nunca commitar o arquivo `.env`** — ele contém senhas e tokens.
- **Não commitar dumps de banco (`*.sql`) fora de `database/migrations/`**.
- **Sempre validar sintaxe PHP antes de commitar**:

  ```bash
  php -l includes/api/contratos/enviar_email_contrato.php
  ```

- **Migrations SQL devem ser versionadas** em `database/migrations/YYYYMMDD_descricao.sql`.
- **Não commitar arquivos de upload**, logs ou exports — eles devem permanecer apenas no servidor.

---

## 8. Comandos úteis

### Ver histórico de commits

```bash
git log --oneline
git log --oneline -10
```

### Ver diferenças antes de commitar

```bash
git diff
git diff --staged
```

### Desfazer alterações não commitadas

Descartar mudanças em um arquivo específico:

```bash
git checkout -- includes/arquivo.php
```

Descartar todas as mudanças não commitadas:

```bash
git reset --hard
```

> Atenção: `git reset --hard` apaga alterações não salvas. Use com cuidado.

### Ver último commit em detalhes

```bash
git show
```

---

## 9. Resolução de problemas comuns

### Erro: `failed to push some refs`

Significa que o repositório remoto está mais atualizado que o seu local.

Solução:

```bash
git pull origin master
# resolva conflitos, se houver
git push origin master
```

### Erro: `Please tell me who you are`

Configure nome e e-mail do Git:

```bash
git config --global user.name "Seu Nome"
git config --global user.email "seu@email.com"
```

### Autenticação falhou

Se o Git pedir senha novamente, gere um novo Personal Access Token em:

```
https://github.com/settings/tokens
```

Use o token como senha no comando `git push`.

---

## 10. Resumo rápido

```bash
git pull origin master      # atualiza
# ... edita ...
git status                  # vê o que mudou
git add .                   # prepara
git commit -m "mensagem"    # commita
git push origin master      # envia
```
