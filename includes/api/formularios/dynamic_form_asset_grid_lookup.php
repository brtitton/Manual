<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';

security_require_asset_grid_lookup_json();

function asset_grid_table_exists(PDO $conn, string $table): bool
{
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute([':table_name' => $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function asset_grid_columns(PDO $conn, string $table): array
{
    $stmt = $conn->prepare("
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
    ");
    $stmt->execute([':table_name' => $table]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
}

function asset_grid_only_digits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function asset_grid_normalize_station(string $value): string
{
    $value = strtoupper(trim($value));
    $value = preg_replace('/[^A-Z0-9]/', '', $value) ?? '';

    if (preg_match('/^14\d{4}$/', $value)) {
        return 'G' . $value;
    }

    if (preg_match('/^\d{1,4}$/', $value)) {
        return 'G14' . str_pad($value, 4, '0', STR_PAD_LEFT);
    }

    return $value;
}

function asset_grid_validate_station(string $value): bool
{
    return preg_match('/^G14\d{4}$/', $value) === 1;
}

function asset_grid_search_users(PDO $conn, string $query): array
{
    if (mb_strlen($query, 'UTF-8') < 2) {
        return [];
    }

    $columns = asset_grid_columns($conn, 'usuarios');
    $selectMatricula = in_array('matricula', $columns, true) ? 'matricula' : "'' AS matricula";
    $selectSetor = in_array('setor', $columns, true) ? 'setor' : "'' AS setor";
    $like = '%' . $query . '%';

    $stmt = $conn->prepare("
        SELECT
            id,
            nome,
            usuario,
            email,
            $selectSetor,
            $selectMatricula
        FROM usuarios
        WHERE ativo = 1
          AND (
                nome LIKE :q_nome
             OR usuario LIKE :q_usuario
             OR email LIKE :q_email
          )
        ORDER BY nome ASC
        LIMIT 20
    ");
    $stmt->execute([
        ':q_nome' => $like,
        ':q_usuario' => $like,
        ':q_email' => $like,
    ]);

    return array_map(static function (array $row): array {
        return [
            'id' => (int)($row['id'] ?? 0),
            'nome' => (string)($row['nome'] ?? ''),
            'usuario_acesso' => (string)($row['usuario'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'setor' => (string)($row['setor'] ?? ''),
            'matricula' => (string)($row['matricula'] ?? ''),
        ];
    }, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

function asset_grid_search_asset(PDO $conn, string $query): array
{
    if (!asset_grid_table_exists($conn, 'asset_inventory')) {
        return [];
    }

    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $digits = asset_grid_only_digits($query);
    $like = '%' . $query . '%';
    $digitsLike = '%' . $digits . '%';

    $stmt = $conn->prepare("
        SELECT
            id,
            patrimonio,
            mac_address,
            descricao,
            tipo_equipamento
        FROM asset_inventory
        WHERE ativo = 1
          AND (
                patrimonio LIKE :q_patrimonio
             OR mac_address LIKE :q_mac
             OR descricao LIKE :q_descricao
             OR (:digits <> '' AND patrimonio LIKE :digits_like)
          )
        ORDER BY patrimonio ASC
        LIMIT 20
    ");
    $stmt->execute([
        ':q_patrimonio' => $like,
        ':q_mac' => $like,
        ':q_descricao' => $like,
        ':digits' => $digits,
        ':digits_like' => $digitsLike,
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function asset_grid_search_station(PDO $conn, string $query): array
{
    if (!asset_grid_table_exists($conn, 'network_points')) {
        return [];
    }

    $station = asset_grid_normalize_station($query);
    if ($station === '' || mb_strlen($station, 'UTF-8') < 3) {
        return [];
    }

    $like = '%' . $station . '%';
    $stmt = $conn->prepare("
        SELECT
            id,
            estacao,
            ponto_rede,
            descricao
        FROM network_points
        WHERE ativo = 1
          AND (
                estacao = :exact_station
             OR estacao LIKE :q_estacao
             OR ponto_rede LIKE :q_ponto_rede
          )
        ORDER BY CASE WHEN estacao = :order_station THEN 0 ELSE 1 END, estacao ASC
        LIMIT 20
    ");
    $stmt->execute([
        ':exact_station' => $station,
        ':order_station' => $station,
        ':q_estacao' => $like,
        ':q_ponto_rede' => $like,
    ]);

    return array_map(static function (array $row) use ($station): array {
        return [
            'id' => (int)($row['id'] ?? 0),
            'estacao' => (string)($row['estacao'] ?? ''),
            'ponto_rede' => (string)($row['ponto_rede'] ?? ''),
            'descricao' => (string)($row['descricao'] ?? ''),
            'match_exato' => strtoupper((string)($row['estacao'] ?? '')) === $station,
        ];
    }, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

try {
    $action = strtolower(trim((string)($_GET['action'] ?? $_GET['type'] ?? '')));
    $query = trim((string)($_GET['q'] ?? $_GET['term'] ?? ''));

    if (!in_array($action, ['user', 'usuario', 'asset', 'patrimonio', 'station', 'estacao'], true)) {
        security_json([
            'success' => false,
            'message' => 'Tipo de consulta inválido.',
        ], 400);
    }

    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        throw new RuntimeException('Falha ao conectar ao banco.');
    }

    if ($action === 'user' || $action === 'usuario') {
        $items = asset_grid_search_users($conn, $query);
    } elseif ($action === 'asset' || $action === 'patrimonio') {
        $items = asset_grid_search_asset($conn, $query);
    } else {
        $station = asset_grid_normalize_station($query);
        $items = asset_grid_search_station($conn, $station);
        security_json([
            'success' => true,
            'normalized_station' => $station,
            'station_format_valid' => $station === '' ? false : asset_grid_validate_station($station),
            'items' => $items,
        ]);
    }

    security_json([
        'success' => true,
        'items' => $items,
    ]);
} catch (Throwable $e) {
    error_log('Erro no lookup da grid de ativos: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao consultar dados da grid.',
    ], 500);
}
