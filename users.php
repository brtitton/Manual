<?php
require_once __DIR__ . '/includes/security.php';
security_require_login_redirect('Index.php');

header('Content-Type: text/html; charset=UTF-8');

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$userLevelRaw = Permissions::currentLevel();
$isAdmin = Permissions::isAdmin();
$isDeveloper = Permissions::isDeveloper();
$userId   = $_SESSION['user_id'] ?? 0;

// $isOwnUser: usuário comum só vê a si mesmo — portanto sempre true para linhas retornadas
// Usado para exibir coluna de ações (editar perfil próprio)
$isOwnUser = !$isAdmin;

require_once 'includes/config/database.php';
require_once __DIR__ . '/includes/environment.php';
$db   = new Database();
$conn = $db->getConnection();
require_once __DIR__ . '/includes/components/perf_poll_inject.php';

$stmtCols = $conn->query("SHOW COLUMNS FROM usuarios");
$userColumns = array_flip(array_column($stmtCols->fetchAll(PDO::FETCH_ASSOC), 'Field'));

$selectCpf = isset($userColumns['cpf']) ? 'cpf' : "'' AS cpf";
$selectGrupo = isset($userColumns['grupo']) ? 'grupo' : "'' AS grupo";
$selectConcordaEmail = isset($userColumns['concorda_email_particular']) ? 'concorda_email_particular' : "'nao' AS concorda_email_particular";
$selectConcordaTel = isset($userColumns['concorda_tel_particular']) ? 'concorda_tel_particular' : "'nao' AS concorda_tel_particular";

if ($isAdmin) {
    $sql  = "SELECT id, nome, setor, cargo, nivel, ativo, foto, email,
                    email_particular, $selectConcordaEmail,
                    usuario, $selectCpf, $selectGrupo, matricula, telefone, $selectConcordaTel
             FROM usuarios
             ORDER BY nome ASC";
    $stmt = $conn->query($sql);
} else {
    $sql  = "SELECT id, nome, setor, cargo, nivel, ativo, foto, email,
                    email_particular, $selectConcordaEmail,
                    usuario, $selectCpf, $selectGrupo, matricula, telefone, $selectConcordaTel
             FROM usuarios
             WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$userId]);
}
?>
<!DOCTYPE html>
<html lang="pt-BR" <?= app_user_theme_html_attrs() ?>>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>GLPI - Usuários</title>
    <link rel="stylesheet" href="includes/css/fonts-local.css?v=<?= ver('includes/css/fonts-local.css') ?>">
    <link rel="stylesheet" href="includes/css/material-icons-local.css">
    <script src="includes/debug_console.php?page=users.php&v=20260509_debug"></script>
    <link rel="stylesheet" href="<?= css_min('includes/css/app.css') ?>" />
    <link rel="stylesheet" href="includes/css/theme-dark.css" media="print" onload="this.media='all'" />
    <script>
        (function() {
            if (document.documentElement.hasAttribute('data-theme')) return;
            var temaSalvo = 'light';
            try { temaSalvo = localStorage.getItem('glpi-theme') || 'light'; } catch (e) {}
            document.documentElement.setAttribute('data-theme', temaSalvo);
        })();
    </script>
<script src="includes/js/sidebar.js" defer></script>
</head>
<body class="<?= htmlspecialchars(function_exists('app_environment_body_class') ? app_environment_body_class() : '', ENT_QUOTES, 'UTF-8') ?>">

<!-- ===================== SIDEBAR ===================== -->
<?php require_once 'includes/components/sidebar.php'; ?>

