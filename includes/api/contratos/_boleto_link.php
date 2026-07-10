<?php
/**
 * Helper compartilhado para geração e verificação de links seguros de boleto.
 *
 * URL gerada: https://host/glpi/doc/TOKEN
 * TOKEN = base64url(filename|exp) . "." . HMAC-SHA256(base64url(filename|exp))
 *
 * O token é opaco: não expõe nome do arquivo, caminho, nem timestamp legível.
 */

if (!defined('BOLETO_EXPIRY_DAYS_DEFAULT')) {
    define('BOLETO_EXPIRY_DAYS_DEFAULT', 60);
}

function _boleto_shared_secret(): string {
    $local = __DIR__ . '/../../config/database.local.php';
    if (is_file($local)) {
        $cfg = @include $local;
        if (is_array($cfg) && !empty($cfg['BOLETO_SECRET'])) return (string)$cfg['BOLETO_SECRET'];
    }
    $host = $_SERVER['HTTP_HOST'] ?? 'glpi-cohab';
    return hash('sha256', $host . realpath(__DIR__ . '/../../..') . 'boleto-cohab-2025');
}

/**
 * Retorna a URL base do projeto (ex.: https://localhost/glpi/).
 * Carrega environment.php sob demanda para não depender da ordem de includes.
 */
function _boleto_base_url(): string {
    if (!function_exists('app_base_url')) {
        $envFile = __DIR__ . '/../../environment.php';
        if (is_file($envFile)) {
            require_once $envFile;
        }
    }
    $basePath = function_exists('app_base_url') ? app_base_url() : '';
    $scheme   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return rtrim($scheme . '://' . $host, '/') . '/' . ltrim($basePath, '/');
}

function _boleto_b64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function _boleto_b64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}

/**
 * Gera token opaco: base64url(filename|exp).HMAC
 */
function boleto_gerar_token(string $filename, int $exp): string {
    $payload = _boleto_b64url_encode($filename . '|' . $exp);
    $sig     = hash_hmac('sha256', $payload, _boleto_shared_secret());
    return $payload . '.' . $sig;
}

/**
 * Verifica token e retorna ['filename', 'exp'] ou false.
 */
function boleto_verificar_token(string $token): array|false {
    $dot = strrpos($token, '.');
    if ($dot === false) return false;

    $payload  = substr($token, 0, $dot);
    $sig      = substr($token, $dot + 1);
    $expected = hash_hmac('sha256', $payload, _boleto_shared_secret());

    if (!hash_equals($expected, $sig)) return false;

    $decoded = _boleto_b64url_decode($payload);
    $pipe    = strrpos($decoded, '|');
    if ($pipe === false) return false;

    $filename = basename(substr($decoded, 0, $pipe));
    $exp      = (int)substr($decoded, $pipe + 1);

    return ['filename' => $filename, 'exp' => $exp];
}

/**
 * Gera URL limpa: https://host/glpi/doc/TOKEN
 *
 * @param string   $filename     Nome do arquivo (basename)
 * @param int|null $expTimestamp Timestamp Unix. Null = +BOLETO_EXPIRY_DAYS_DEFAULT dias.
 * @return array{url:string, exp:int, exp_label:string}
 */
function boleto_gerar_link(string $filename, ?int $expTimestamp = null): array {
    if ($filename === '') return ['url' => '', 'exp' => 0, 'exp_label' => ''];

    $exp   = $expTimestamp ?? (time() + BOLETO_EXPIRY_DAYS_DEFAULT * 86400);
    $token = boleto_gerar_token($filename, $exp);

    $local = __DIR__ . '/../../config/database.local.php';
    $publicHost = '';
    if (is_file($local)) {
        $cfg = @include $local;
        if (is_array($cfg) && !empty($cfg['BOLETO_PUBLIC_HOST'])) {
            $publicHost = rtrim($cfg['BOLETO_PUBLIC_HOST'], '/');
        }
    }

    if ($publicHost !== '') {
        $base = $publicHost;
    } else {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = $scheme . '://' . $host;
    }

    // /doc/ está na raiz do domínio (doc.php + .htaccess fora de /glpi/)
    return [
        'url'       => $base . '/doc/' . $token,
        'exp'       => $exp,
        'exp_label' => date('d/m/Y', $exp),
    ];
}

/**
 * Token de confirmação de recebimento — mesmo esquema HMAC do link de boleto,
 * mas o payload é o ID do contrato (não um nome de arquivo), pois não serve
 * um arquivo: marca whatsapp_contratos.confirmado_em quando o titular clica.
 */
function confirmacao_gerar_token(int $id, ?int $expTimestamp = null): string {
    $exp     = $expTimestamp ?? (time() + BOLETO_EXPIRY_DAYS_DEFAULT * 86400);
    $payload = _boleto_b64url_encode('confirma:' . $id . '|' . $exp);
    $sig     = hash_hmac('sha256', $payload, _boleto_shared_secret());
    return $payload . '.' . $sig;
}

