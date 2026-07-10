<?php
/**
 * EmailValidator — valida e-mail em 2 níveis:
 *   1. Formato (filter_var FILTER_VALIDATE_EMAIL).
 *   2. Domínio realmente entregável — o domínio tem registro MX (ou A/AAAA
 *      como fallback, pois alguns domínios recebem e-mail sem MX explícito).
 *      Pega @gmial.com digitado errado, domínios inexistentes, etc.
 *
 * O resultado de DNS por domínio é cacheado em memória durante o request
 * (um lote de centenas de e-mails do mesmo provedor não repete a consulta).
 */
class EmailValidator
{
    /** @var array<string,bool> cache domínio => entregável */
    private static array $cacheDominio = [];

    /** Erros de digitação comuns nos provedores mais usados (BR). */
    private const TYPOS_COMUNS = [
        'gmial.com'    => 'gmail.com',
        'gmai.com'     => 'gmail.com',
        'gmail.co'     => 'gmail.com',
        'gnail.com'    => 'gmail.com',
        'hotmial.com'  => 'hotmail.com',
        'hotmai.com'   => 'hotmail.com',
        'hotmail.co'   => 'hotmail.com',
        'outlok.com'   => 'outlook.com',
        'outook.com'   => 'outlook.com',
        'yaho.com'     => 'yahoo.com',
        'yahho.com'    => 'yahoo.com',
        'bol.com'      => 'bol.com.br',
    ];

    /**
     * @return array{ok:bool, motivo:string} ok=true se formato + domínio válidos
     */
    public static function validar(string $email): array
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'motivo' => 'Formato de e-mail inválido.'];
        }

        $dominio = strtolower(substr(strrchr($email, '@'), 1));
        if ($dominio === '') {
            return ['ok' => false, 'motivo' => 'Domínio ausente.'];
        }

        // Erro de digitação de provedor conhecido — bloqueia com sugestão
        // (o domínio errado até pode ter MX, então o teste abaixo não pegaria).
        if (isset(self::TYPOS_COMUNS[$dominio])) {
            return ['ok' => false, 'motivo' => "Domínio \"$dominio\" parece erro de digitação. Você quis dizer \"" . self::TYPOS_COMUNS[$dominio] . "\"?"];
        }

        if (!self::dominioEntregavel($dominio)) {
            return ['ok' => false, 'motivo' => "Domínio \"$dominio\" não recebe e-mail (sem MX)."];
        }

        return ['ok' => true, 'motivo' => ''];
    }

    /** Só o teste de domínio (com cache). Público para reuso e testes. */
    public static function dominioEntregavel(string $dominio): bool
    {
        $dominio = rtrim(strtolower(trim($dominio)), '.');
        if ($dominio === '') return false;
        if (array_key_exists($dominio, self::$cacheDominio)) {
            return self::$cacheDominio[$dominio];
        }
        // checkdnsrr indisponível ou DNS fora do ar → não bloqueia (fail-open no
        // domínio, mas o formato já foi validado). Evita travar envio por DNS.
        if (!function_exists('checkdnsrr')) {
            return self::$cacheDominio[$dominio] = true;
        }
        $ok = @checkdnsrr($dominio, 'MX') || @checkdnsrr($dominio, 'A') || @checkdnsrr($dominio, 'AAAA');
        return self::$cacheDominio[$dominio] = $ok;
    }
}
