<?php
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../audit.php';

security_require_manage_system_settings_json();

function technical_catalogs_table_exists(PDO $conn, string $table): bool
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

function technical_catalogs_ensure_schema(PDO $conn): void
{
    $conn->exec("
        CREATE TABLE IF NOT EXISTS asset_inventory (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            patrimonio VARCHAR(60) COLLATE utf8mb4_general_ci NOT NULL,
            mac_address VARCHAR(40) COLLATE utf8mb4_general_ci NOT NULL,
            descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
            tipo_equipamento VARCHAR(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_asset_inventory_patrimonio (patrimonio),
            KEY idx_asset_inventory_mac (mac_address),
            KEY idx_asset_inventory_ativo (ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS network_points (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            estacao VARCHAR(20) COLLATE utf8mb4_general_ci NOT NULL,
            ponto_rede VARCHAR(80) COLLATE utf8mb4_general_ci NOT NULL,
            descricao VARCHAR(190) COLLATE utf8mb4_general_ci DEFAULT NULL,
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_network_points_estacao (estacao),
            KEY idx_network_points_ponto (ponto_rede),
            KEY idx_network_points_ativo (ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
}

function technical_catalogs_input(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
    }

    return $_POST ?: $_GET;
}

function technical_catalogs_norm_mac(string $value): string
{
    $raw = strtoupper(trim($value));
    $hex = preg_replace('/[^A-F0-9]/', '', $raw) ?? '';
    if (strlen($hex) === 12) {
        return implode(':', str_split($hex, 2));
    }
    return $raw;
}

function technical_catalogs_norm_station(string $value): string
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

function technical_catalogs_list(PDO $conn, string $table, string $search): array
{
    $search = trim($search);
    if ($table === 'assets') {
        $sql = "
            SELECT id, patrimonio, mac_address, descricao, tipo_equipamento, ativo, updated_at
            FROM asset_inventory
        ";
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = " WHERE patrimonio LIKE :q OR mac_address LIKE :q OR descricao LIKE :q OR tipo_equipamento LIKE :q";
            $params[':q'] = '%' . $search . '%';
        }
        $stmt = $conn->prepare($sql . $where . " ORDER BY ativo DESC, patrimonio ASC LIMIT 300");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $sql = "
        SELECT id, estacao, ponto_rede, descricao, ativo, updated_at
        FROM network_points
    ";
    $where = '';
    $params = [];
    if ($search !== '') {
        $station = technical_catalogs_norm_station($search);
        $where = " WHERE estacao LIKE :q OR ponto_rede LIKE :q OR descricao LIKE :q OR estacao = :station";
        $params[':q'] = '%' . $search . '%';
        $params[':station'] = $station;
    }
    $stmt = $conn->prepare($sql . $where . " ORDER BY ativo DESC, estacao ASC LIMIT 300");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function technical_catalogs_save_asset(PDO $conn, array $input): array
{
    $id = (int)($input['id'] ?? 0);
    $patrimonio = trim((string)($input['patrimonio'] ?? ''));
    $mac = technical_catalogs_norm_mac((string)($input['mac_address'] ?? ''));
    $descricao = trim((string)($input['descricao'] ?? ''));
    $tipo = trim((string)($input['tipo_equipamento'] ?? ''));
    $ativo = filter_var($input['ativo'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

    if ($patrimonio === '' || $mac === '') {
        security_json(['success' => false, 'message' => 'Informe patrimônio e MAC.'], 400);
    }

    if ($id > 0) {
        $stmt = $conn->prepare("
            UPDATE asset_inventory
            SET patrimonio = :patrimonio,
                mac_address = :mac_address,
                descricao = :descricao,
                tipo_equipamento = :tipo_equipamento,
                ativo = :ativo,
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $id,
            ':patrimonio' => $patrimonio,
            ':mac_address' => $mac,
            ':descricao' => $descricao,
            ':tipo_equipamento' => $tipo,
            ':ativo' => $ativo,
        ]);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO asset_inventory (patrimonio, mac_address, descricao, tipo_equipamento, ativo)
            VALUES (:patrimonio, :mac_address, :descricao, :tipo_equipamento, :ativo)
            ON DUPLICATE KEY UPDATE
                mac_address = VALUES(mac_address),
                descricao = VALUES(descricao),
                tipo_equipamento = VALUES(tipo_equipamento),
                ativo = VALUES(ativo),
                updated_at = NOW()
        ");
        $stmt->execute([
            ':patrimonio' => $patrimonio,
            ':mac_address' => $mac,
            ':descricao' => $descricao,
            ':tipo_equipamento' => $tipo,
            ':ativo' => $ativo,
        ]);
        $id = (int)$conn->lastInsertId();
    }

    audit_log($conn, 'technical_asset_save', 'asset_inventory', $id ?: null, 'Patrimônio técnico salvo.', [
        'patrimonio' => $patrimonio,
        'mac_address' => $mac,
    ]);

    return ['id' => $id, 'patrimonio' => $patrimonio, 'mac_address' => $mac];
}

function technical_catalogs_save_point(PDO $conn, array $input): array
{
    $id = (int)($input['id'] ?? 0);
    $estacao = technical_catalogs_norm_station((string)($input['estacao'] ?? ''));
    $ponto = trim((string)($input['ponto_rede'] ?? ''));
    $descricao = trim((string)($input['descricao'] ?? ''));
    $ativo = filter_var($input['ativo'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

    if (!preg_match('/^G14\d{4}$/', $estacao)) {
        security_json(['success' => false, 'message' => 'A estação deve seguir o padrão G14 seguido de quatro dígitos.'], 400);
    }
    if ($ponto === '') {
        security_json(['success' => false, 'message' => 'Informe o ponto de rede.'], 400);
    }

    if ($id > 0) {
        $stmt = $conn->prepare("
            UPDATE network_points
            SET estacao = :estacao,
                ponto_rede = :ponto_rede,
                descricao = :descricao,
                ativo = :ativo,
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $id,
            ':estacao' => $estacao,
            ':ponto_rede' => $ponto,
            ':descricao' => $descricao,
            ':ativo' => $ativo,
        ]);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO network_points (estacao, ponto_rede, descricao, ativo)
            VALUES (:estacao, :ponto_rede, :descricao, :ativo)
            ON DUPLICATE KEY UPDATE
                ponto_rede = VALUES(ponto_rede),
                descricao = VALUES(descricao),
                ativo = VALUES(ativo),
                updated_at = NOW()
        ");
        $stmt->execute([
            ':estacao' => $estacao,
            ':ponto_rede' => $ponto,
            ':descricao' => $descricao,
            ':ativo' => $ativo,
        ]);
        $id = (int)$conn->lastInsertId();
    }

    audit_log($conn, 'technical_point_save', 'network_points', $id ?: null, 'Ponto de rede técnico salvo.', [
        'estacao' => $estacao,
        'ponto_rede' => $ponto,
    ]);

    return ['id' => $id, 'estacao' => $estacao, 'ponto_rede' => $ponto];
}

function technical_catalogs_delete(PDO $conn, string $table, int $id): void
{
    if ($id <= 0) {
        security_json(['success' => false, 'message' => 'Registro inválido.'], 400);
    }

    $realTable = $table === 'assets' ? 'asset_inventory' : 'network_points';
    $stmt = $conn->prepare("UPDATE {$realTable} SET ativo = 0, updated_at = NOW() WHERE id = :id");
    $stmt->execute([':id' => $id]);
    audit_log($conn, 'technical_catalog_disable', $realTable, $id, 'Cadastro técnico desativado.');
}

function technical_catalogs_import_csv(PDO $conn, string $table): array
{
    if (empty($_FILES['arquivo']) || !is_array($_FILES['arquivo']) || empty($_FILES['arquivo']['tmp_name']) || !is_uploaded_file($_FILES['arquivo']['tmp_name'])) {
        security_json(['success' => false, 'message' => 'Selecione um arquivo CSV.'], 400);
    }

    $file = $_FILES['arquivo'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        security_json(['success' => false, 'message' => 'Falha no upload do CSV.'], 400);
    }

    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        security_json(['success' => false, 'message' => 'O CSV deve ter no máximo 2MB.'], 400);
    }

    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['csv', 'txt'], true)) {
        security_json(['success' => false, 'message' => 'Use arquivo .csv ou .txt.'], 400);
    }

    $detectedMime = 'application/octet-stream';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($file['tmp_name']) ?: $detectedMime;
    }
    $allowedMimes = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'];
    if (!in_array($detectedMime, $allowedMimes, true)) {
        security_json(['success' => false, 'message' => 'Conteúdo do CSV inválido.'], 400);
    }

    $handle = fopen($_FILES['arquivo']['tmp_name'], 'rb');
    if (!$handle) {
        security_json(['success' => false, 'message' => 'Não foi possível ler o CSV.'], 400);
    }

    $created = 0;
    $ignored = 0;
    $line = 0;

    $conn->beginTransaction();
    try {
        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            $line++;
            if ($line === 1 && isset($row[0]) && preg_match('/patrimonio|estacao/i', (string)$row[0])) {
                continue;
            }

            try {
                if ($table === 'assets') {
                    $patrimonio = trim((string)($row[0] ?? ''));
                    $mac = trim((string)($row[1] ?? ''));
                    if ($patrimonio === '' || $mac === '') {
                        $ignored++;
                        continue;
                    }
                    technical_catalogs_save_asset($conn, [
                        'patrimonio' => $patrimonio,
                        'mac_address' => $mac,
                        'descricao' => trim((string)($row[2] ?? '')),
                        'tipo_equipamento' => trim((string)($row[3] ?? '')),
                        'ativo' => true,
                    ]);
                } else {
                    $estacao = trim((string)($row[0] ?? ''));
                    $ponto = trim((string)($row[1] ?? ''));
                    if ($estacao === '' || $ponto === '') {
                        $ignored++;
                        continue;
                    }
                    $estacaoNormalizada = technical_catalogs_norm_station($estacao);
                    if (!preg_match('/^G14\d{4}$/', $estacaoNormalizada)) {
                        $ignored++;
                        continue;
                    }
                    technical_catalogs_save_point($conn, [
                        'estacao' => $estacaoNormalizada,
                        'ponto_rede' => $ponto,
                        'descricao' => trim((string)($row[2] ?? '')),
                        'ativo' => true,
                    ]);
                }
                $created++;
            } catch (Throwable $e) {
                $ignored++;
            }
        }
        fclose($handle);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollBack();
        fclose($handle);
        error_log('[admin_technical_catalogs] Erro no import CSV: ' . $e->getMessage());
        security_json(['success' => false, 'message' => 'Erro ao processar o CSV.'], 500);
    }

    return ['processed' => $created, 'ignored' => $ignored];
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn instanceof PDO) {
        security_json(['success' => false, 'message' => 'Banco de dados indisponível.'], 500);
    }

    technical_catalogs_ensure_schema($conn);

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        $search = trim((string)($_GET['q'] ?? ''));
        security_json([
            'success' => true,
            'assets' => technical_catalogs_list($conn, 'assets', $search),
            'points' => technical_catalogs_list($conn, 'points', $search),
        ]);
    }

    security_require_post_json();
    security_require_csrf_json($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    $input = technical_catalogs_input();
    $action = (string)($input['action'] ?? '');

    if ($action === 'save_asset') {
        $asset = technical_catalogs_save_asset($conn, $input);
        security_json(['success' => true, 'message' => 'Patrimônio salvo.', 'asset' => $asset]);
    }

    if ($action === 'save_point') {
        $point = technical_catalogs_save_point($conn, $input);
        security_json(['success' => true, 'message' => 'Ponto de rede salvo.', 'point' => $point]);
    }

    if ($action === 'delete_asset') {
        technical_catalogs_delete($conn, 'assets', (int)($input['id'] ?? 0));
        security_json(['success' => true, 'message' => 'Patrimônio desativado.']);
    }

    if ($action === 'delete_point') {
        technical_catalogs_delete($conn, 'points', (int)($input['id'] ?? 0));
        security_json(['success' => true, 'message' => 'Ponto de rede desativado.']);
    }

    if ($action === 'import_assets' || $action === 'import_points') {
        $result = technical_catalogs_import_csv($conn, $action === 'import_assets' ? 'assets' : 'points');
        security_json(['success' => true, 'message' => 'Importação concluída.', 'result' => $result]);
    }

    security_json(['success' => false, 'message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    error_log('[TECHNICAL_CATALOGS] ' . $e->getMessage());
    security_json(['success' => false, 'message' => $e->getMessage()], 500);
}
