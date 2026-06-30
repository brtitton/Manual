<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();

try {
    $action = $_POST['action'] ?? $_GET['action'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        security_require_csrf_json($_POST['csrf_token'] ?? '');
    }

    $database = new Database();
    $db = $database->getConnection();

    switch ($action) {
        case 'listar':
            $query = "SELECT * FROM kb_applications ORDER BY sort_order ASC, name ASC";
            $stmt = $db->query($query);
            $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => $applications
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'salvar':
            $id = $_POST['id'] ?? null;
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $icon = trim($_POST['icon'] ?? 'apps');
            $color = trim($_POST['color'] ?? '#2f86d3');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $isActive = (int)($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

            if (!$name) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Nome é obrigatório'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));

            if ($id) {
                $query = "UPDATE kb_applications SET
                            slug = :slug,
                            name = :name,
                            description = :description,
                            icon = :icon,
                            color = :color,
                            sort_order = :sort_order,
                            is_active = :is_active
                          WHERE id = :id";

                $stmt = $db->prepare($query);
                $stmt->execute([
                    'id' => $id,
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'sort_order' => $sortOrder,
                    'is_active' => $isActive
                ]);

                echo json_encode([
                    'success' => true,
                    'message' => 'Aplicação atualizada'
                ], JSON_UNESCAPED_UNICODE);

            } else {
                $query = "INSERT INTO kb_applications (slug, name, description, icon, color, sort_order, is_active)
                          VALUES (:slug, :name, :description, :icon, :color, :sort_order, :is_active)";

                $stmt = $db->prepare($query);
                $stmt->execute([
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'sort_order' => $sortOrder,
                    'is_active' => $isActive
                ]);

                // Cria a pasta de anexos da aplicação (organização por app).
                $safeSlug = preg_replace('/[^a-z0-9-]/', '', strtolower($slug));
                if ($safeSlug !== '') {
                    $appDir = __DIR__ . '/../../../uploads/kb_attachments/' . $safeSlug;
                    if (!is_dir($appDir)) {
                        @mkdir($appDir, 0775, true);
                    }
                }

                echo json_encode([
                    'success' => true,
                    'message' => 'Aplicação criada',
                    'application_id' => $db->lastInsertId()
                ], JSON_UNESCAPED_UNICODE);
            }
            break;

        case 'deletar':
            $id = $_POST['id'] ?? null;

            if (!$id) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'ID não informado'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Verificar se existem categorias vinculadas
            $checkQuery = "SELECT COUNT(*) as total FROM kb_categories WHERE application_id = :id";
            $checkStmt = $db->prepare($checkQuery);
            $checkStmt->execute(['id' => $id]);
            $result = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if ($result['total'] > 0) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Não é possível excluir: existem ' . $result['total'] . ' categoria(s) vinculada(s) a esta aplicação'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $query = "DELETE FROM kb_applications WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute(['id' => $id]);

            echo json_encode([
                'success' => true,
                'message' => 'Aplicação excluída com sucesso'
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Ação inválida'
            ], JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    error_log("[gerenciar_aplicacoes.php] Erro: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao processar a requisição',
        'details' => 'Ocorreu um erro interno ao processar esta operação. Tente novamente ou contate o suporte técnico.'
    ], JSON_UNESCAPED_UNICODE);
}
