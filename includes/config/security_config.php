<?php

// Configuracoes centralizadas de seguranca da autenticacao.
// Ajuste aqui a politica de bloqueio por excesso de tentativas de login.
define('LOGIN_MAX_FAILED_ATTEMPTS', 3);
define('LOGIN_ATTEMPT_WINDOW_MINUTES', 15);
define('LOGIN_LOCK_MINUTES', 15);
define('LOGIN_LOCK_SUPPORT_EMAIL', 'tihelpdesk@cohab.mg.gov.br');

// Tempo maximo de inatividade da sessao autenticada.
// 900 segundos = 15 minutos.
define('APP_SESSION_IDLE_TIMEOUT_SECONDS', 900);

// Fuso horario padrao usado quando nao houver configuracao salva no banco.
define('APP_TIMEZONE', 'America/Sao_Paulo');
