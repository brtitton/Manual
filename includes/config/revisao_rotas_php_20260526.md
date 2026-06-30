# Revisao de rotas PHP - 2026-05-26

## Ja tratado nesta etapa

- Arquivos de teste da raiz publica movidos para quarentena.
- `includes/api/teste.php` movido para quarentena.
- `includes/logs/.htaccess` criado para bloquear acesso direto.
- Check Servidor passou a exibir quadro de riscos do projeto.
- Quadro de riscos passou a ignorar a quarentena controlada e diagnosticos internos autorizados.

## Pontos que seguem para revisao controlada

Estas rotas devem ser revisadas antes da producao. Algumas podem ser intencionais, mas precisam estar documentadas.

| Arquivo | Ponto de atencao | Acao recomendada |
|---|---|---|
| `includes/api/session_touch.php` | Ja exige login JSON e POST JSON. | Confirmar se heartbeat tera excecao formal de CSRF ou se recebera token CSRF. |
| `includes/api/n8n_password_tasks.php` | Integracao externa ja exige token Bearer ou `X-N8N-Token` e registra negacao. | Antes da producao, validar token forte em arquivo fora do versionamento e, se possivel, allowlist de IP. |
| `includes/api/n8n_periodos_usuarios.php` | Integracao externa ja exige token Bearer ou `X-N8N-Token` e registra negacao. | Antes da producao, validar token forte em arquivo fora do versionamento e, se possivel, allowlist de IP. |
| `includes/api/visualizar_anexo.php` | Entrega de arquivo ja valida login, path em `uploads/chamados`, permissao do chamado e sigilo. | Manter em monitoramento e testar PDF/imagem no Linux. |
| `includes/api/enviar_email.php` | Funcao de e-mail com credencial SMTP fixa no codigo. | Mover senha SMTP para variavel de ambiente ou arquivo local protegido antes da producao. |
| `includes/api/enviar_email_simples.php` | Funcao de e-mail com credencial SMTP fixa no codigo. | Mover senha SMTP para variavel de ambiente ou arquivo local protegido antes da producao. |
| `includes/api/gerahash.php` | Utilitario sensivel restrito a dev. | Remover da producao ou manter apenas em ambiente dev. |
| `base_conhecimento/excluir.php` | Rota legada desativada com `410` e permissao KB. | Confirmar que a tela usa `excluir_kb.php`. |
| `base_conhecimento/salvar.php` | Rota legada desativada com `410` e permissao KB. | Confirmar que a tela usa `salvar_kb.php`. |

## Risco tecnico identificado

As rotas `includes/api/enviar_email.php` e `includes/api/enviar_email_simples.php` ainda possuem senha SMTP diretamente no codigo. A aplicacao pode continuar funcionando assim no ambiente atual, mas a producao deve migrar esta credencial para configuracao externa protegida, de forma parecida com o tratamento previsto para senha do banco.

## Criterio de aceite

Cada rota publica ou interna deve ter decisao explicita sobre:

- controle de sessao;
- permissao por perfil;
- CSRF em POST;
- SQL preparado;
- validacao de upload;
- sanitizacao de saida HTML ou JSON;
- log de acesso negado quando aplicavel.
