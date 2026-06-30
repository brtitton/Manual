# Deploy para Produção — GLPI/Helpdesk

> **Data de criação:** 16/06/2026  
> **Servidor:** Ubuntu 22.04 LTS  
> **Caminho de produção:** `/var/www/html/glpi`  
> **Domínio:** `https://ti.cohab.mg.gov.br/glpi/`  
> **Usuário de deploy:** `cloud`  
> **Usuário do Apache:** `www-data`

---

## Resumo dos passos

| Passo | Descrição | Status |
|-------|-----------|--------|
| 1 | Parar o Apache | **NÃO REALIZADO** |
| 2 | Renomear diretório atual | Realizado |
| 3 | Criar novo diretório e ajustar dono para `cloud` | Realizado |
| 4 | Copiar arquivos do Laragon pelo WinSCP | Realizado |
| 5 | Restaurar pastas/arquivos sensíveis da pasta antiga | Realizado |
| 6 | Apagar arquivos desnecessários/lixo | **NÃO REALIZADO** |
| 7 | Ajustar permissões | **NÃO REALIZADO** |
| 8 | Gerar novas chaves do n8n com `openssl` | **NÃO REALIZADO** |
| 9 | Inserir variáveis de ambiente no vhost do Apache | Realizado (faltam apenas as chaves do passo 8) |
| 10 | Reiniciar Apache e testar | **NÃO REALIZADO** |

---

## Passo 1 — Parar o Apache

> **Status:** NÃO REALIZADO

Conecte-se no servidor via SSH e pare o Apache antes de mexer nos arquivos. Isso evita que usuários acessem a aplicação no meio da cópia.

```bash
sudo systemctl stop apache2
```

> Não é necessário parar o MySQL.

---

## Passo 2 — Renomear o diretório atual (backup imediato)

> **Status:** Realizado

```bash
cd /var/www/html
sudo mv glpi glpi_antigo_$(date +%Y%m%d_%H%M%S)
```

Isso cria uma pasta como:

```
/var/www/html/glpi_antigo_20260616_131430
```

> **Não apague a pasta antiga ainda.** Ela é a rede de segurança caso precise voltar atrás.

---

## Passo 3 — Criar o novo diretório

> **Status:** Realizado

```bash
sudo mkdir /var/www/html/glpi
sudo chown cloud:cloud /var/www/html/glpi
```

O comando `chown` deixa o usuário `cloud` como dono da pasta, permitindo que o WinSCP copie os arquivos.

---

## Passo 4 — Copiar os arquivos do Laragon pelo WinSCP

> **Status:** Realizado

1. Abra o WinSCP.
2. Conecte-se ao servidor.
3. No lado do servidor, vá para `/var/www/html/glpi`.
4. No lado do Windows, entre em `C:\laragon\www\glpi`.
5. Selecione tudo (`Ctrl + A`).
6. Arraste para o lado direito (servidor).

Deixe copiar **tudo**. As pastas que não devem vir do ambiente de teste serão restauradas no passo 5.

---

## Passo 5 — Restaurar arquivos/pastas que não podem vir do ambiente de teste

> **Status:** Realizado

No servidor, execute:

```bash
cd /var/www/html/glpi

# Remove pastas/arquivos que vieram do Windows
sudo rm -rf uploads backup includes/logs includes/exports includes/backups .env

# Restaura da pasta antiga
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/uploads .
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/backup .
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/includes/logs includes/
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/includes/exports includes/
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/includes/backups includes/
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/.env .
sudo cp -a /var/www/html/glpi_antigo_20260616_131430/includes/config/database.local.php includes/config/
```

> Troque `glpi_antigo_20260616_131430` pelo nome real da pasta que foi gerada no passo 2.

---

## Passo 6 — Apagar arquivos desnecessários

> **Status:** NÃO REALIZADO

No servidor, execute:

