# Revisao de seguranca - 2026-05-15

Este arquivo registra a primeira rodada de endurecimento do projeto GLPI.

## Implementado

- Headers HTTP de seguranca no PHP e no `.htaccess`:
  - `X-Content-Type-Options`
  - `X-Frame-Options`
  - `Referrer-Policy`
  - `Permissions-Policy`
  - `Cross-Origin-Resource-Policy`
  - `Strict-Transport-Security` quando HTTPS estiver ativo
- Sessao reforcada em `includes/security.php`:
  - `session.use_strict_mode`
  - cookie `HttpOnly`
  - cookie `SameSite=Lax`
  - cookie `Secure` quando HTTPS estiver ativo
- Politica de senha centralizada em `security_password_policy()`:
  - minimo de 10 caracteres
  - letra maiuscula
  - letra minuscula
  - numero
  - caractere especial
  - bloqueio de repeticao excessiva
  - evita conter login, e-mail ou partes do nome
- Bloqueio temporario de login:
  - 5 falhas em 15 minutos por login + IP
  - bloqueio temporario de 15 minutos
  - tabela `login_attempts`
- Log de acesso negado via auditoria:
  - falta de login
  - falta de perfil admin
  - CSRF invalido
  - metodo HTTP invalido
  - login bloqueado
- CSRF aplicado ao login e recuperacao de senha.
- Link de recuperacao de senha gerado pelo host atual, sem dominio fixo.
- Debug controlado ja existente em `includes/debug_console.php`:
  - aparece no F12 apenas para localhost ou admin
  - pode ser ligado/desligado via `AppDebug.on()` e `AppDebug.off()`
- Dependencias externas:
  - Font Awesome e Material Icons estao locais.
  - Chart/TinyMCE/Cropper estao locais.
  - Busca inicial nao encontrou CDN ativo em paginas principais, exceto URLs em comentarios de bibliotecas ou links de documentacao.

## Arquivos alterados nesta rodada

- `.htaccess`
- `Index.php`
- `includes/security.php`
- `includes/classes/Auth.php`
- `includes/api/processar_login.php`
- `includes/api/enviar_recuperacao.php`
- `includes/api/salvar_usuario.php`
- `includes/api/atualizar_usuario.php`
- `redefinir_senha.php`
- `includes/js/script.js`
- `includes/js/users.js`
- `includes/audit.php`
- `database/migrations/20260515_1200_create_login_attempts.sql`

## Pendencias recomendadas para proxima rodada

- Trocar `session_start()` manual por `security_start_session()` em todas as rotas antigas.
- Desativar ou remover arquivos de teste em producao, mesmo com `.htaccess` bloqueando.
- Migrar rotas antigas duplicadas da Base de Conhecimento para as rotas novas com `security_*`.
- Revisar rotas GET que retornam dados para garantir escopo por usuario quando nao for admin.
- Aplicar CSRF em todos os POST legados que ainda usam validacao manual.
- Padronizar todos os uploads usando uma unica funcao compartilhada.
- Revisar HTML com conteudo vindo do banco e manter `htmlspecialchars` ou HTMLPurifier conforme o caso.
- Executar validacao no servidor Linux com extensoes PHP reais do ambiente (`pdo_mysql`, `fileinfo`, `mbstring`, `openssl`).