<!-- ===================== MAIN ===================== -->
<main>
    <div class="page-header">
        <div class="page-header-content">
            <h1>
                <span class="material-icons">group</span>
                Controle de Usuários
            </h1>
            <p class="page-header-subtitle">Gerencie usuários, permissões e acessos ao sistema</p>
        </div>
        <div class="page-header-actions">
            <a href="admin.php" class="page-header-back-btn">
                <span class="material-icons">arrow_back</span>
                Voltar
            </a>
        </div>
    </div>

    <!-- Barra Superior -->
    <div class="top-bar">
        <div class="top-bar-controls">
            <input type="text" class="search-input" id="searchInput" placeholder="Pesquisar usuários..." />
            <button class="search-button" id="searchButton">
                <span class="material-symbols-outlined">search</span> Buscar
            </button>
            <button class="filter-button" id="filterBtn">
                <span class="material-symbols-outlined">filter_list</span> Filtrar
            </button>
            <?php if ($isAdmin): ?>
            <button class="add-user-button">
                <span class="material-symbols-outlined">add</span> Adicionar
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filtros (só admin) -->
    <?php if ($isAdmin): ?>
    <div class="filter-section" id="filter-section" style="display:none;">
        <h2>Filtros</h2>
        <label for="status-filter">Status:</label>
        <select id="status-filter">
            <option value="all">Todos</option>
            <option value="active">Ativo</option>
            <option value="inactive">Inativo</option>
        </select>
        <label for="nivel-filter">Nível:</label>
        <select id="nivel-filter">
            <option value="all">Todos</option>
            <option value="admin">Administrador</option>
            <option value="dev">Desenvolvedor</option>
            <option value="técnico">Técnico</option>
            <option value="usuário">Usuário</option>
        </select>
        <button class="apply-filter-button" id="applyFilter">Aplicar Filtros</button>
    </div>
    <?php endif; ?>

    <!-- ===================== MODAL ===================== -->
    <div id="addUserModal" class="modal">
        <div class="modal-content">
            <span class="close-button" id="closeAddModal">&times;</span>
            <h2>Adicionar Novo Usuário</h2>
            <form id="addUserForm">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                <section class="form-section">
                    <div class="form-section-title">
                        <span class="material-symbols-outlined">person</span>
                        Dados principais
                    </div>

                    <div class="form-grid form-grid-principal">
                        <div class="form-field form-field-wide">
                            <label for="user-name">Nome</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">person</span>
                                <input type="text" id="user-name" name="nome" required />
                            </div>
                        </div>

                        <div class="form-field">
                            <label for="user-cpf">CPF</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">fingerprint</span>
                                <input type="text" id="user-cpf" name="cpf" inputmode="numeric" maxlength="14" placeholder="000.000.000-00" />
                            </div>
                            <div class="field-feedback" data-feedback-for="user-cpf"></div>
                        </div>

                        <?php if ($isAdmin): ?>
                        <div class="form-field">
                            <label for="user-usuario">Usuário</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">badge</span>
                                <input type="text" id="user-usuario" name="usuario" required />
                            </div>
                        </div>
                        <?php else: ?>
                        <input type="hidden" id="user-usuario" name="usuario" value="">
                        <?php endif; ?>
						
                        <?php if ($isAdmin): ?>
                        <div class="form-field">
                            <label for="user-matricula">Matrícula</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">badge</span>
								<input type="text" id="user-matricula" name="matricula" inputmode="numeric" maxlength="4" placeholder="0000" pattern="[0-9]{0,4}" title="Apenas 4 dígitos numéricos" />
                            </div>
                        </div>
                        <?php else: ?>
                        <input type="hidden" id="user-matricula" name="matricula" value="">
                        <?php endif; ?>						
                    </div>
                </section>

                <section class="form-section">
                    <div class="form-section-title">
                        <span class="material-symbols-outlined">alternate_email</span>
                        Contato e consentimentos
                    </div>

                    <div class="form-grid form-grid-3">
                        <div class="form-field">
                            <label for="user-email">E-mail institucional</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">email</span>
                                <input type="email" id="user-email" name="email" placeholder="nome@empresa.com.br" required />
                            </div>
                            <div class="field-feedback" data-feedback-for="user-email"></div>
                        </div>

                        <div class="form-field">
                            <label for="user-email_particular">E-mail pessoal</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">mail</span>
                                <input type="email" id="user-email_particular" name="email_particular" placeholder="nome@email.com" />
                            </div>
                            <div class="field-feedback" data-feedback-for="user-email_particular"></div>
                        </div>

                        <div class="form-field">
                            <label for="user-telefone">Telefone pessoal</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">phone</span>
                                <input type="text" id="user-telefone" name="telefone" inputmode="numeric" maxlength="15" placeholder="(00) 00000-0000" />
                            </div>
                            <div class="field-feedback" data-feedback-for="user-telefone"></div>
                        </div>
                    </div>

                    <div class="consent-grid">
                        <label class="consent-card" for="concorda_email_particular">
                            <span class="material-symbols-outlined">mark_email_read</span>
                            <span>
                                <strong>Envio para e-mail pessoal</strong>
                                <small>Autoriza contato fora do e-mail institucional.</small>
                            </span>
                            <select id="concorda_email_particular" name="concorda_email_particular">
                                <option value="nao">Não</option>
                                <option value="sim">Sim</option>
                            </select>
                        </label>

                        <label class="consent-card" for="concorda_tel_particular">
                            <span class="material-symbols-outlined">phone_in_talk</span>
                            <span>
                                <strong>Envio para telefone pessoal</strong>
                                <small>Autoriza contato por telefone informado.</small>
                            </span>
                            <select id="concorda_tel_particular" name="concorda_tel_particular">
                                <option value="nao">Não</option>
                                <option value="sim">Sim</option>
                            </select>
                        </label>
                    </div>
                </section>

                <section class="form-section">
                    <div class="form-section-title">
                        <span class="material-symbols-outlined">work</span>
                        Perfil interno
                    </div>

                    <div class="form-grid">
                        <?php if ($isAdmin): ?>
                        <div class="form-field">
                            <label for="user-nivel">Nível</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">admin_panel_settings</span>
                                <select id="user-nivel" name="nivel" required>
                                    <option value="usuário">Usuário</option>
                                    <option value="técnico">Técnico</option>
                                    <option value="admin">Administrador</option>
                                    <option value="dev">Desenvolvedor</option>
                                </select>
                            </div>
                        </div>
                        <?php else: ?>
                        <input type="hidden" id="user-nivel" name="nivel"
                               value="<?= htmlspecialchars($_SESSION['user_level'] ?? 'usuário') ?>">
                        <?php endif; ?>

                        <?php if ($isAdmin): ?>
                        <div class="form-field">
                            <label for="user-grupo">Grupo</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">group</span>
                                <input type="text" id="user-grupo" name="grupo" />
                            </div>
                        </div>
                        <?php else: ?>
                        <input type="hidden" id="user-grupo" name="grupo" value="">
                        <?php endif; ?>

                        <div class="form-field">
                            <label for="user-cargo">Cargo</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">work</span>
                                <input type="text" id="user-cargo" name="cargo" />
                            </div>
                        </div>

                        <div class="form-field">
                            <label for="user-setor">Setor/Gerência</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">business</span>
                                <input type="text" id="user-setor" name="setor" />
                            </div>
                        </div>
                    </div>
                </section>

                <section class="form-section">
                    <div class="form-section-title">
                        <span class="material-symbols-outlined">lock</span>
                        Segurança
                    </div>

                    <div class="form-grid">
                        <div class="form-field">
                            <label for="user-password">Senha</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">lock</span>
                                <input type="password" id="user-password" name="senha" required />
                                <span class="material-symbols-outlined toggle-password" data-target="user-password">visibility_off</span>
                            </div>
                        </div>

                        <div class="form-field">
                            <label for="confirm-password">Confirmação de senha</label>
                            <div class="input-container">
                                <span class="material-symbols-outlined input-icon">lock</span>
                                <input type="password" id="confirm-password" name="confirm_password" required />
                                <span class="material-symbols-outlined toggle-password" data-target="confirm-password">visibility_off</span>
                            </div>
                        </div>
                    </div>

                    <div id="password-strength" class="password-strength"></div>
                </section>

                <div class="checkbox-label">
                    <input type="checkbox" id="terms" name="terms" required />
                    <label for="terms">Concordo com os <a href="#">termos de uso</a></label>
                </div>

                <div class="modal-form-actions">
                    <button type="button" class="back-users-button is-hidden" id="backUsersBtn">
                        <span class="material-symbols-outlined">arrow_back</span>
                        Voltar
                    </button>
                    <button type="submit" class="save-user-button" id="saveUserBtn">Cadastrar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ===================== TABELA ===================== -->
    <div class="table-container">
        <table class="user-table">
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Usuário</th>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Nível</th>
                    <th>Cargo</th>
                    <th>Setor</th>
                    <?php if ($isAdmin || $isOwnUser): ?>
                    <th>Ações</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="usersTableBody">
            <?php while ($row = $stmt->fetch()): ?>
                <tr data-id="<?= $row['id'] ?>"
                    data-nome="<?= htmlspecialchars($row['nome']) ?>"
                    data-email="<?= htmlspecialchars($row['email']) ?>"
                    data-email_particular="<?= htmlspecialchars($row['email_particular'] ?? '') ?>"
                    data-concorda_email_particular="<?= htmlspecialchars($row['concorda_email_particular'] ?? '') ?>"
                    data-usuario="<?= htmlspecialchars($row['usuario']) ?>"
                    data-cpf="<?= htmlspecialchars($row['cpf'] ?? '') ?>"
                    data-nivel="<?= htmlspecialchars($row['nivel']) ?>"
                    data-grupo="<?= htmlspecialchars($row['grupo'] ?? '') ?>"
					data-matricula="<?= htmlspecialchars($row['matricula']) ?>"
                    data-cargo="<?= htmlspecialchars($row['cargo'] ?? '') ?>"
                    data-setor="<?= htmlspecialchars($row['setor'] ?? '') ?>"
                    data-telefone="<?= htmlspecialchars($row['telefone'] ?? '') ?>"
                    data-concorda-tel-particular="<?= htmlspecialchars($row['concorda_tel_particular'] ?? '') ?>"
                    data-ativo="<?= $row['ativo'] ?>">

                    <td>
                        <?php if ($row['ativo']): ?>
                            <span class="status-active">ATIVO</span>
                        <?php else: ?>
                            <span class="status-inactive">INATIVO</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <img src="<?= htmlspecialchars($row['foto'] ?: 'includes/logos/profile-img.png') ?>"
                             alt="Foto" class="user-photo" />
                        <?= htmlspecialchars($row['usuario']) ?>
                    </td>
                    <td><?= htmlspecialchars($row['nome']) ?></td>
                    <td><?= htmlspecialchars($row['email']) ?></td>
                    <td>
                        <span class="nivel-badge nivel-<?= strtolower($row['nivel']) ?>">
                            <?= htmlspecialchars($row['nivel']) ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($row['cargo'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['setor'] ?? '-') ?></td>

                    <?php if ($isAdmin || $isOwnUser): ?>
                    <td>
                        <div class="action-buttons">

                            <!-- Editar -->
                            <!-- Os data-* do botão são lidos pelo JS via this.closest('tr'),
                                 por isso os atributos relevantes estão apenas no <tr> acima.
                                 Mantemos data-id e data-nome aqui só para referência rápida. -->
                            <button class="action-btn edit-user"
                                    data-id="<?= $row['id'] ?>"
                                    title="Editar usuário">
                                <span class="material-symbols-outlined">edit</span>
                            </button>

                            <!-- Ativar / Desativar (só admin) -->
                            <?php if ($isAdmin): ?>
                            <button class="action-btn toggle-status btn-toggle-state"
                                    data-id="<?= $row['id'] ?>"
                                    data-nome="<?= htmlspecialchars($row['nome']) ?>"
                                    data-status="<?= $row['ativo'] ? 'ativo' : 'inativo' ?>"
                                    data-state="<?= $row['ativo'] ? 'active' : 'inactive' ?>"
                                    title="<?= $row['ativo'] ? 'Desativar' : 'Ativar' ?> usuário">
                                <span class="material-symbols-outlined">
                                    <?= $row['ativo'] ? 'toggle_off' : 'toggle_on' ?>
                                </span>
                            </button>

                            <!-- Excluir permanente — não mostra para si mesmo -->
                            <?php if ($row['id'] != $userId): ?>
                            <button class="action-btn delete-user"
                                    data-id="<?= $row['id'] ?>"
                                    data-nome="<?= htmlspecialchars($row['nome']) ?>"
                                    title="Excluir permanentemente">
                                <span class="material-symbols-outlined">delete</span>
                            </button>
                            <?php endif; ?>
                            <?php endif; // isAdmin ?>

                        </div>
                    </td>
                    <?php endif; // isAdmin || isOwnUser ?>

                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div class="users-page-actions">
        <a href="home.php" class="users-page-back">
            <span class="material-symbols-outlined">arrow_back</span>
            Voltar
        </a>
    </div>
</main>

<script>
    const CSRF_TOKEN = '<?= $csrfToken ?>';
    const IS_ADMIN   = <?= $isAdmin ? 'true' : 'false' ?>;
</script>
<?php perf_inject_poll_js($conn, 'users'); ?>
<script src="includes/js/users.js?v=<?= ver('includes/js/users.js') ?>"></script>
    <script src="includes/js/custom-colors.js?v=<?= ver('includes/js/custom-colors.js') ?>"></script>
    <script src="includes/js/theme.js?v=<?= ver('includes/js/theme.js') ?>"></script>

</body>
</html>















