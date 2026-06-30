<?php
declare(strict_types=1);

interface WebhookHandlerInterface
{
    /**
     * Processa o payload recebido.
     *
     * @return array ['success'=>bool, 'status'=>'processed'|'duplicate'|'error', 'message'=>string, 'data'=>array]
     */
    public function handle(PDO $conn, array $payload, array $config): array;

    /**
     * Retorna o label legível do handler para exibição no painel.
     */
    public static function label(): string;
}
