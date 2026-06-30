<?php
require_once __DIR__ . '/../config/database.php';

class KnowledgeBase {
    private $db;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
    }

    /**
     * Listar todas as aplicações ativas
     */
    public function getApplications() {
        $query = "SELECT id, slug, name, description, icon, color, sort_order
                  FROM kb_applications
                  WHERE is_active = 1
                  ORDER BY sort_order ASC, name ASC";

        $stmt = $this->db->prepare($query);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obter uma aplicação ativa.
     */
    public function getApplication($applicationId) {
        $query = "SELECT id, slug, name, description, icon, color, sort_order
                  FROM kb_applications
                  WHERE id = :id AND is_active = 1
                  LIMIT 1";

        $stmt = $this->db->prepare($query);
        $stmt->execute(['id' => $applicationId]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Estatísticas consolidadas para a tela pública.
     */
    public function getPublicStats() {
        $cacheKey = 'kb_public_stats_v1';
        if (function_exists('apcu_fetch')) {
            $cached = apcu_fetch($cacheKey);
            if ($cached !== false) return $cached;
        }

        $stats = [
            'applications' => 0,
            'categories' => 0,
            'articles' => 0,
            'featured' => 0,
        ];

        $row = $this->db->query("
            SELECT
                (SELECT COUNT(*) FROM kb_applications WHERE is_active = 1) AS applications,
                (SELECT COUNT(*) FROM kb_categories WHERE is_active = 1) AS categories,
                COUNT(*) AS articles,
                SUM(a.featured) AS featured
            FROM kb_articles a
            INNER JOIN kb_categories c ON a.category_id = c.id
            INNER JOIN kb_applications app ON c.application_id = app.id
            WHERE a.status = 'published' AND c.is_active = 1 AND app.is_active = 1
        ")->fetch(PDO::FETCH_ASSOC);

        $stats['applications'] = (int)($row['applications'] ?? 0);
        $stats['categories']   = (int)($row['categories']   ?? 0);
        $stats['articles']     = (int)($row['articles']     ?? 0);
        $stats['featured']     = (int)($row['featured']     ?? 0);

        if (function_exists('apcu_store')) {
            apcu_store($cacheKey, $stats, 300);
        }

        return $stats;
    }

    /**
     * Listar categorias de uma aplicação (apenas raiz ou com parent_id)
     */
    public function getCategories($applicationId = null, $parentId = null, $flat = false) {
        $query = "SELECT id, application_id, parent_id, slug, name, description, icon, color, sort_order
                  FROM kb_categories
                  WHERE is_active = 1";

        $params = [];

        if ($applicationId !== null) {
            $query .= " AND application_id = :app_id";
            $params['app_id'] = $applicationId;
        }

        if (!$flat) {
            if ($parentId === null) {
                $query .= " AND parent_id IS NULL";
            } else {
                $query .= " AND parent_id = :parent_id";
                $params['parent_id'] = $parentId;
            }
        }

        $query .= " ORDER BY sort_order ASC, name ASC";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Buscar artigos por categoria, aplicação, tag ou termo de busca
     */
    public function searchArticles($filters = []) {
        $query = "SELECT DISTINCT
                    a.id, a.category_id, a.title, a.slug, a.summary,
                    a.status, a.visibility, a.featured, a.views,
                    a.helpful_yes, a.helpful_no, a.published_at, a.created_at,
                    c.name AS category_name,
                    c.application_id,
                    app.name AS application_name,
                    u.nome AS author_name
                  FROM kb_articles a
                  INNER JOIN kb_categories c ON a.category_id = c.id
                  LEFT JOIN kb_applications app ON c.application_id = app.id
                  LEFT JOIN usuarios u ON a.author_id = u.id";

        // Se include_all_status = true (modo admin), mostra todos os status
        // Caso contrário, apenas 'published'
        $whereClauses = [];
        if (empty($filters['include_all_status'])) {
            $whereClauses[] = "a.status = 'published'";
        }

        $params = [];

        if (!empty($filters['category_id'])) {
            $whereClauses[] = "a.category_id = :category_id";
            $params['category_id'] = $filters['category_id'];
        }

        if (!empty($filters['application_id'])) {
            $query .= " INNER JOIN kb_categories c2 ON a.category_id = c2.id";
            $whereClauses[] = "c2.application_id = :app_id";
            $params['app_id'] = $filters['application_id'];
        }

        if (!empty($filters['tag_id'])) {
            $query .= " INNER JOIN kb_article_tags at ON a.id = at.article_id";
            $whereClauses[] = "at.tag_id = :tag_id";
            $params['tag_id'] = $filters['tag_id'];
        }

        if (!empty($filters['search'])) {
            $whereClauses[] = "MATCH(a.title, a.summary, a.content) AGAINST(:search IN NATURAL LANGUAGE MODE)";
            $params['search'] = $filters['search'];
        }

        if (!empty($filters['featured'])) {
            $whereClauses[] = "a.featured = 1";
        }

        if (!empty($whereClauses)) {
            $query .= " WHERE " . implode(' AND ', $whereClauses);
        }

        $query .= " ORDER BY a.featured DESC, a.created_at DESC";

        if (!empty($filters['limit'])) {
            $query .= " LIMIT :limit";
        }

        $stmt = $this->db->prepare($query);

        foreach ($params as $key => $val) {
            $stmt->bindValue(":$key", $val);
        }

        if (!empty($filters['limit'])) {
            $stmt->bindValue(':limit', (int)$filters['limit'], PDO::PARAM_INT);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Artigos relacionados da mesma aplicação/categoria.
     */
    public function getRelatedArticles($articleId, $categoryId, $limit = 5) {
        $query = "SELECT
                    a.id, a.title, a.summary, a.views, a.created_at,
                    c.name AS category_name,
                    app.name AS application_name
                  FROM kb_articles a
                  INNER JOIN kb_categories c ON a.category_id = c.id
                  INNER JOIN kb_applications app ON c.application_id = app.id
                  WHERE a.status = 'published'
                    AND a.id <> :article_id
                    AND a.category_id = :category_id
                  ORDER BY a.featured DESC, a.views DESC, a.created_at DESC
                  LIMIT :limit";

        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':article_id', (int)$articleId, PDO::PARAM_INT);
        $stmt->bindValue(':category_id', (int)$categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obter detalhes completos de um artigo
     */
    public function getArticle($articleId, $includeAllStatus = false) {
        $query = "SELECT
                    a.*,
                    c.name AS category_name,
                    c.slug AS category_slug,
                    u.nome AS author_name,
                    app.name AS application_name,
                    app.slug AS application_slug
                  FROM kb_articles a
                  INNER JOIN kb_categories c ON a.category_id = c.id
                  INNER JOIN kb_applications app ON c.application_id = app.id
                  LEFT JOIN usuarios u ON a.author_id = u.id
                  WHERE a.id = :id";

        // Se não incluir todos os status, filtrar apenas publicados
        if (!$includeAllStatus) {
            $query .= " AND a.status = 'published'";
        }

        $stmt = $this->db->prepare($query);
        $stmt->execute(['id' => $articleId]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Incrementar visualizações de um artigo
     */
    public function incrementViews($articleId) {
        $query = "UPDATE kb_articles SET views = views + 1 WHERE id = :id";
        $stmt = $this->db->prepare($query);
        return $stmt->execute(['id' => $articleId]);
    }

    /**
     * Registrar voto de feedback (yes/no)
     */
    public function voteFeedback($articleId, $userId, $vote) {
        $this->db->beginTransaction();

        try {
            // Inserir ou atualizar voto
            $query = "INSERT INTO kb_feedback (article_id, user_id, vote)
                      VALUES (:article_id, :user_id, :vote)
                      ON DUPLICATE KEY UPDATE vote = :vote";

            $stmt = $this->db->prepare($query);
            $stmt->execute([
                'article_id' => $articleId,
                'user_id' => $userId,
                'vote' => $vote
            ]);

            // Recalcular contadores
            $updateQuery = "UPDATE kb_articles a
                            SET a.helpful_yes = (SELECT COUNT(*) FROM kb_feedback WHERE article_id = a.id AND vote = 'yes'),
                                a.helpful_no  = (SELECT COUNT(*) FROM kb_feedback WHERE article_id = a.id AND vote = 'no')
                            WHERE a.id = :article_id";

            $updateStmt = $this->db->prepare($updateQuery);
            $updateStmt->execute(['article_id' => $articleId]);

            $this->db->commit();
            return true;

        } catch (Exception $e) {
            $this->db->rollBack();
            error_log("Erro ao votar feedback KB: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obter tags de um artigo
     */
    public function getArticleTags($articleId) {
        $query = "SELECT t.id, t.name, t.slug
                  FROM kb_tags t
                  INNER JOIN kb_article_tags at ON t.id = at.tag_id
                  WHERE at.article_id = :article_id
                  ORDER BY t.name ASC";

        $stmt = $this->db->prepare($query);
        $stmt->execute(['article_id' => $articleId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Listar anexos de um artigo
     */
    public function getAttachments($articleId) {
        $query = "SELECT id, original_name, stored_name, mime_type, file_size, uploaded_at
                  FROM kb_attachments
                  WHERE article_id = :article_id
                  ORDER BY uploaded_at ASC";

        $stmt = $this->db->prepare($query);
        $stmt->execute(['article_id' => $articleId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Obter breadcrumb de uma categoria (caminho completo)
     */
    public function getCategoryBreadcrumb($categoryId) {
        $breadcrumb = [];
        $currentId = $categoryId;
        $seen = []; // guarda contra ciclos de parent_id (ex.: categoria pai de si mesma)

        while ($currentId !== null) {
            // Já visitado = ciclo → interrompe para não entrar em loop infinito.
            if (isset($seen[(int)$currentId])) {
                break;
            }
            $seen[(int)$currentId] = true;

            $query = "SELECT id, parent_id, name, slug FROM kb_categories WHERE id = :id";
            $stmt = $this->db->prepare($query);
            $stmt->execute(['id' => $currentId]);

            $category = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$category) {
                break;
            }

            array_unshift($breadcrumb, $category);

            $next = $category['parent_id'];
            // parent_id apontando para a própria categoria também é ciclo
            if ($next !== null && (int)$next === (int)$currentId) {
                break;
            }
            $currentId = $next;
        }

        return $breadcrumb;
    }

    /**
     * Obter tags mais usadas
     */
    public function getPopularTags($limit = 20) {
        $query = "SELECT id, name, slug, usage_count
                  FROM kb_tags
                  WHERE usage_count > 0
                  ORDER BY usage_count DESC, name ASC
                  LIMIT :limit";

        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
