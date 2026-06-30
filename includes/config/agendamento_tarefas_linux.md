# Configuracao manual no Linux - Agendamento de tarefas e relatorios por e-mail

Este arquivo serve como roteiro para configurar manualmente, no servidor Linux, a rotina de tarefas agendadas do GLPI 2026.

As tarefas cadastradas pelo painel administrativo ficam na tabela `scheduled_tasks`. O Linux deve chamar periodicamente o arquivo:

```bash
/caminho/do/projeto/glpi/includes/tasks/run_scheduled_tasks.php
```

O envio de e-mail usa a configuracao ja existente em:

```bash
/caminho/do/projeto/glpi/includes/config/email_config.php
```

Nao e necessario criar uma nova configuracao SMTP para os relatorios agendados.

## 1. Confirmar o PHP CLI

No servidor Linux, verifique a versao do PHP:

```bash
php -v
```

Recomendado: PHP 8.0 ou superior.

Se houver mais de uma versao instalada, descubra o caminho correto:

```bash
which php
```

Exemplos comuns:

```bash
/usr/bin/php
/usr/local/bin/php
/opt/remi/php82/root/usr/bin/php
```

Use esse caminho no cron.

## 2. Ajustar permissao das pastas de saida

As tarefas geram arquivos em:

```bash
/caminho/do/projeto/glpi/includes/exports/scheduled_reports
/caminho/do/projeto/glpi/backup/scheduled
```

Crie as pastas, se nao existirem:

```bash
mkdir -p /caminho/do/projeto/glpi/includes/exports/scheduled_reports
mkdir -p /caminho/do/projeto/glpi/backup/scheduled
```

Ajuste o dono para o usuario usado pelo servidor web/cron. Exemplos comuns: `www-data`, `apache` ou `nginx`.

Debian/Ubuntu:

```bash
chown -R www-data:www-data /caminho/do/projeto/glpi/includes/exports
chown -R www-data:www-data /caminho/do/projeto/glpi/backup/scheduled
chmod -R 775 /caminho/do/projeto/glpi/includes/exports
chmod -R 775 /caminho/do/projeto/glpi/backup/scheduled
```

CentOS/RHEL/AlmaLinux com Apache:

```bash
chown -R apache:apache /caminho/do/projeto/glpi/includes/exports
chown -R apache:apache /caminho/do/projeto/glpi/backup/scheduled
chmod -R 775 /caminho/do/projeto/glpi/includes/exports
chmod -R 775 /caminho/do/projeto/glpi/backup/scheduled
```

## 3. Testar manualmente antes do cron

Execute:

```bash
cd /caminho/do/projeto/glpi
/usr/bin/php includes/tasks/run_scheduled_tasks.php
```

Antes disso, rode tambem o checklist operacional:

```bash
cd /caminho/do/projeto/glpi
/usr/bin/php includes/tasks/linux_environment_check.php
```

Ele valida:

```text
- Permissao de escrita em includes/exports
- Permissao de escrita em includes/logs
- Permissao de escrita em backup/scheduled
- Permissao de escrita em uploads
- Extensoes PHP para banco, upload/PDF, SMTP TLS e UTF-8
- Timezone do PHP
- Timezone/hora do MySQL/MariaDB
- Presenca da configuracao SMTP
- Protecao basica em uploads/.htaccess
```

Resultado esperado:

```text
[]
```

ou uma lista JSON com tarefas executadas.

Se retornar erro de banco, revise `includes/config/database.php`.
Se retornar erro de e-mail, revise `includes/config/email_config.php` e a liberacao SMTP do servidor.

## 4. Configurar o cron

Abra o cron do usuario adequado.

Para usar o mesmo usuario do Apache/Nginx:

```bash
sudo crontab -u www-data -e
```

ou, em servidores com Apache no CentOS/RHEL:

```bash
sudo crontab -u apache -e
```

Adicione:

