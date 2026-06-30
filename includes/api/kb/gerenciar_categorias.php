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
            $query = "SELECT c.*, a.name AS application_name
                      FROM kb_categories c
                      LEFT JOIN kb_applications a ON c.application_id = a.id
                      ORDER BY c.application_id, c.parent_id, c.sort_order";

            $stmt = $db->query($query);
            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => $categories
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'salvar':
            $id = $_POST['id'] ?? null;
            // Selects "Nenhuma" enviam '' — colunas INT nullable exigem NULL, não ''.
            $applicationId = (isset($_POST['application_id']) && $_POST['application_id'] !== '') ? (int)$_POST['application_id'] : null;
            $parentId      = (isset($_POST['parent_id']) && $_POST['parent_id'] !== '') ? (int)$_POST['parent_id'] : null;
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $icon = trim($_POST['icon'] ?? 'folder');
            $color = trim($_POST['color'] ?? '#6b7280');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);

            // Impede ciclo: uma categoria não pode ser pai de si mesma.
            if ($id !== null && $parentId !== null && (int)$parentId === (int)$id) {
                $parentId = null;
            }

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
                $query = "UPDATE kb_categories SET
                            application_id = :application_id,
                            parent_id = :parent_id,
                            slug = :slug,
                            name = :name,
                            description = :description,
                            icon = :icon,
                            color = :color,
                            sort_order = :sort_order
                          WHERE id = :id";

                $stmt = $db->prepare($query);
                $stmt->execute([
                    'id' => $id,
                    'application_id' => $applicationId,
                    'parent_id' => $parentId,
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'sort_order' => $sortOrder
                ]);

                echo json_encode([
                    'success' => true,
                    'message' => 'Categoria atualizada'
                ], JSON_UNESCAPED_UNICODE);

            } else {
                $query = "INSERT INTO kb_categories (application_id, parent_id, slug, name, description, icon, color, sort_order)
                          VALUES (:application_id, :parent_id, :slug, :name, :description, :icon, :color, :sort_order)";

                $stmt = $db->prepare($query);
                $stmt->execute([
                    'application_id' => $applicationId,
                    'parent_id' => $parentId,
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'icon' => $icon,
                    'color' => $color,
                    'sort_order' => $sortOrder
                ]);

                echo json_encode([
                    'success' => true,
                    'message' => 'Categoria criada',
                    'category_id' => $db->lastInsertId()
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

            // Verificar se existem subcategorias
            $checkSubQuery = "SELECT COUNT(*) as total FROM kb_categories WHERE parent_id = :id";
            $checkSubStmt = $db->prepare($checkSubQuery);
            $checkSubStmt->execute(['id' => $id]);
            $subResult = $checkSubStmt->fetch(PDO::FETCH_ASSOC);

            if ($subResult['total'] > 0) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Não é possível excluir esta categoria',
                    'details' => 'Existem ' . $subResult['total'] . ' subcategoria(s) vinculada(s). Exclua ou mova as subcategorias antes de prosseguir.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Verificar se existem artigos vinculados
            $checkArtQuery = "SELECT COUNT(*) as total FROM kb_articles WHERE category_id = :id";
            $checkArtStmt = $db->prepare($checkArtQuery);
            $checkArtStmt->execute(['id' => $id]);
            $artResult = $checkArtStmt->fetch(PDO::FETCH_ASSOC);

            if ($artResult['total'] > 0) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Não é possível excluir esta categoria',
                    'details' => 'Existem ' . $artResult['total'] . ' artigo(s) vinculado(s). Mova ou exclua os artigos antes de prosseguir.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $query = "DELETE FROM kb_categories WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute(['id' => $id]);

            echo json_encode([
                'success' => true,
                'message' => 'Categoria excluída com sucesso'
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
    error_log("[gerenciar_categorias.php] Erro: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao processar a requisição',
        'details' => 'Ocorreu um erro interno ao processar esta operação. Tente novamente ou contate o suporte técnico.'
    ], JSON_UNESCAPED_UNICODE);
}
