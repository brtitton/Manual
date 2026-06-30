<?php
/**
 * Partial: Painel de Workflow — gerenciar status configuráveis e transições.
 * Incluído em admin.php
 */
if (!class_exists('WorkflowEngine')) {
    require_once __DIR__ . '/../classes/WorkflowEngine.php';
}
if (!isset($conn)) { return; }

try { WorkflowEngine::ensureSchema($conn); } catch (Throwable $e) {}

$statuses     = WorkflowEngine::allStatuses($conn);
$allStatusesA = $statuses; // incluindo inativos para transições

// Busca inativos também para exibir na gestão
try {
    $stAll = $conn->query("SELECT * FROM ticket_statuses ORDER BY sort_order ASC, id ASC");
    $allStatusesA = $stAll->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $allStatusesA = $statuses; }

// Busca transições
$transitions = array();
try {
    $st = $conn->query("SELECT * FROM ticket_status_transitions ORDER BY from_slug ASC, to_slug ASC");
    $transitions = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<style>
.wf-section { margin-bottom: 32px; }
.wf-section h3 { font-size: 15px; font-weight: 700; color: var(--text-primary,#111827); margin: 0 0 14px; display: flex; align-items: center; gap: 8px; }

.wf-status-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; }
.wf-status-card {
    background: var(--surface,#fff);
    border: 1px solid var(--border,#e5e7eb);
    border-radius: 12px;
    padding: 14px 16px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.wf-status-card.inactive { opacity: .5; }
.wf-status-color { width: 36px; height: 36px; border-radius: 8px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 18px; }
.wf-status-info { flex: 1; min-width: 0; }
.wf-status-name { font-size: 14px; font-weight: 700; }
.wf-status-slug { font-size: 11px; color: #9ca3af; font-family: monospace; }
.wf-status-flags { font-size: 11px; color: #6b7280; margin-top: 3px; }
.wf-status-actions { display: flex; gap: 6px; }
.wf-btn { border: none; background: none; cursor: pointer; padding: 5px; border-radius: 6px; transition: .15s; color: #6b7280; display: flex; align-items: center; }
.wf-btn:hover { background: #f3f4f6; color: #111827; }
.wf-btn .material-icons { font-size: 17px; }

.wf-transition-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.wf-transition-table th { background: var(--surface-2,#f9fafb); padding: 8px 12px; text-align: left; font-weight: 600; border-bottom: 1px solid var(--border,#e5e7eb); }
.wf-transition-table td { padding: 8px 12px; border-bottom: 1px solid var(--border,#f3f4f6); vertical-align: middle; }
.wf-transition-table tr:last-child td { border-bottom: none; }
.wf-roles-tags { display: flex; flex-wrap: wrap; gap: 4px; }
.wf-role-tag { padding: 2px 8px; border-radius: 8px; font-size: 11px; font-weight: 600; }
.role-admin   { background: var(--custom-primary-soft,#eff6ff); color: var(--custom-primary-text,#1d4ed8); }
.role-tecnico { background: #f0fdf4; color: #166534; }
.role-usuario { background: #fefce8; color: #854d0e; }

.wf-add-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    background: var(--custom-gradient,#2f86d3);
    color: #fff !important;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: .2s;
    margin-bottom: 14px;
}
.wf-add-btn:hover { opacity: .9; }

/* Modal */
.wf-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 9999; align-items: center; justify-content: center; }
.wf-modal-overlay.active { display: flex; }
.wf-modal { background: var(--surface,#fff); border-radius: 14px; width: 460px; max-width: 95vw; box-shadow: 0 20px 60px rgba(0,0,0,.18); overflow: hidden; }
.wf-modal-head { padding: 16px 20px; background: var(--custom-gradient,linear-gradient(135deg,#2f86d3,#0d5c9e)); color: #fff; display: flex; align-items: center; gap: 10px; justify-content: space-between; }
.wf-modal-head h3 { font-size: 15px; font-weight: 700; margin: 0; }
.wf-modal-close { background: rgba(255,255,255,.2); border: none; color: #fff; border-radius: 6px; width: 28px; height: 28px; cursor: pointer; font-size: 18px; display: flex; align-items: center; justify-content: center; }
.wf-modal-body { padding: 20px; }
.wf-field { margin-bottom: 14px; }
.wf-field label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: var(--text-primary,#374151); }
.wf-field input, .wf-field select { width: 100%; padding: 8px 12px; border: 1px solid var(--border,#d1d5db); border-radius: 8px; font-size: 13px; background: var(--surface,#fff); color: var(--text-primary,#111); box-sizing: border-box; }
.wf-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.wf-roles-checks { display: flex; gap: 10px; }
.wf-roles-checks label { display: flex; align-items: center; gap: 5px; font-size: 13px; cursor: pointer; }
.wf-modal-footer { padding: 0 20px 16px; display: flex; justify-content: flex-end; gap: 10px; }
.wf-save-btn { background: var(--custom-gradient,#2f86d3); color: #fff; border: none; padding: 8px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; }
.wf-cancel-btn { background: transparent; border: 1px solid #d1d5db; padding: 8px 16px; border-radius: 8px; font-size: 13px; cursor: pointer; color: #6b7280; }
</style>

<div class="wf-section">
    <h3><span class="material-icons" style="color:var(--custom-primary,#2f86d3)">swap_horiz</span> Status configuráveis</h3>
    <button class="wf-add-btn" id="wfAddStatusBtn">
        <span class="material-icons">add</span> Novo status
    </button>
    <div class="wf-status-grid" id="wfStatusGrid">
        <?php foreach ($allStatusesA as $s): ?>
        <div class="wf-status-card<?= ((int)$s['is_active'] === 0) ? ' inactive' : '' ?>" data-id="<?= (int)$s['id'] ?>">
            <div class="wf-status-color" style="background:<?= htmlspecialchars($s['color']) ?>">
                <span class="material-icons"><?= htmlspecialchars($s['icon']) ?></span>
            </div>
            <div class="wf-status-info">
                <div class="wf-status-name"><?= htmlspecialchars($s['name']) ?></div>
                <div class="wf-status-slug"><?= htmlspecialchars($s['slug']) ?></div>
                <div class="wf-status-flags">
                    <?= (int)$s['is_initial'] ? '● Inicial ' : '' ?>
                    <?= (int)$s['is_final']   ? '■ Final '   : '' ?>
                    <?= (int)$s['is_active']  ? '' : '✕ Inativo' ?>
                </div>
            </div>
            <div class="wf-status-actions">
                <button class="wf-btn wf-edit-status" data-id="<?= (int)$s['id'] ?>"
                    data-slug="<?= htmlspecialchars($s['slug'],ENT_QUOTES) ?>"
                    data-name="<?= htmlspecialchars($s['name'],ENT_QUOTES) ?>"
                    data-color="<?= htmlspecialchars($s['color'],ENT_QUOTES) ?>"
                    data-icon="<?= htmlspecialchars($s['icon'],ENT_QUOTES) ?>"
                    data-initial="<?= (int)$s['is_initial'] ?>"
                    data-final="<?= (int)$s['is_final'] ?>"
                    data-active="<?= (int)$s['is_active'] ?>"
                    data-roles="<?= htmlspecialchars($s['allowed_roles']??'[]',ENT_QUOTES) ?>"
                    title="Editar">
                    <span class="material-icons">edit</span>
                </button>
                <?php if ((int)$s['is_active'] === 1): ?>
                <button class="wf-btn wf-toggle-status btn-toggle-state" data-id="<?= (int)$s['id'] ?>" data-active="1" data-state="active" title="Desativar">
                    <span class="material-icons">visibility_off</span>
                </button>
                <?php else: ?>
                <button class="wf-btn wf-toggle-status btn-toggle-state" data-id="<?= (int)$s['id'] ?>" data-active="0" data-state="inactive" title="Ativar">
                    <span class="material-icons">visibility</span>
                </button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="wf-section">
    <h3><span class="material-icons" style="color:var(--custom-primary,#2f86d3)">account_tree</span> Transições permitidas</h3>
    <button class="wf-add-btn" id="wfAddTransBtn">
        <span class="material-icons">add</span> Nova transição
    </button>
    <table class="wf-transition-table">
        <thead>
            <tr>
                <th>De</th>
                <th>Para</th>
                <th>Roles permitidas</th>
                <th></th>
            </tr>
        </thead>
        <tbody id="wfTransBody">
            <?php foreach ($transitions as $tr): ?>
            <tr data-id="<?= (int)$tr['id'] ?>">
                <td><strong><?= htmlspecialchars($tr['from_slug']) ?></strong></td>
                <td><?= htmlspecialchars($tr['to_slug']) ?></td>
                <td>
                    <div class="wf-roles-tags">
                    <?php
                    $roles = json_decode((string)$tr['allowed_roles'], true) ?: array();
                    foreach ($roles as $r): ?>
                        <span class="wf-role-tag role-<?= htmlspecialchars($r) ?>"><?= htmlspecialchars($r) ?></span>
                    <?php endforeach; ?>
                    </div>
                </td>
                <td>
                    <button class="wf-btn wf-del-trans" data-id="<?= (int)$tr['id'] ?>" title="Remover">
                        <span class="material-icons">delete</span>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Modal: Status -->
<div class="wf-modal-overlay" id="wfStatusModal">
    <div class="wf-modal">
        <div class="wf-modal-head">
            <h3 id="wfStatusModalTitle">Novo Status</h3>
            <button class="wf-modal-close" id="wfStatusModalClose">×</button>
        </div>
        <div class="wf-modal-body">
            <input type="hidden" id="wfStatusId" value="0">
            <div class="wf-field-row">
                <div class="wf-field">
                    <label>Slug (identificador único)</label>
                    <input type="text" id="wfStatusSlug" placeholder="em_andamento" maxlength="50">
                </div>
                <div class="wf-field">
                    <label>Nome de exibição</label>
                    <input type="text" id="wfStatusName" placeholder="Em Andamento" maxlength="80">
                </div>
            </div>
            <div class="wf-field-row">
                <div class="wf-field">
                    <label>Cor (hex)</label>
                    <input type="color" id="wfStatusColor" value="#3b82f6">
                </div>
                <div class="wf-field">
                    <label>Ícone Material</label>
                    <input type="text" id="wfStatusIcon" placeholder="pending" maxlength="50">
                </div>
            </div>
            <div class="wf-field">
                <label>Roles que podem mover para este status</label>
                <div class="wf-roles-checks">
                    <label><input type="checkbox" class="wf-role-chk" value="admin"> Admin</label>
                    <label><input type="checkbox" class="wf-role-chk" value="tecnico"> Técnico</label>
                    <label><input type="checkbox" class="wf-role-chk" value="usuario"> Usuário</label>
                </div>
            </div>
            <div class="wf-field-row">
                <div class="wf-field">
                    <label>Ordem</label>
                    <input type="number" id="wfStatusOrder" value="10" min="0" max="999">
                </div>
                <div class="wf-field" style="display:flex;gap:14px;align-items:flex-end;padding-bottom:4px">
                    <label style="margin:0;display:flex;align-items:center;gap:5px">
                        <input type="checkbox" id="wfStatusInitial"> Status inicial
                    </label>
                    <label style="margin:0;display:flex;align-items:center;gap:5px">
                        <input type="checkbox" id="wfStatusFinal"> Status final
                    </label>
                </div>
            </div>
        </div>
        <div class="wf-modal-footer">
            <button class="wf-cancel-btn" id="wfStatusModalCancel">Cancelar</button>
            <button class="wf-save-btn" id="wfStatusSave">Salvar</button>
        </div>
    </div>
</div>

<!-- Modal: Transição -->
<div class="wf-modal-overlay" id="wfTransModal">
    <div class="wf-modal">
        <div class="wf-modal-head">
            <h3>Nova Transição</h3>
            <button class="wf-modal-close" id="wfTransModalClose">×</button>
        </div>
        <div class="wf-modal-body">
            <div class="wf-field-row">
                <div class="wf-field">
                    <label>Status de origem</label>
                    <select id="wfTransFrom">
                        <?php foreach ($allStatusesA as $s): ?>
                        <option value="<?= htmlspecialchars($s['slug'],ENT_QUOTES) ?>"><?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['slug']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="wf-field">
                    <label>Status de destino</label>
                    <select id="wfTransTo">
                        <?php foreach ($allStatusesA as $s): ?>
                        <option value="<?= htmlspecialchars($s['slug'],ENT_QUOTES) ?>"><?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['slug']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="wf-field">
                <label>Roles que podem realizar esta transição</label>
                <div class="wf-roles-checks">
                    <label><input type="checkbox" class="wf-trans-role-chk" value="admin" checked> Admin</label>
                    <label><input type="checkbox" class="wf-trans-role-chk" value="tecnico" checked> Técnico</label>
                    <label><input type="checkbox" class="wf-trans-role-chk" value="usuario"> Usuário</label>
                </div>
            </div>
        </div>
        <div class="wf-modal-footer">
            <button class="wf-cancel-btn" id="wfTransModalCancel">Cancelar</button>
            <button class="wf-save-btn" id="wfTransSave">Salvar</button>
        </div>
    </div>
</div>

<script>
(function(){
    var csrf = window.CSRF_TOKEN || '';
    var api  = '../includes/api/admin/workflow_admin.php';

    function post(data, cb) {
        data.csrf_token = csrf;
        var body = Object.keys(data).map(function(k){
            return encodeURIComponent(k) + '=' + encodeURIComponent(data[k]);
        }).join('&');
        fetch(api, { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: body })
            .then(function(r){ return r.json(); })
            .then(cb)
            .catch(function(e){ if(typeof showToast==='function') showToast('Erro de conexão.','error'); });
    }

    /* ---- Modal Status ---- */
    var statusModal  = document.getElementById('wfStatusModal');
    var statusId     = document.getElementById('wfStatusId');
    var statusSlug   = document.getElementById('wfStatusSlug');
    var statusName   = document.getElementById('wfStatusName');
    var statusColor  = document.getElementById('wfStatusColor');
    var statusIcon   = document.getElementById('wfStatusIcon');
    var statusOrder  = document.getElementById('wfStatusOrder');
    var statusInit   = document.getElementById('wfStatusInitial');
    var statusFinal  = document.getElementById('wfStatusFinal');

    document.getElementById('wfAddStatusBtn').addEventListener('click', function(){
        statusId.value = '0';
        statusSlug.value = '';
        statusName.value = '';
        statusColor.value = '#3b82f6';
        statusIcon.value = 'radio_button_unchecked';
        statusOrder.value = '10';
        statusInit.checked = false;
        statusFinal.checked = false;
        document.querySelectorAll('.wf-role-chk').forEach(function(c){ c.checked = false; });
        document.getElementById('wfStatusModalTitle').textContent = 'Novo Status';
        statusSlug.readOnly = false;
        statusModal.classList.add('active');
    });

    document.querySelectorAll('.wf-edit-status').forEach(function(btn){
        btn.addEventListener('click', function(){
            statusId.value    = btn.dataset.id;
            statusSlug.value  = btn.dataset.slug;
            statusName.value  = btn.dataset.name;
            statusColor.value = btn.dataset.color;
            statusIcon.value  = btn.dataset.icon;
            statusOrder.value = btn.dataset.sort_order || 10;
            statusInit.checked = btn.dataset.initial == '1';
            statusFinal.checked = btn.dataset.final == '1';
            var roles = JSON.parse(btn.dataset.roles || '[]');
            document.querySelectorAll('.wf-role-chk').forEach(function(c){
                c.checked = roles.indexOf(c.value) !== -1;
            });
            document.getElementById('wfStatusModalTitle').textContent = 'Editar Status';
            statusSlug.readOnly = true;
            statusModal.classList.add('active');
        });
    });

    function closeStatusModal(){ statusModal.classList.remove('active'); }
    document.getElementById('wfStatusModalClose').addEventListener('click', closeStatusModal);
    document.getElementById('wfStatusModalCancel').addEventListener('click', closeStatusModal);
    statusModal.addEventListener('click', function(e){ if(e.target===statusModal) closeStatusModal(); });

    document.getElementById('wfStatusSave').addEventListener('click', function(){
        var roles = [];
        document.querySelectorAll('.wf-role-chk:checked').forEach(function(c){ roles.push(c.value); });
        post({
            action:       statusId.value == '0' ? 'status_create' : 'status_update',
            id:           statusId.value,
            slug:         statusSlug.value,
            name:         statusName.value,
            color:        statusColor.value,
            icon:         statusIcon.value,
            sort_order:   statusOrder.value,
            is_initial:   statusInit.checked ? 1 : 0,
            is_final:     statusFinal.checked ? 1 : 0,
            allowed_roles: JSON.stringify(roles),
        }, function(d){
            if(d.success){ if(typeof showToast==='function') showToast(d.message||'Salvo!','success'); closeStatusModal(); location.reload(); }
            else { if(typeof showToast==='function') showToast(d.message||'Erro.','error'); }
        });
    });

    // Toggle ativo/inativo
    document.querySelectorAll('.wf-toggle-status').forEach(function(btn){
        btn.addEventListener('click', function(){
            post({ action: 'status_toggle', id: btn.dataset.id, active: btn.dataset.active }, function(d){
                if(d.success){ location.reload(); }
                else { if(typeof showToast==='function') showToast(d.message||'Erro.','error'); }
            });
        });
    });

    /* ---- Modal Transição ---- */
    var transModal = document.getElementById('wfTransModal');
    document.getElementById('wfAddTransBtn').addEventListener('click', function(){ transModal.classList.add('active'); });
    function closeTransModal(){ transModal.classList.remove('active'); }
    document.getElementById('wfTransModalClose').addEventListener('click', closeTransModal);
    document.getElementById('wfTransModalCancel').addEventListener('click', closeTransModal);
    transModal.addEventListener('click', function(e){ if(e.target===transModal) closeTransModal(); });

    document.getElementById('wfTransSave').addEventListener('click', function(){
        var roles = [];
        document.querySelectorAll('.wf-trans-role-chk:checked').forEach(function(c){ roles.push(c.value); });
        post({
            action:        'trans_create',
            from_slug:     document.getElementById('wfTransFrom').value,
            to_slug:       document.getElementById('wfTransTo').value,
            allowed_roles: JSON.stringify(roles),
        }, function(d){
            if(d.success){ if(typeof showToast==='function') showToast('Transição criada!','success'); closeTransModal(); location.reload(); }
            else { if(typeof showToast==='function') showToast(d.message||'Erro.','error'); }
        });
    });

    // Deletar transição
    document.querySelectorAll('.wf-del-trans').forEach(function(btn){
        btn.addEventListener('click', function(){
            confirmDialog({type:'danger',title:'Remover transição',message:'Tem certeza?'}).then(function(ok){
                if(ok) doDelete(btn.dataset.id);
            });
        });
    });

    function doDelete(id){
        post({ action: 'trans_delete', id: id }, function(d){
            if(d.success){ location.reload(); }
            else { if(typeof showToast==='function') showToast(d.message||'Erro.','error'); }
        });
    }
})();
</script>