```bash
cd /var/www/html/glpi

# Arquivos de lixo do Windows/WinSCP
sudo find . -type f \( \
    -name "Thumbs.db" -o \
    -name "desktop.ini" -o \
    -name "*.tmp" -o \
    -name "*.bak" -o \
    -name "*.swp" \
\) -delete

# Arquivos compactados e dumps que não devem ficar publicados
sudo rm -f glpi_project_local_*.zip
sudo rm -f dump_cohab_chamados_local_*.sql
```

---

## Passo 7 — Ajustar permissões

> **Status:** NÃO REALIZADO

Ainda no servidor:

```bash
cd /var/www/html/glpi

# Dono dos arquivos para o Apache
sudo chown -R www-data:www-data .

# Pastas: leitura e execução
sudo find . -type d -exec chmod 755 {} +

# Arquivos: apenas leitura
sudo find . -type f -exec chmod 644 {} +

# Pastas que precisam de escrita pelo Apache
sudo chmod -R 775 uploads backup includes/logs includes/exports includes/backups
```

Explicação:

- `www-data` é o usuário do Apache no Ubuntu.
- `755` em pastas permite leitura e navegação.
- `644` em arquivos permite leitura, mas não alteração.
- `775` nas pastas de upload/backup/logs permite que o Apache escreva.

---

## Passo 8 — Gerar as novas chaves do n8n

> **Status:** NÃO REALIZADO

O n8n precisa de duas chaves secretas:

- `GLPI_N8N_API_TOKEN` — token usado para autenticar as chamadas entre o GLPI e o n8n.
- `GLPI_N8N_ENCRYPTION_KEY` — chave usada para criptografar dados sensíveis no banco.

Essas chaves são geradas com o OpenSSL, uma ferramenta de criptografia já instalada no Ubuntu.

### 8.1 Gerar o token (64 caracteres hexadecimais)

```bash
openssl rand -hex 32
```

Saída exemplo:

```
f4a8c2b1e7d9a3b5c6e8f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1
```

Copie esse valor.

### 8.2 Gerar a chave de criptografia (44 caracteres base64)

```bash
openssl rand -base64 32
```

Saída exemplo:

```
AbCdEfGhIjKlMnOpQrStUvWxYz1234567890+/==
```

Copie esse valor também.

> Se o comando `openssl` não existir, instale com:
> ```bash
> sudo apt update && sudo apt install openssl -y
> ```

---

## Passo 9 — Inserir as chaves no vhost do Apache

> **Status:** Realizado (faltam apenas os valores do passo 8)

Edite o arquivo do vhost:

```bash
sudo nano /etc/apache2/sites-available/ti-cohab-mg.conf
```

Procure as linhas:

```apache
SetEnv GLPI_N8N_API_TOKEN ""
SetEnv GLPI_N8N_ENCRYPTION_KEY ""
```

Cole os valores gerados no passo 8:

```apache
SetEnv GLPI_N8N_API_TOKEN "f4a8c2b1e7d9a3b5c6e8f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1"
SetEnv GLPI_N8N_ENCRYPTION_KEY "AbCdEfGhIjKlMnOpQrStUvWxYz1234567890+/=="
```

> **Mantenha as aspas** em volta dos valores.

Se as linhas não existirem, adicione dentro do bloco `<VirtualHost ...>`:

```apache
SetEnv GLPI_N8N_ENABLED "true"
SetEnv GLPI_N8N_API_TOKEN "cole_aqui_o_token"
SetEnv GLPI_N8N_ENCRYPTION_KEY "cole_aqui_a_chave"
SetEnv GLPI_N8N_PASSWORD_LINK_TTL "30"
SetEnv GLPI_N8N_PASSWORD_TASK_LIMIT "20"
```

Salve:

- `Ctrl + O`
- `Enter`
- `Ctrl + X`

---

## Passo 10 — Reiniciar o Apache e testar

> **Status:** NÃO REALIZADO

Reinicie o Apache para aplicar as novas variáveis de ambiente:

```bash
sudo systemctl restart apache2
```

Verifique se o Apache subiu sem erros:

```bash
sudo apachectl configtest
sudo systemctl status apache2 --no-pager
```

