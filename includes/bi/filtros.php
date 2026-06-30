<?php
require_once __DIR__ . '/bi_auth.php';
require_once __DIR__ . '/BIEngine.php';

try {
    $conn = bi_require_access();
    $tabela = $_GET['tabela'] ?? 'chamados';
    $meta = BIEngine::tableMeta($conn, $tabela);

    $status = [];
    if (!empty($meta['supports_status'])) {
        $stmt = $conn->query("
            SELECT DISTINCT status
            FROM `" . str_replace('`', '``', $tabela) . "`
            WHERE status IS NOT NULL AND status <> ''
            ORDER BY status
        ");
        $status = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    $tecnicos = [];
    if (!empty($meta['supports_tecnico'])) {
        $tecnicos = $conn->query("
            SELECT id, nome
            FROM usuarios
            WHERE LOWER(nivel) IN ('admin','tecnico')
            ORDER BY nome
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    security_json([
        'success' => true,
        'meta' => $meta,
        'status' => $status,
        'tecnicos' => $tecnicos
    ]);
} catch (Throwable $e) {
    error_log('Erro BI filtros: ' . $e->getMessage());
    security_json([
        'success' => false,
        'message' => 'Erro ao carregar filtros da tabela selecionada.'
    ], 500);
}
