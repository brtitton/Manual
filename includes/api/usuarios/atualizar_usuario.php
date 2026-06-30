<?php
require_once __DIR__ . '/../../security.php';
security_require_login_json();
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

$isAdmin = security_is_admin();

// Incluir conexão com banco de dados
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? null);

// Validar campos obrigatórios
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$email_particular = trim($_POST['email_particular'] ?? '');
$usuario = trim($_POST['usuario'] ?? '');
$cpf = only_digits(trim($_POST['cpf'] ?? ''));
$nivel = trim($_POST['nivel'] ?? 'usuário');
$grupo = trim($_POST['grupo'] ?? '');
$matricula = trim($_POST['matricula'] ?? '');
$cargo = trim($_POST['cargo'] ?? '');
$setor = trim($_POST['setor'] ?? '');
$telefone = only_digits(trim($_POST['telefone'] ?? ''));
$concorda_email_particular = strtolower(trim($_POST['concorda_email_particular'] ?? 'nao'));
$concorda_tel_particular = strtolower(trim($_POST['concorda_tel_particular'] ?? 'nao'));
$senha = $_POST['senha'] ?? '';

if (!$id || empty($nome) || empty($email) || ($isAdmin && (empty($usuario) || empty($nivel)))) {
    echo json_encode(['success' => false, 'message' => 'Preencha todos os campos obrigatórios'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$isAdmin && $id !== (int)($_SESSION['user_id'] ?? 0)) {
    echo json_encode(['success' => false, 'message' => 'Você só pode alterar o próprio usuário'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'E-mail inválido'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar email particular quando informado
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


// Normalizar nível (converter de label para valor do ENUM)
$nivel = strtolower($nivel);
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

if (!isset($mapeamento_niveis[$nivel])) {
    echo json_encode(['success' => false, 'message' => 'Nível inválido. Use: admin, técnico ou usuário'], JSON_UNESCAPED_UNICODE);
    exit;
}

$nivel = $mapeamento_niveis[$nivel];

// Normalizar consentimentos para o formato do ENUM
$concorda_email_particular = strtolower($concorda_email_particular);
$concorda_tel_particular = strtolower($concorda_tel_particular);

$mapa_consentimento_email = ['sim' => 'SIM', 'nao' => 'NAO', 's' => 'SIM', 'n' => 'NAO'];
$mapa_consentimento_tel = ['sim' => 'Sim', 'nao' => 'Nao', 's' => 'Sim', 'n' => 'Nao'];

$concorda_email_particular = $mapa_consentimento_email[$concorda_email_particular] ?? 'NAO';
$concorda_tel_particular = $mapa_consentimento_tel[$concorda_tel_particular] ?? 'Nao';

try {
    $db = new Database();
    $conn = $db->getConnection();

    if (!$isAdmin) {
        $stmtAtual = $conn->prepare("SELECT usuario, nivel, grupo, matricula FROM usuarios WHERE id = ? LIMIT 1");
        $stmtAtual->execute([$id]);
        $usuarioAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

        if (!$usuarioAtual) {
            echo json_encode(['success' => false, 'message' => 'Usuário não encontrado'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $usuario = $usuarioAtual['usuario'];
        $nivel = $usuarioAtual['nivel'];
        $grupo = $usuarioAtual['grupo'];
		$matricula = $usuarioAtual['matricula'];
    }

    // Verificar se usuário já existe (exceto o próprio)
    $checkStmt = $conn->prepare("SELECT id FROM usuarios WHERE (usuario = ? OR email = ?) AND id != ?");
    $checkStmt->execute([$usuario, $email, $id]);

    if ($checkStmt->rowCount() > 0) {
        echo json_encode(['success' => false, 'message' => 'Usuário ou e-mail já cadastrado para outro usuário'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Se senha foi fornecida, atualizar com nova senha
    if (!empty($senha)) {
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

        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("
            UPDATE usuarios
            SET
				nome = ?,
				email = ?,
				email_particular = ?,
				usuario = ?,
				cpf = ?,
				nivel = ?,
				cargo = ?,
				grupo = ?,
				matricula = ?,
				setor = ?,
				telefone = ?,
                concorda_email_particular = ?,
                concorda_tel_particular = ?,
				senha = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $nome,
            $email,
            $email_particular,
            $usuario,
            $cpf,
            $nivel,
            $cargo,
            $grupo,
			$matricula,
            $setor,
            $telefone,
            $concorda_email_particular,
            $concorda_tel_particular,
            $senhaHash,
            $id
        ]);

    } else {
        // Atualizar sem alterar senha
        $stmt = $conn->prepare("
            UPDATE usuarios
            SET
				nome = ?,
				email = ?,
				email_particular = ?,
				usuario = ?,
				cpf = ?,
				nivel = ?,
				cargo = ?,
				grupo = ?,
				matricula = ?,
				setor = ?,
				telefone = ?,
                concorda_email_particular = ?,
                concorda_tel_particular = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $nome,
            $email,
            $email_particular,
            $usuario,
            $cpf,
            $nivel,
            $cargo,
            $grupo,
			$matricula,
            $setor,
            $telefone,
            $concorda_email_particular,
            $concorda_tel_particular,
            $id
        ]);
    }

    audit_log($conn, 'user_update', 'user', $id, 'Usuário atualizado: ' . $nome, ['usuario' => $usuario, 'email' => $email, 'nivel' => $nivel, 'alterou_senha' => !empty($senha)]);
    echo json_encode(['success' => true, 'message' => 'Usuário atualizado com sucesso'], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    error_log("[atualizar_usuario.php] Erro ao atualizar usuário: " . $e->getMessage());
    // DEBUG TEMPORÁRIO - Mostrar erro real
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno ao atualizar usuário.',
        'debug_error' => $e->getMessage(),
        'debug_code' => $e->getCode()
    ], JSON_UNESCAPED_UNICODE);
}
?>