Acesse a aplicação:

```
https://ti.cohab.mg.gov.br/glpi/
```

Testes recomendados:

1. Login de um usuário comum.
2. Login de um técnico.
3. Abertura de chamado com anexo.
4. Redirecionamento/atribuição de chamado.
5. Redefinição de senha (fluxo do n8n).

---

## Rollback (se algo der errado)

Se a aplicação não funcionar, volte para a versão anterior rapidamente:

```bash
sudo systemctl stop apache2
sudo rm -rf /var/www/html/glpi
sudo mv /var/www/html/glpi_antigo_20260616_131430 /var/www/html/glpi
sudo systemctl start apache2
```

> Troque o nome da pasta antiga pelo nome real.

---

## Limpeza final (após validação em produção)

Depois que tudo estiver funcionando por 24 a 48 horas, apague a pasta antiga:

```bash
sudo rm -rf /var/www/html/glpi_antigo_20260616_131430
```

> Não apague antes de ter certeza de que o novo deploy está estável.

---

## Checklist final

- [ ] Apache parado no início do deploy.
- [ ] Pasta antiga renomeada.
- [ ] Arquivos copiados pelo WinSCP.
- [ ] Pastas sensíveis (`uploads`, `backup`, `logs`, `exports`, `backups`, `.env`, `database.local.php`) restauradas da pasta antiga.
- [ ] Arquivos de lixo removidos.
- [ ] Permissões ajustadas (`www-data`, `755/644/775`).
- [ ] Chaves do n8n geradas com `openssl`.
- [ ] Chaves inseridas no vhost do Apache.
- [ ] Apache reiniciado.
- [ ] Aplicação testada no navegador.
- [ ] Pasta antiga removida após validação.

---

# Resumo rápido — apenas o que falta fazer na versão nova

> Execute os comandos abaixo no servidor de produção.

## 1. Parar o Apache

```bash
sudo systemctl stop apache2
```

## 2. Apagar arquivos desnecessários

```bash
cd /var/www/html/glpi

sudo find . -type f \( \
    -name "Thumbs.db" -o \
    -name "desktop.ini" -o \
    -name "*.tmp" -o \
    -name "*.bak" -o \
    -name "*.swp" \
\) -delete

sudo rm -f glpi_project_local_*.zip
sudo rm -f dump_cohab_chamados_local_*.sql
```

## 3. Ajustar permissões

```bash
cd /var/www/html/glpi

sudo chown -R www-data:www-data .
sudo find . -type d -exec chmod 755 {} +
sudo find . -type f -exec chmod 644 {} +

sudo chmod -R 775 uploads backup includes/logs includes/exports includes/backups
```

## 4. Gerar as novas chaves do n8n

Rode um comando de cada vez e copie os valores gerados:

```bash
openssl rand -hex 32
```

```bash
openssl rand -base64 32
```

## 5. Colocar as chaves no vhost do Apache

```bash
sudo nano /etc/apache2/sites-available/ti-cohab-mg.conf
```

Procure as linhas:

```apache
SetEnv GLPI_N8N_API_TOKEN ""
SetEnv GLPI_N8N_ENCRYPTION_KEY ""
```

Substitua pelos valores copiados no passo anterior, mantendo as aspas:

```apache
SetEnv GLPI_N8N_API_TOKEN "cole_aqui_o_primeiro_valor"
SetEnv GLPI_N8N_ENCRYPTION_KEY "cole_aqui_o_segundo_valor"
```

Salve com `Ctrl + O`, `Enter`, `Ctrl + X`.

## 6. Reiniciar o Apache e testar

```bash
sudo systemctl restart apache2
```

Verifique se subiu sem erros:

```bash
sudo apachectl configtest
sudo systemctl status apache2 --no-pager
```

Acesse a aplicação:

```
https://ti.cohab.mg.gov.br/glpi/
```

Teste:

- Login de usuário comum
- Login de técnico
- Abertura de chamado
- Redefinição de senha (n8n)