```cron
* * * * * cd /caminho/do/projeto/glpi && /usr/bin/php includes/tasks/run_scheduled_tasks.php >> /caminho/do/projeto/glpi/includes/logs/scheduled_tasks_cron.log 2>&1
```

Observacao: o cron roda a cada minuto, mas cada tarefa so executa quando `next_run_at <= NOW()` e `active = 1`.

## 5. Criar pasta de logs do cron

Se a pasta `includes/logs` nao existir:

```bash
mkdir -p /caminho/do/projeto/glpi/includes/logs
chown -R www-data:www-data /caminho/do/projeto/glpi/includes/logs
chmod -R 775 /caminho/do/projeto/glpi/includes/logs
```

Para acompanhar:

```bash
tail -f /caminho/do/projeto/glpi/includes/logs/scheduled_tasks_cron.log
```

## 6. Verificar data, hora e timezone

Confirme a hora do servidor:

```bash
date
timedatectl
```

Se precisar ajustar para Brasil:

```bash
sudo timedatectl set-timezone America/Sao_Paulo
```

O MySQL/MariaDB tambem deve estar com horario coerente, pois as tarefas usam `NOW()` para comparar `next_run_at`.

## 7. Configurar os destinatarios no painel

No sistema:

1. Acesse `Painel de Administracao`.
2. Abra `Agendamento de Tarefas`.
3. Edite ou crie uma tarefa.
4. Informe o campo de destinatarios de e-mail, por exemplo:

```text
suporte@empresa.gov.br, gestor@empresa.gov.br
```

5. Salve e use `Executar agora` para validar o envio.

## 8. Tipos de relatorio disponiveis

Atualmente a rotina suporta:

```text
weekly_ticket_summary              Relatorio semanal de chamados
weekly_database_backup             Backup semanal dos dados
daily_open_tickets_summary         Resumo diario de chamados abertos
monthly_knowledge_base_summary     Relatorio mensal da base de conhecimento
weekly_audit_summary               Relatorio semanal de auditoria
weekly_kb_opportunities_summary    Oportunidades semanais para KB
```

## 9. Checklist rapido de producao

Antes de considerar finalizado:

```text
[ ] PHP CLI aponta para PHP 8.0 ou superior
[ ] Cron criado no usuario correto
[ ] Permissao de escrita em includes/exports/scheduled_reports
[ ] Permissao de escrita em backup/scheduled
[ ] Permissao de escrita em includes/logs
[ ] includes/config/database.php correto no Linux
[ ] includes/config/email_config.php usando SMTP liberado
[ ] Data/hora/timezone corretos
[ ] Teste manual executado sem erro
[ ] Teste "Executar agora" no painel enviou e-mail
```

## 10. Exemplo final completo

Exemplo considerando projeto em `/var/www/html/glpi`, PHP em `/usr/bin/php` e usuario web `www-data`:

```bash
sudo mkdir -p /var/www/html/glpi/includes/exports/scheduled_reports
sudo mkdir -p /var/www/html/glpi/backup/scheduled
sudo mkdir -p /var/www/html/glpi/includes/logs

sudo chown -R www-data:www-data /var/www/html/glpi/includes/exports
sudo chown -R www-data:www-data /var/www/html/glpi/backup/scheduled
sudo chown -R www-data:www-data /var/www/html/glpi/includes/logs

sudo chmod -R 775 /var/www/html/glpi/includes/exports
sudo chmod -R 775 /var/www/html/glpi/backup/scheduled
sudo chmod -R 775 /var/www/html/glpi/includes/logs

cd /var/www/html/glpi
/usr/bin/php includes/tasks/run_scheduled_tasks.php

sudo crontab -u www-data -e
```

Linha do cron:

```cron
* * * * * cd /var/www/html/glpi && /usr/bin/php includes/tasks/run_scheduled_tasks.php >> /var/www/html/glpi/includes/logs/scheduled_tasks_cron.log 2>&1
```