/** Verifica token de confirmação e retorna ['id' => int, 'exp' => int] ou false. */
function confirmacao_verificar_token(string $token): array|false {
    $dot = strrpos($token, '.');
    if ($dot === false) return false;

    $payload  = substr($token, 0, $dot);
    $sig      = substr($token, $dot + 1);
    $expected = hash_hmac('sha256', $payload, _boleto_shared_secret());
    if (!hash_equals($expected, $sig)) return false;

    $decoded = _boleto_b64url_decode($payload);
    if (strpos($decoded, 'confirma:') !== 0) return false;
    $decoded = substr($decoded, strlen('confirma:'));

    $pipe = strrpos($decoded, '|');
    if ($pipe === false) return false;

    $id  = (int)substr($decoded, 0, $pipe);
    $exp = (int)substr($decoded, $pipe + 1);
    if ($id <= 0) return false;

    return ['id' => $id, 'exp' => $exp];
}

/** Gera a URL pública de confirmação de recebimento para um contrato. */
function confirmacao_gerar_link(int $id, ?int $expTimestamp = null): string {
    if ($id <= 0) return '';
    $token = confirmacao_gerar_token($id, $expTimestamp);

    $local = __DIR__ . '/../../config/database.local.php';
    $publicHost = '';
    if (is_file($local)) {
        $cfg = @include $local;
        if (is_array($cfg) && !empty($cfg['BOLETO_PUBLIC_HOST'])) {
            $publicHost = rtrim($cfg['BOLETO_PUBLIC_HOST'], '/');
        }
    }
    if ($publicHost !== '') {
        $base = $publicHost;
    } else {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = _boleto_base_url();
    }

    return $base . 'includes/api/contratos/confirmar_recebimento.php?token=' . $token;
}

/**
 * Token de validação de ENDEREÇO de e-mail (double opt-in) — mesmo esquema
 * HMAC, mas o payload é o próprio e-mail (não um id/arquivo). Ao clicar, o
 * endereço entra em email_confirmados e passa a receber os e-mails principais.
 */
function validacao_email_gerar_token(string $email, ?int $expTimestamp = null): string {
    $email   = strtolower(trim($email));
    if ($email === '') return '';
    $exp     = $expTimestamp ?? (time() + BOLETO_EXPIRY_DAYS_DEFAULT * 86400);
    $payload = _boleto_b64url_encode('validaemail:' . $email . '|' . $exp);
    $sig     = hash_hmac('sha256', $payload, _boleto_shared_secret());
    return $payload . '.' . $sig;
}

/** Verifica token de validação de e-mail e retorna ['email' => string, 'exp' => int] ou false. */
function validacao_email_verificar_token(string $token): array|false {
    $dot = strrpos($token, '.');
    if ($dot === false) return false;

    $payload  = substr($token, 0, $dot);
    $sig      = substr($token, $dot + 1);
    $expected = hash_hmac('sha256', $payload, _boleto_shared_secret());
    if (!hash_equals($expected, $sig)) return false;

    $decoded = _boleto_b64url_decode($payload);
    if (strpos($decoded, 'validaemail:') !== 0) return false;
    $decoded = substr($decoded, strlen('validaemail:'));

    $pipe = strrpos($decoded, '|');
    if ($pipe === false) return false;

    $email = strtolower(trim(substr($decoded, 0, $pipe)));
    $exp   = (int)substr($decoded, $pipe + 1);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

    return ['email' => $email, 'exp' => $exp];
}

/** Gera a URL pública de validação de e-mail para um endereço. */
function validacao_email_gerar_link(string $email, ?int $expTimestamp = null): string {
    $token = validacao_email_gerar_token($email, $expTimestamp);
    if ($token === '') return '';

    $local = __DIR__ . '/../../config/database.local.php';
    $publicHost = '';
    if (is_file($local)) {
        $cfg = @include $local;
        if (is_array($cfg) && !empty($cfg['BOLETO_PUBLIC_HOST'])) {
            $publicHost = rtrim($cfg['BOLETO_PUBLIC_HOST'], '/');
        }
    }
    if ($publicHost !== '') {
        $base = $publicHost;
    } else {
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = _boleto_base_url();
    }

    return $base . 'includes/api/contratos/confirmar_email.php?token=' . $token;
}

/**
 * Converte string de data (YYYY-MM-DD ou DD/MM/YYYY) para timestamp no fim do dia.
 */
function boleto_parse_date(string $date): ?int {
    $date = trim($date);
    if ($date === '') return null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
        $ts = mktime(23, 59, 59, (int)$m[2], (int)$m[3], (int)$m[1]);
    } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $m)) {
        $ts = mktime(23, 59, 59, (int)$m[2], (int)$m[1], (int)$m[3]);
    } else {
        return null;
    }
    return ($ts && $ts > 0) ? $ts : null;
}
