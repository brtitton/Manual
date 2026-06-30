<?php
declare(strict_types=1);

/**
 * Teste completo do fluxo de timeout de sessao.
 * 
 * 1. Cria um usuario de teste
 * 2. Faz login via curl
 * 3. Forca timeout manipulando o arquivo de sessao
 * 4. Acessa home.php e verifica o redirect para login com cache-bust
 * 5. Faz login novamente pela URL com cache-bust
 * 6. Remove o usuario de teste
 *
 * Execute com PHP 8.1+:
 *   php database/migrations/tests/test_session_timeout_full.php
 */

require_once __DIR__ . '/../../../includes/config/database.php';
require_once __DIR__ . '/../../../includes/classes/Auth.php';

const BASE_URL = 'http://localhost/glpi';
const TEST_USERNAME = 'teste_timeout_20260617';
const TEST_PASSWORD = 'Teste@12345';
const TEST_NAME = 'Usuario Teste Timeout';

function logStep(string $msg): void
{
    echo "[TESTE] $msg\n";
}

function createTestUser(PDO $conn): void
{
    $stmt = $conn->prepare("SELECT id FROM usuarios WHERE usuario = ? LIMIT 1");
    $stmt->execute([TEST_USERNAME]);
    if ($stmt->fetch()) {
        logStep("Usuario de teste ja existe.");
        return;
    }

    $hash = password_hash(TEST_PASSWORD, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("
        INSERT INTO usuarios (nome, usuario, senha, email, nivel, ativo, grupo, data_cadastro)
        VALUES (?, ?, ?, ?, 'usuario', 1, 'N/D', NOW())
    ");
    $stmt->execute([TEST_NAME, TEST_USERNAME, $hash, 'teste@cohab.mg.gov.br']);
    logStep("Usuario de teste criado: " . TEST_USERNAME);
}

function deleteTestUser(PDO $conn): void
{
    $stmt = $conn->prepare("DELETE FROM usuarios WHERE usuario = ?");
    $stmt->execute([TEST_USERNAME]);
    logStep("Usuario de teste removido.");
}

function getCsrfToken(string $cookieFile): string
{
    $ch = curl_init(BASE_URL . '/Index.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    throw new RuntimeException('Nao foi possivel obter o CSRF token da pagina de login.');
}

function doLogin(string $username, string $password, string $cookieFile, string $loginUrl = BASE_URL . '/includes/api/auth/processar_login.php'): array
{
    $csrf = getCsrfToken($cookieFile);
    logStep("CSRF token obtido: $csrf");

    $ch = curl_init($loginUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'username' => $username,
            'password' => $password,
            'csrf_token' => $csrf,
            'cache_bust' => time(),
        ]),
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADER => true,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Separa headers do body
    $parts = explode("\r\n\r\n", $response, 2);
    $body = $parts[1] ?? '';
    $data = json_decode($body, true) ?: [];

    return ['http_code' => $httpCode, 'body' => $data, 'raw' => $response];
}

function forceSessionTimeout(string $cookieFile): void
{
    // Le o cookie de sessao do arquivo
    $cookieContent = file_get_contents($cookieFile);
    if (!preg_match('/PHPSESSID\s+(\S+)/', $cookieContent, $m)) {
        throw new RuntimeException('Cookie de sessao nao encontrado.');
    }
    $sessionId = $m[1];
    $sessionFile = session_save_path() . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
    if (!is_file($sessionFile)) {
        throw new RuntimeException('Arquivo de sessao nao encontrado: ' . $sessionFile);
    }

    $data = file_get_contents($sessionFile);
    $data = preg_replace('/last_activity_at\|i:\d+;/', 'last_activity_at|i:' . (time() - 99999) . ';', $data);
    file_put_contents($sessionFile, $data);
    logStep("Sessao forcada para expirada (arquivo: $sessionFile)");
}

function accessProtectedPage(string $cookieFile): array
{
    $ch = curl_init(BASE_URL . '/home.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADER => true,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: '';
    curl_close($ch);

    return ['http_code' => $httpCode, 'redirect_url' => $redirectUrl, 'raw' => $response];
}

function fetchLoginPage(string $url, string $cookieFile): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['http_code' => $httpCode, 'html' => $html];
}

$cookieFile = sys_get_temp_dir() . '/glpi_test_timeout_' . getmypid() . '.txt';
$db = new Database();
$conn = $db->getConnection();
if (!$conn instanceof PDO) {
    throw new RuntimeException('Falha ao conectar ao banco.');
}

try {
    createTestUser($conn);

    logStep("Fazendo login inicial...");
    $loginResult = doLogin(TEST_USERNAME, TEST_PASSWORD, $cookieFile);
    if (empty($loginResult['body']['success'])) {
        throw new RuntimeException('Login inicial falhou: ' . json_encode($loginResult['body']));
    }
    logStep("Login inicial OK.");

    logStep("Forcando timeout da sessao...");
    forceSessionTimeout($cookieFile);

    logStep("Acessando home.php com sessao expirada...");
    $protected = accessProtectedPage($cookieFile);
    logStep("HTTP code: {$protected['http_code']}");
    logStep("Redirect URL: {$protected['redirect_url']}");

    if ($protected['http_code'] !== 302 && $protected['http_code'] !== 301) {
        throw new RuntimeException('home.php nao redirecionou. Resposta: ' . substr($protected['raw'], 0, 500));
    }

    $redirectUrl = $protected['redirect_url'];
    if (strpos($redirectUrl, '_t=') === false) {
        throw new RuntimeException('Redirect nao contem cache-bust (_t=). URL: ' . $redirectUrl);
    }
    logStep("OK: redirect possui cache-bust.");

    logStep("Carregando pagina de login pela URL com cache-bust...");
    $loginPage = fetchLoginPage($redirectUrl, $cookieFile);
    if ($loginPage['http_code'] !== 200) {
        throw new RuntimeException('Pagina de login retornou HTTP ' . $loginPage['http_code']);
    }
    if (strpos($loginPage['html'], 'id="loginForm"') === false) {
        throw new RuntimeException('Pagina de login nao contem o formulario esperado.');
    }
    logStep("OK: pagina de login carregou corretamente.");

    logStep("Fazendo login novamente (pagina ja carregada com cache-bust)...");
    $relogin = doLogin(TEST_USERNAME, TEST_PASSWORD, $cookieFile);
    if (empty($relogin['body']['success'])) {
        throw new RuntimeException('Login apos timeout falhou: ' . json_encode($relogin['body']));
    }
    logStep("OK: login apos timeout funcionou sem Ctrl+F5.");

} catch (Throwable $e) {
    echo "\n[ERRO] " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    if (is_file($cookieFile)) {
        unlink($cookieFile);
    }
    deleteTestUser($conn);
}

echo "\n=== Teste completo finalizado com sucesso ===\n";
