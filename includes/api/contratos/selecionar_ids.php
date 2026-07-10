<?php
/**
 * selecionar_ids.php — Seleção avançada de contratos por critério.
 * Retorna os IDs de whatsapp_contratos que atendem ao critério informado,
 * varrendo TODA a base (não apenas a página exibida). Usado pela toolbar
 * "Seleção avançada" para marcar/desmarcar registros em lote.
 *
 * POST JSON: { csrf_token, criterio, ... }
 *   criterio = 'contrato_prefixo' : { op:'starts'|'not_starts', prefixos:"000.,001." }
 *   criterio = 'comprimento'      : { campo, op:'eq'|'ne'|'gt'|'lt', valor:int }
 *   criterio = 'texto'            : { campo, cond, valor }
 *   criterio = 'vazio'            : { qual:'email'|'whatsapp'|'pdf' }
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

$body = json_decode(file_get_contents('php://input'), true) ?? [];
security_require_csrf_json($body['csrf_token'] ?? '');

// Colunas permitidas para filtro (whitelist — evita SQL injection no nome da coluna)
const CAMPOS_PERMITIDOS = [
    'protocolo', 'numero_contrato', 'cpf', 'autorizacao', 'meio_envio', 'nome_titular',
    'whatsapp', 'telefone', 'telefone_1', 'telefone_2', 'telefone_3', 'email', 'email_2',
    'arquivo_pdf', 'link_exp_date', 'status_email', 'data_envio_email', 'observacao',
];

$criterio = trim($body['criterio'] ?? '');
$where    = '';
$params   = [];

switch ($criterio) {

    case 'contrato_prefixo': {
        $op        = ($body['op'] ?? 'starts') === 'not_starts' ? 'not_starts' : 'starts';
        $prefixos  = array_filter(array_map('trim', explode(',', (string)($body['prefixos'] ?? ''))), 'strlen');
        if (empty($prefixos)) {
            exit(json_encode(['success' => false, 'message' => 'Informe ao menos um prefixo.']));
        }
        $likes = [];
        foreach ($prefixos as $p) {
            $likes[]  = 'numero_contrato LIKE ?';
            $params[] = $p . '%';
        }
        $expr  = '(' . implode(' OR ', $likes) . ')';
        $where = $op === 'not_starts' ? "NOT $expr" : $expr;
        break;
    }

    case 'comprimento': {
        $campo = in_array($body['campo'] ?? '', CAMPOS_PERMITIDOS, true) ? $body['campo'] : 'nome_titular';
        $map   = ['eq' => '=', 'ne' => '<>', 'gt' => '>', 'lt' => '<'];
        $sqlOp = $map[$body['op'] ?? ''] ?? null;
        $valor = (int)($body['valor'] ?? -1);
        if ($sqlOp === null || $valor < 0) {
            exit(json_encode(['success' => false, 'message' => 'Operador ou valor inválido.']));
        }
        $where    = "CHAR_LENGTH(TRIM(COALESCE($campo,''))) $sqlOp ?";
        $params[] = $valor;
        break;
    }

    case 'texto': {
        $campo = in_array($body['campo'] ?? '', CAMPOS_PERMITIDOS, true) ? $body['campo'] : null;
        $cond  = trim($body['cond'] ?? '');
        $valor = (string)($body['valor'] ?? '');
        if ($campo === null) {
            exit(json_encode(['success' => false, 'message' => 'Campo inválido.']));
        }
        $comValor = ['contains', 'not_contains', 'equals', 'diff', 'starts', 'not_starts', 'ends', 'not_ends'];
        if (in_array($cond, $comValor, true) && $valor === '') {
            exit(json_encode(['success' => false, 'message' => 'Informe o valor.']));
        }
        switch ($cond) {
            case 'contains':     $where = "$campo LIKE ?";      $params[] = '%' . $valor . '%'; break;
            case 'not_contains': $where = "$campo NOT LIKE ?";  $params[] = '%' . $valor . '%'; break;
            case 'starts':       $where = "$campo LIKE ?";      $params[] = $valor . '%';       break;
            case 'not_starts':   $where = "$campo NOT LIKE ?";  $params[] = $valor . '%';       break;
            case 'ends':         $where = "$campo LIKE ?";      $params[] = '%' . $valor;       break;
            case 'not_ends':     $where = "$campo NOT LIKE ?";  $params[] = '%' . $valor;       break;
            case 'equals':       $where = "$campo = ?";         $params[] = $valor;             break;
            case 'diff':         $where = "$campo <> ?";        $params[] = $valor;             break;
            case 'empty':        $where = "($campo IS NULL OR TRIM($campo) = '')";              break;
            case 'filled':       $where = "($campo IS NOT NULL AND TRIM($campo) <> '')";        break;
            default:
                exit(json_encode(['success' => false, 'message' => 'Condição inválida.']));
        }
        break;
    }

    case 'vazio': {
        switch ($body['qual'] ?? '') {
            case 'email':
                $where = "(email IS NULL OR TRIM(email) = '') AND (email_2 IS NULL OR TRIM(email_2) = '')"; break;
            case 'whatsapp':
                $where = "(whatsapp IS NULL OR TRIM(whatsapp) = '')"; break;
            case 'pdf':
                $where = "(arquivo_pdf IS NULL OR TRIM(arquivo_pdf) = '')"; break;
            default:
                exit(json_encode(['success' => false, 'message' => 'Opção inválida.']));
        }
        break;
    }

    default:
        exit(json_encode(['success' => false, 'message' => 'Critério não reconhecido.']));
}

// Retido (já enviado nesta janela, boleto ainda válido) nunca entra em uma
// seleção em massa para envio — mesma regra do checkbox individual na grid.
$where .= " AND (retido_ate IS NULL OR retido_ate < CURDATE())";

try {
    $db   = new Database();
    $pdo  = $db->getConnection();
    $stmt = $pdo->prepare("SELECT id FROM whatsapp_contratos WHERE $where ORDER BY id ASC");
    $stmt->execute($params);
    $ids  = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
} catch (Throwable $e) {
    http_response_code(500);
    exit(json_encode(['success' => false, 'message' => 'Erro ao consultar registros.']));
}

echo json_encode(['success' => true, 'ids' => $ids, 'count' => count($ids)]);
