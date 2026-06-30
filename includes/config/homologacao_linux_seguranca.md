# Homologacao Linux - seguranca e permissoes

Use este roteiro antes de promover uma versao para producao em Linux.

## 1. Executar Check Servidor

No Painel de Administracao, acesse `Check Servidor` com usuario de perfil desenvolvedor e execute o check completo.

O resultado esperado deve apresentar:

- sem erros em permissoes essenciais;
- sem arquivos `.sql`, `.bak` ou testes expostos em area publica;
- diretorios sensiveis protegidos por `.htaccess` ou regra equivalente do servidor;
- extensoes PHP exigidas carregadas;
- timezone coerente entre sistema operacional, PHP e banco.

## 2. Permissoes de escrita esperadas

Estes diretorios precisam permitir escrita pelo usuario do servidor web:

- `includes/exports`
- `includes/logs`
- `backup/scheduled`
- `uploads`

Exemplo de ajuste, adaptando usuario e grupo do servidor:

```bash
sudo chown -R www-data:www-data includes/exports includes/logs backup/scheduled uploads
sudo find includes/exports includes/logs backup/scheduled uploads -type d -exec chmod 750 {} \;
sudo find includes/exports includes/logs backup/scheduled uploads -type f -exec chmod 640 {} \;
```

## 3. Diretorios que nao devem ser editaveis pela aplicacao

Em producao, o PHP nao deve gravar em diretorios de codigo:

- `includes/api`
- `includes/classes`
- `includes/js`
- `includes/css`
- `base_conhecimento`

## 4. Testes de acesso direto

Validar no navegador ou via `curl` que estes caminhos nao exponham listagem ou arquivos internos:

```bash
curl -I https://SEU_DOMINIO/glpi/includes/config/
curl -I https://SEU_DOMINIO/glpi/includes/logs/
curl -I https://SEU_DOMINIO/glpi/includes/exports/
curl -I https://SEU_DOMINIO/glpi/backup/
```

O esperado e `403`, `404` ou redirecionamento controlado. Nao deve retornar listagem de diretorio.

## 5. Arquivos em quarentena

Antes da producao, revisar `includes/exports/quarantine/20260526` e decidir:

- manter em area protegida;
- exportar para armazenamento administrativo;
- remover definitivamente apos backup.

Nao copie a quarentena para area publica do servidor.
