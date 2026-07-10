<?php
/**
 * validar_vinculos.php — Check de integridade dos registros de Contratos
 * Importados (whatsapp_contratos) contra os arquivos reais em
 * includes/docs/contratos_anexos/.
 *
 * Retorna a contagem de 3 grupos de pendência, com amostra:
 *   sem_cpf          : registro sem CPF preenchido
 *   sem_boleto       : registro com CPF, mas sem arquivo_pdf vinculado
 *   vinculo_quebrado : arquivo_pdf preenchido, mas o arquivo não existe no disco
 *
 * Só leitura — não altera nada. Usado pelo painel para diagnóstico e para
 * habilitar a exportação por grupo (ver exportar_contratos.php modo=*).
 */
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../classes/Permissions.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');

security_require_login_redirect('../../../Index.php');
if (!Permissions::isAdmin()) {
    http_response_code(403);
    exit(json_encode(['success' => false, 'message' => 'Acesso negado.']));
}

$db  = new Database();
$pdo = $db->getConnection();
if (!$pdo) {
    exit(json_encode(['success' => false, 'message' => 'Falha na conexão.']));
}

$anexosDir = realpath(__DIR__ . '/../../docs/contratos_anexos');

$total = (int)$pdo->query("SELECT COUNT(*) FROM whatsapp_contratos")->fetchColumn();

// Grupo 1 — sem CPF
$semCpf = (int)$pdo->query(
    "SELECT COUNT(*) FROM whatsapp_contratos WHERE cpf IS NULL OR TRIM(cpf) = ''"
)->fetchColumn();

// Grupo 2 — com CPF mas sem boleto vinculado
$semBoleto = (int)$pdo->query(
    "SELECT COUNT(*) FROM whatsapp_contratos
     WHERE cpf IS NOT NULL AND TRIM(cpf) <> ''
       AND (arquivo_pdf IS NULL OR TRIM(arquivo_pdf) = '')"
)->fetchColumn();

// Grupo 3 — arquivo_pdf preenchido mas arquivo ausente no disco.
// Feito em PHP porque depende do filesystem (não dá pra resolver em SQL).
$vinculoQuebrado = 0;
$amostraQuebrado = [];
$stmt = $pdo->query(
    "SELECT id, nome_titular, cpf, arquivo_pdf FROM whatsapp_contratos
     WHERE arquivo_pdf IS NOT NULL AND TRIM(arquivo_pdf) <> ''"
);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $basename = basename(str_replace('\\', '/', $row['arquivo_pdf']));
    $existe   = $anexosDir && is_file($anexosDir . DIRECTORY_SEPARATOR . $basename);
    if (!$existe) {
        $vinculoQuebrado++;
        if (count($amostraQuebrado) < 20) {
            $amostraQuebrado[] = [
                'id'          => (int)$row['id'],
                'nome'        => $row['nome_titular'],
                'cpf'         => $row['cpf'],
                'arquivo_pdf' => $row['arquivo_pdf'],
            ];
        }
    }
}

// Amostras dos grupos 1 e 2 (para o painel mostrar exemplos)
$amostra = function (string $where) use ($pdo): array {
    $st = $pdo->query(
        "SELECT id, nome_titular, cpf, numero_contrato FROM whatsapp_contratos WHERE $where ORDER BY id LIMIT 20"
    );
    return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
};

echo json_encode([
    'success' => true,
    'total'   => $total,
    'grupos'  => [
        'sem_cpf' => [
            'total'   => $semCpf,
            'amostra' => $amostra("cpf IS NULL OR TRIM(cpf) = ''"),
        ],
        'sem_boleto' => [
            'total'   => $semBoleto,
            'amostra' => $amostra("cpf IS NOT NULL AND TRIM(cpf) <> '' AND (arquivo_pdf IS NULL OR TRIM(arquivo_pdf) = '')"),
        ],
        'vinculo_quebrado' => [
            'total'   => $vinculoQuebrado,
            'amostra' => $amostraQuebrado,
        ],
    ],
    'anexos_dir_ok' => (bool)$anexosDir,
], JSON_UNESCAPED_UNICODE);
