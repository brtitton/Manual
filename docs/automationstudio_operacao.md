# Automacao Studio - operacao e homologacao

## Objetivo
Modulo local do GLPI para montar fluxos visuais auditaveis, com conexoes seguras, cofre de credenciais, execucao por usuario tecnico N8n e guardrails para AD/CAMG.

## Migrations obrigatorias
1. database/migrations/20260625_automationstudio.sql
2. database/migrations/20260627_automationstudio_phase6_security.sql
3. database/migrations/20260627_automationstudio_final_hardening.sql

A terceira migration e aditiva e cria indices para versionamento, execucoes, logs e testes de conexao. Ela nao altera versoes do Laragon/PHP/Apache/Nginx.

## Seguranca operacional
- Defina GLPI_AUTOMATIONSTUDIO_KEY antes da homologacao.
- Nunca grave senha final de usuario em config de no.
- Use password_encrypted apenas para credenciais tecnicas de conexao.
- Logs usam payload mascarado para password, senha, token, secret, api_key e equivalentes.
- AD CAMG nunca deve ser bloqueado, desativado ou desabilitado.
- Acoes de chamado sao executadas pelo usuario tecnico N8n.

## Perfis
- Administrador: edita, publica, executa, ve logs, rollback e credenciais.
- Desenvolvedor: edita, publica, executa, ve logs e rollback; nao altera credenciais.
- Tecnico: executa e ve logs.
- Leitura: acesso de visualizacao sem execucao.

## Testes
Rodar:

```powershell
C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe C:\laragon\www\glpi\tests\automationstudio_smoke.php
node --check C:\laragon\www\glpi\includes\js\automationstudio.js
```

## Checklist de homologacao
- Aplicar as tres migrations.
- Confirmar usuario N8n ativo em usuarios.
- Configurar GLPI_AUTOMATIONSTUDIO_KEY.
- Criar conexao AD HML e testar.
- Criar fluxo simples, validar, salvar e publicar.
- Executar fluxo publicado e verificar execucao/logs.
- Testar tentativa de publicar fluxo invalido.
- Testar bloqueio CAMG para acao insegura.
- Testar perfil tecnico: executar sem alterar credenciais.


## AD e Linux - prontidao funcional
- Por seguranca, o AD roda em modo simulacao por padrao. Para execucao real, defina GLPI_AUTOMATIONSTUDIO_AD_MODE=real e garanta modulo PowerShell ActiveDirectory no servidor.
- O primeiro fluxo funcional deve conter: Execucao manual -> Selecionar AD -> Desbloquear conta AD -> Trocar senha AD -> Encerrar com sucesso.
- O contexto de teste precisa enviar user_login e new_password. A senha transitoria nunca deve ficar salva no JSON do no.
- Para desbloqueio de conta, nao use conexao CAMG. CAMG permanece protegido contra bloqueio/desbloqueio/desativacao.
- Linux continua seguro: use apenas script_id permitido; command/script arbitrario permanece bloqueado.

Teste final:

```powershell
C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe C:\laragon\www\glpi\tests\automationstudio_functional_readiness.php
```
