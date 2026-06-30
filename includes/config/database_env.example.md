# Configuração segura do banco de dados

O arquivo `includes/config/database.php` não deve guardar senha de produção.
Ele usa senha vazia no ambiente local e lê as credenciais do servidor por variáveis de ambiente.

## Laragon/local

Não precisa definir senha quando o MySQL local usa `root` sem senha.

Opcionalmente, defina:

```ini
GLPI_ENV=local
GLPI_DB_HOST=localhost
GLPI_DB_NAME=cohab_chamados
GLPI_DB_USER=root
GLPI_DB_PASS=
GLPI_DB_CHARSET=utf8mb4
```

## Produção Linux/Apache

Opção 1: configure no VirtualHost, arquivo de ambiente do Apache/PHP-FPM ou serviço do servidor:

```apache
SetEnv GLPI_ENV producao
SetEnv GLPI_DB_HOST localhost
SetEnv GLPI_DB_NAME cohab_chamados
SetEnv GLPI_DB_USER root
SetEnv GLPI_DB_PASS "SENHA_DE_PRODUCAO_AQUI"
SetEnv GLPI_DB_CHARSET utf8mb4
```

Depois reinicie o serviço web.

## Produção quando o VirtualHost não repassa variáveis

Alguns ambientes Apache/PHP-FPM não entregam `SetEnv` ao PHP. Nesse caso, use o arquivo local protegido:

1. Copie:

```bash
cp includes/config/database.local.example.php includes/config/database.local.php
```

2. Edite `includes/config/database.local.php` e informe a senha real.

3. Ajuste permissão para o servidor web conseguir ler, sem expor para outros usuários:

```bash
chown www-data:www-data includes/config/database.local.php
chmod 640 includes/config/database.local.php
```

4. Confirme que `includes/config/.htaccess` existe e contém:

```apache
Require all denied
```

O `database.php` tenta ler as credenciais nesta ordem:

1. variável de ambiente (`getenv`, `apache_getenv`, `$_SERVER`, `$_ENV`);
2. `includes/config/database.local.php`;
3. senha vazia apenas em ambiente local.

Em produção, se não existir senha em variável nem no arquivo local, o sistema bloqueia a conexão para evitar uso acidental de senha vazia.
