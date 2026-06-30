<?php
/**
 * N8nClient — dispara webhooks no n8n via cURL.
 * Compatível PHP 5.6+.
 *
 * Configurações lidas de AppSettings (banco) ou fallback de n8n_config.php.
 */
class N8nClient
{
    /** Tipos de webhook disponíveis */
    const TYPE_USER_CREATE   = 'user_create';
    const TYPE_GROUP_ACCESS  = 'group_access';
    const TYPE_EMAIL_CREATE  = 'email_create';
    const TYPE_VPN           = 'vpn';

    /** @var string Base URL do n8n */
    private $baseUrl;

    /** @var string|null API Token */
    private $apiToken;

    /** @var array  Mapa tipo → path do webhook */
    private $webhooks;

    /** @var int Timeout em segundos */
    private $timeout;

    /**
     * @param string      $baseUrl   http://n8n.server:5678
     * @param string|null $apiToken  Bearer token (opcional)
     * @param array       $webhooks  [TYPE_* => '/webhook/path', ...]
     * @param int         $timeout   Segundos para timeout cURL
     */
    public function __construct($baseUrl, $apiToken = null, array $webhooks = array(), $timeout = 10)
    {
        $this->baseUrl  = rtrim((string)$baseUrl, '/');
        $this->apiToken = $apiToken ? (string)$apiToken : null;
        $this->webhooks = $webhooks;
        $this->timeout  = (int)$timeout;
    }

    /**
     * Cria instância a partir das AppSettings (banco).
     * Requer que AppSettings e Database já estejam carregados.
     */
    public static function fromSettings(PDO $conn)
    {
        $cfg = AppSettings::getMany($conn, array(
            'n8n_base_url',
            'n8n_api_token',
            'n8n_webhook_user_create',
            'n8n_webhook_group_access',
            'n8n_webhook_email',
            'n8n_webhook_vpn',
        ), array(
            'n8n_base_url' => 'http://localhost:5678',
        ));

        $webhooks = array(
            self::TYPE_USER_CREATE  => $cfg['n8n_webhook_user_create'] ?? '',
            self::TYPE_GROUP_ACCESS => $cfg['n8n_webhook_group_access'] ?? '',
            self::TYPE_EMAIL_CREATE => $cfg['n8n_webhook_email'] ?? '',
            self::TYPE_VPN          => $cfg['n8n_webhook_vpn'] ?? '',
        );

        return new self(
            $cfg['n8n_base_url'],
            $cfg['n8n_api_token'] ?? null,
            $webhooks
        );
    }

    /**
     * Dispara um webhook.
     *
     * @param string $type    Constante TYPE_*
     * @param array  $payload Dados a enviar como JSON
     * @return array ['success' => bool, 'status' => int, 'body' => string, 'message' => string]
     */
    public function dispatch($type, array $payload = array())
    {
        if (!isset($this->webhooks[$type]) || empty($this->webhooks[$type])) {
            return array(
                'success' => false,
                'status'  => 0,
                'body'    => '',
                'message' => "Webhook '$type' não configurado.",
            );
        }

        $path = $this->webhooks[$type];
        // Suporta path absoluto ou relativo
        $url = (strpos($path, 'http') === 0) ? $path : $this->baseUrl . '/' . ltrim($path, '/');

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $headers = array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($json),
        );
        if ($this->apiToken) {
            $headers[] = 'Authorization: Bearer ' . $this->apiToken;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);
        curl_close($ch);

        $success = ($status >= 200 && $status < 300) && $body !== false;

        if (!$success) {
            error_log("[N8nClient] dispatch($type) → HTTP $status | cURL error: $error");
        }

        return array(
            'success' => $success,
            'status'  => $status,
            'body'    => (string)$body,
            'message' => $success ? 'Webhook disparado com sucesso.' : "Erro HTTP $status. $error",
        );
    }

    /**
     * Testa a conectividade com o n8n (GET na raiz).
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function ping()
    {
        $url = $this->baseUrl . '/healthz';
        $ch  = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error  = curl_error($ch);
        curl_close($ch);

        if ($status >= 200 && $status < 400) {
            return array('success' => true, 'message' => "n8n respondeu HTTP $status.");
        }
        return array('success' => false, 'message' => $error ?: "n8n respondeu HTTP $status.");
    }

    // ---- Helpers de alto nível ----

    /** Fluxo: criar usuário novo no sistema */
    public function criarUsuario(array $dados)
    {
        return $this->dispatch(self::TYPE_USER_CREATE, $dados);
    }

    /** Fluxo: liberar acesso a grupo/AD */
    public function liberarGrupo(array $dados)
    {
        return $this->dispatch(self::TYPE_GROUP_ACCESS, $dados);
    }

    /** Fluxo: criar e-mail corporativo */
    public function criarEmail(array $dados)
    {
        return $this->dispatch(self::TYPE_EMAIL_CREATE, $dados);
    }

    /** Fluxo: liberar VPN */
    public function liberarVpn(array $dados)
    {
        return $this->dispatch(self::TYPE_VPN, $dados);
    }
}
