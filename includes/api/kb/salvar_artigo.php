<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../security.php';
require_once __DIR__ . '/../../config/database.php';
security_require_manage_knowledge_base_json();
security_require_post_json();
security_require_csrf_json($_POST['csrf_token'] ?? '');

try {
    // Validar dados obrigatórios
    $id = $_POST['id'] ?? null;
    $categoryId = $_POST['category_id'] ?? null;
    $title = trim($_POST['title'] ?? '');
    $content = $_POST['content'] ?? '';
    $summary = trim($_POST['summary'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $visibility = $_POST['visibility'] ?? 'authenticated';
    $featured = (int)($_POST['featured'] ?? 0) === 1 ? 1 : 0;
    $tags = isset($_POST['tags']) ? json_decode($_POST['tags'], true) : [];

    if (!$categoryId || !$title) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Categoria e título são obrigatórios'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $database = new Database();
    $db = $database->getConnection();
    $db->beginTransaction();

    // Gerar slug
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)));

    if ($id) {
        // UPDATE
        $query = "UPDATE kb_articles SET
                    category_id = :category_id,
                    title = :title,
                    slug = :slug,
                    summary = :summary,
                    content = :content,
                    status = :status,
                    visibility = :visibility,
                    featured = :featured,
                    published_at = :published_at
                  WHERE id = :id";

        $publishedAt = ($status === 'published') ? date('Y-m-d H:i:s') : null;

        $stmt = $db->prepare($query);
        $stmt->execute([
            'id' => $id,
            'category_id' => $categoryId,
            'title' => $title,
            'slug' => $slug,
            'summary' => $summary,
            'content' => $content,
            'status' => $status,
            'visibility' => $visibility,
            'featured' => $featured,
            'published_at' => $publishedAt
        ]);

        $articleId = $id;

    } else {
        // INSERT
        $query = "INSERT INTO kb_articles (category_id, author_id, title, slug, summary, content, status, visibility, featured, published_at)
                  VALUES (:category_id, :author_id, :title, :slug, :summary, :content, :status, :visibility, :featured, :published_at)";

        $publishedAt = ($status === 'published') ? date('Y-m-d H:i:s') : null;

        $stmt = $db->prepare($query);
        $stmt->execute([
            'category_id' => $categoryId,
            'author_id' => $_SESSION['user_id'] ?? $_SESSION['usuario_id'] ?? 1,
            'title' => $title,
            'slug' => $slug,
            'summary' => $summary,
            'content' => $content,
            'status' => $status,
            'visibility' => $visibility,
            'featured' => $featured,
            'published_at' => $publishedAt
        ]);

        $articleId = $db->lastInsertId();
    }

    // Atualizar tags
    $db->prepare("DELETE FROM kb_article_tags WHERE article_id = ?")->execute([$articleId]);

    foreach ($tags as $tagName) {
        $tagName = trim($tagName);
        if (empty($tagName)) continue;

        $tagSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $tagName)));

        // Inserir ou obter tag existente
        $tagStmt = $db->prepare("INSERT INTO kb_tags (name, slug, usage_count) VALUES (?, ?, 1)
                                 ON DUPLICATE KEY UPDATE usage_count = usage_count + 1");
        $tagStmt->execute([$tagName, $tagSlug]);

        $tagId = $db->lastInsertId();
        if (!$tagId) {
            $tagId = $db->query("SELECT id FROM kb_tags WHERE slug = " . $db->quote($tagSlug))->fetchColumn();
        }

        // Associar tag ao artigo
        $db->prepare("INSERT IGNORE INTO kb_article_tags (article_id, tag_id) VALUES (?, ?)")->execute([$articleId, $tagId]);
    }

    $db->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Artigo salvo com sucesso',
        'article_id' => $articleId
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if (isset($db)) {
        $db->rollBack();
    }
    error_log("Erro ao salvar artigo KB: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro ao salvar artigo'
    ], JSON_UNESCAPED_UNICODE);
}
