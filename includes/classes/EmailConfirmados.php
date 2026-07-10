<?php
/**
 * EmailConfirmados — gestão do double opt-in por endereço de e-mail.
 *
 * - jaConfirmado(): o endereço já validou o e-mail alguma vez?
 * - registrar():    grava a confirmação (idempotente por e-mail).
 *
 * A confirmação vale para o ENDEREÇO, não para o contrato — reaproveitada
 * por qualquer registro que use o mesmo e-mail. Ver migração
 * 20260706_0002_email_confirmados.sql.
 */
class EmailConfirmados
{
    public static function jaConfirmado(PDO $conn, string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;
        $st = $conn->prepare('SELECT 1 FROM email_confirmados WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        return (bool)$st->fetchColumn();
    }

    /** Registra a confirmação (não duplica — UNIQUE por e-mail). */
    public static function registrar(PDO $conn, string $email, ?string $canal = null, ?string $origem = null): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;
        $st = $conn->prepare(
            'INSERT INTO email_confirmados (email, confirmado_em, canal, ip, origem)
             VALUES (?, NOW(), ?, ?, ?)
             ON DUPLICATE KEY UPDATE confirmado_em = confirmado_em'
        );
        return $st->execute([$email, $canal, $_SERVER['REMOTE_ADDR'] ?? null, $origem]);
    }
}
