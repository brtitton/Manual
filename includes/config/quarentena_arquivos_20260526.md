# Quarentena de arquivos - 2026-05-26

Arquivos movidos para `includes/exports/quarantine/20260526` durante a limpeza do Check Servidor.

## Objetivo

Manter fora da raiz publica arquivos de teste, diagnostico, dumps SQL e copias `.bak` enquanto a producao ainda nao foi homologada.

## Decisao atual

- Manter a quarentena ate a validacao em Linux.
- Nao restaurar estes arquivos para a raiz publica sem revisao tecnica.
- Antes da producao, decidir se o conteudo sera exportado como historico, mantido em area protegida ou removido.

## Itens movidos

- `cohab_chamados.sql`
- `db2_10052026_glpi.sql`
- `includes/css/analytics.bak`
- `includes/css/chamados.bak`
- `includes/css/openticket.bak`
- `includes/api/teste.php`
- `testar_api.php`
- `testar_login.php`
- `testar_login_direto.php`
- `teste.php`
- `teste_api_usuario.php`
- `verifica_senha.php`

## Observacoes

O diretorio `includes/exports` deve permanecer protegido por `.htaccess` e nao deve ser usado como area publica de download direto. Downloads tecnicos devem passar por rotas autenticadas.
