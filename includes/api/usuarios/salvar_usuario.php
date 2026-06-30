<?php
require_once __DIR__ . '/../../security.php';
security_require_manage_users_json();
header('Content-Type: application/json; charset=utf-8');

function only_digits(string $value): string {
    return preg_replace('/\D+/', '', $value) ?? '';
}

function cpf_valido(string $cpf): bool {
    $cpf = only_digits($cpf);

    // Aceitar 00000000000 como válido (CPF genérico/placeholder)
    if ($cpf === '00000000000') {
        return true;
    }

    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }

    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int)$cpf[$i] * (($t + 1) - $i);
        }

        $digito = ((10 * $soma) % 11) % 10;
        if ((int)$cpf[$t] !== $digito) {
            return false;
        }
    }

    return true;
}

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? null);

// Validar campos obrigatórios
$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$email_particular = trim($_POST['email_particular'] ?? '');
$usuario = trim($_POST['usuario'] ?? '');
$cpf = only_digits(trim($_POST['cpf'] ?? ''));
$senha = $_POST['senha'] ?? '';
$nivel = trim($_POST['nivel'] ?? 'usuário');
$grupo = trim($_POST['grupo'] ?? '');
$matricula = trim($_POST['matricula'] ?? '');
$cargo = trim($_POST['cargo'] ?? '');
$setor = trim($_POST['setor'] ?? '');
$telefone = only_digits(trim($_POST['telefone'] ?? ''));
$concorda_email_particular = strtolower(trim($_POST['concorda_email_particular'] ?? 'nao'));
$concorda_tel_particular = strtolower(trim($_POST['concorda_tel_particular'] ?? 'nao'));

if (empty($nome) || empty($email) || empty($usuario) || empty($senha) || empty($nivel)) {
    $campos = [];
    if (empty($nome)) $campos[] = 'nome';
    if (empty($email)) $campos[] = 'email';
    if (empty($usuario)) $campos[] = 'usuario';
    if (empty($senha)) $campos[] = 'senha';
    if (empty($nivel)) $campos[] = 'nivel';

    echo json_encode(['success' => false, 'message' => 'Preencha todos os campos obrigatórios'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar política de senha
$passwordPolicy = security_password_policy($senha, [
    'login' => $usuario,
    'email' => $email,
    'name' => $nome,
]);
if (!$passwordPolicy['valid']) {
    echo json_encode(['success' => false, 'message' => $passwordPolicy['message']], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'E-mail inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($email_particular !== '' && !filter_var($email_particular, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'E-mail pessoal inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($cpf !== '' && !cpf_valido($cpf)) {
    echo json_encode(['success' => false, 'message' => 'CPF inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($telefone !== '' && (strlen($telefone) < 10 || strlen($telefone) > 11)) {
    echo json_encode(['success' => false, 'message' => 'Telefone inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar matrícula (apenas 4 dígitos numéricos)
if ($matricula !== '' && !preg_match('/^\d{1,4}$/', $matricula)) {
    echo json_encode(['success' => false, 'message' => 'Matrícula deve ter apenas 4 dígitos numéricos'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Normalizar nível para os valores reais do ENUM no banco.
$nivelNormalizado = strtolower($nivel);
$mapeamento_niveis = [
    'admin' => 'admin',
    'administrador' => 'admin',
    'tecnico' => 'tecnico',
    'técnico' => 'tecnico',
    'usuario' => 'usuario',
    'usuário' => 'usuario',
    'dev' => 'dev',
    'desenvolvedor' => 'dev',
    'developer' => 'dev'
];

if (!isset($mapeamento_niveis[$nivelNormalizado])) {
    echo json_encode(['success' => false, 'message' => 'Nível inválido. Use: admin, técnico ou usuário'], JSON_UNESCAPED_UNICODE);
    exit;
}

$nivel = $mapeamento_niveis[$nivelNormalizado];

// Normalizar consentimentos para os valores reais dos ENUMs no banco.
$mapa_consentimento_email = ['sim' => 'SIM', 'nao' => 'NAO', 's' => 'SIM', 'n' => 'NAO'];
$mapa_consentimento_tel = ['sim' => 'Sim', 'nao' => 'Nao', 's' => 'Sim', 'n' => 'Nao'];

$concorda_email_particular = $mapa_consentimento_email[$concorda_email_particular] ?? 'NAO';
$concorda_tel_particular = $mapa_consentimento_tel[$concorda_tel_particular] ?? 'Nao';

try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../audit.php';
    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Erro de conexão com banco de dados'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Verificar se usuário já existe
    $checkStmt = $conn->prepare("SELECT id FROM usuarios WHERE usuario = ? OR email = ?");
    $checkStmt->execute([$usuario, $email]);

    if ($checkStmt->rowCount() > 0) {
        echo json_encode(['success' => false, 'message' => 'Usuário ou e-mail já cadastrado'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Hash da senha
    $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

    // Inserir usuário
    $stmt = $conn->prepare("
        INSERT INTO usuarios
        (
            nome, email, email_particular, concorda_email_particular,
            usuario, cpf, senha, nivel, grupo, matricula, cargo, setor, telefone,
            concorda_tel_particular, data_cadastro, ativo
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 1)
    ");

    $resultado = $stmt->execute([
        $nome,
        $email,
        $email_particular,
        $concorda_email_particular,
        $usuario,
        $cpf,
        $senhaHash,
        $nivel,
        $grupo,
		$matricula,
        $cargo,
        $setor,
        $telefone,
        $concorda_tel_particular
    ]);

    if ($resultado) {
        $novoId = $conn->lastInsertId();
        audit_log($conn, 'user_create', 'user', $novoId, 'Usuário cadastrado: ' . $nome, ['usuario' => $usuario, 'email' => $email, 'nivel' => $nivel]);
        echo json_encode([
            'success' => true,
            'message' => 'Usuário cadastrado com sucesso',
            'id' => $novoId
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro ao cadastrar usuário'], JSON_UNESCAPED_UNICODE);
    }

} catch (PDOException $e) {
    error_log("[salvar_usuario.php] ERRO PDO: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro no banco de dados.'], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("[salvar_usuario.php] ERRO GERAL: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno ao processar a requisição.'], JSON_UNESCAPED_UNICODE);
}
?>
