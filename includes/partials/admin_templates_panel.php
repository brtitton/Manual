<?php
/* Admin partial — Templates de Resposta Rápida (+ mensagens de Abertura) */
$_tplTicketTypes = array();
try {
    if (!isset($_perfConn) || !($_perfConn instanceof PDO)) {
        require_once __DIR__ . '/../config/database.php';
        $_perfConn = (new Database())->getConnection();
    }
    foreach ($_perfConn->query("SELECT id, name FROM ticket_types WHERE is_active = 1 ORDER BY name ASC") as $_tt) {
        $_tplTicketTypes[] = $_tt;
    }
} catch (Throwable $e) {}
?>
<div class="ticket-types-header">
    <h2>Templates de Resposta Rápida</h2>
    <button class="btn-add-type" id="btnAddTemplate" type="button">
        <span class="material-symbols-outlined">add</span> Novo Template
    </button>
</div>

<div id="templatesList" style="margin-top:16px;"></div>

<!-- Modal template -->
<div id="templateModal" class="modal-overlay" style="display:none;">
    <div class="modal-content" style="max-width:560px;">
        <div class="modal-header" style="background:var(--custom-gradient);color:#fff;padding:16px 20px;border-radius:12px 12px 0 0;display:flex;align-items:center;justify-content:space-between;">
            <h3 id="templateModalTitle" style="margin:0;font-size:var(--text-lg,1rem);">Novo Template</h3>
            <button onclick="closeTplModal()" style="background:none;border:none;color:#fff;cursor:pointer;font-size:1.375rem;line-height:1;">&times;</button>
        </div>
        <div style="padding:20px;">
            <input type="hidden" id="tplId" value="">
            <div style="margin-bottom:14px;">
                <label class="modal-form-label">Título <span class="modal-form-required">*</span></label>
                <input type="text" id="tplTitulo" class="form-control modal-form-input" placeholder="Ex: Aguardando retorno do usuário">
            </div>
            <div style="margin-bottom:14px;">
                <label class="modal-form-label">Tipo</label>
                <select id="tplTipo" onchange="tplToggleTicketType()" class="modal-form-input" style="background:var(--color-surface-muted,#f8fafc);">
                    <option value="geral">Geral (resposta do técnico)</option>
                    <option value="fechamento">Fechamento</option>
                    <option value="aguardando">Aguardando</option>
                    <option value="pendente">Pendente</option>
                    <option value="abertura">Abertura — ajuda o usuário a preencher</option>
                </select>
            </div>
            <div id="tplTicketTypeRow" style="margin-bottom:14px;display:none;">
                <label class="modal-form-label">Aplicar ao tipo de chamado <small style="color:var(--color-text-subtle,#9ca3af);font-weight:400">— deixe "Todos" para virar um chip global</small></label>
                <select id="tplTicketType" class="modal-form-input" style="background:var(--color-surface-muted,#f8fafc);">
                    <option value="">Todos (chip global)</option>
                    <?php foreach ($_tplTicketTypes as $_tt): ?>
                    <option value="<?= (int)$_tt['id'] ?>"><?= htmlspecialchars($_tt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="margin-bottom:20px;">
                <label class="modal-form-label">Conteúdo <span class="modal-form-required">*</span></label>
                <textarea id="tplConteudo" rows="5" placeholder="Texto da resposta…" class="modal-form-input" style="resize:vertical;"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button onclick="closeTplModal()" class="modal-footer-btn modal-footer-btn-cancel">Cancelar</button>
                <button onclick="saveTpl()" class="modal-footer-btn modal-footer-btn-save">Salvar</button>
            </div>
        </div>
    </div>
</div>

<style>
/* Modal auto-contido (admin.php não carrega o CSS de .modal-overlay/.modal-content).
   Escopo por #templateModal — mesmo padrão do painel de webhooks. */
#templateModal.modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 6000;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: rgba(15, 23, 42, .48);
    backdrop-filter: blur(3px);
}
#templateModal .modal-content {
    background: var(--card, #fff);
    border-radius: 12px;
    box-shadow: 0 24px 70px rgba(15, 23, 42, .28);
    width: 95%;
    max-height: min(90vh, 760px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
#templateModal .modal-header { flex-shrink: 0; }
#templateModal .modal-content > div:last-child { overflow-y: auto; }
</style>

<script>
(function(){
    var API = 'includes/api/chamados/v2_templates.php';
    var TIPOS = {geral:'Geral',fechamento:'Fechamento',aguardando:'Aguardando',pendente:'Pendente',abertura:'Abertura (ajuda na abertura)'};

    // Mostra o seletor de tipo de chamado só quando o template é de "abertura"
    window.tplToggleTicketType = function(){
        var isAb = document.getElementById('tplTipo').value === 'abertura';
        document.getElementById('tplTicketTypeRow').style.display = isAb ? '' : 'none';
    };

    function loadTemplates(){
        var el = document.getElementById('templatesList');
        if(!el) return;
        fetch(API+'?action=list&all=1&csrf_token='+encodeURIComponent(window.CSRF_TOKEN||''))
        .then(function(r){return r.json();})
        .then(function(json){
            if(!json.success||!json.data.length){
                el.innerHTML='<p class="adm-subtle" style="text-align:center;padding:20px;">Nenhum template cadastrado.</p>';
                return;
            }
            var groups = {};
            json.data.forEach(function(t){ if(!groups[t.tipo]) groups[t.tipo]=[]; groups[t.tipo].push(t); });
            var html='';
            Object.keys(groups).forEach(function(tipo){
                html+='<div style="margin-bottom:20px;">'
                    +'<div class="adm-group-label">'+TIPOS[tipo]+'</div>';
                groups[tipo].forEach(function(t){
                    html+='<div class="tpl-item '+(t.ativo?'tpl-active':'tpl-inactive')+'">'
                        +'<div style="flex:1;">'
                        +'<div class="tpl-item-title">'+escHtml(t.titulo)+'</div>'
                        +'<div class="tpl-item-preview">'+escHtml(t.conteudo.substring(0,120))+(t.conteudo.length>120?'…':'')+'</div>'
                        +'</div>'
                        +'<div style="display:flex;gap:6px;flex-shrink:0;">'
                        +'<button onclick="editTpl('+JSON.stringify(t)+')" class="tpl-btn">Editar</button>'
                        +'<button onclick="deleteTpl('+t.id+')" class="tpl-btn tpl-btn-danger">Remover</button>'
                        +'</div></div>';
                });
                html+='</div>';
            });
            el.innerHTML=html;
        });
    }

    function escHtml(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

    window.openTplModal = function(){ document.getElementById('tplId').value=''; document.getElementById('tplTitulo').value=''; document.getElementById('tplConteudo').value=''; document.getElementById('tplTipo').value='geral'; document.getElementById('tplTicketType').value=''; tplToggleTicketType(); document.getElementById('templateModalTitle').textContent='Novo Template'; document.getElementById('templateModal').style.display='flex'; };
    window.closeTplModal= function(){ document.getElementById('templateModal').style.display='none'; };
    window.editTpl = function(t){ document.getElementById('tplId').value=t.id; document.getElementById('tplTitulo').value=t.titulo; document.getElementById('tplConteudo').value=t.conteudo; document.getElementById('tplTipo').value=t.tipo; document.getElementById('tplTicketType').value=(t.ticket_type_id||''); tplToggleTicketType(); document.getElementById('templateModalTitle').textContent='Editar Template'; document.getElementById('templateModal').style.display='flex'; };

    window.saveTpl = function(){
        var id=document.getElementById('tplId').value;
        var fd=new FormData();
        fd.append('action', id?'update':'create');
        fd.append('csrf_token', window.CSRF_TOKEN||'');
        if(id) fd.append('id',id);
        fd.append('titulo',   document.getElementById('tplTitulo').value.trim());
        fd.append('conteudo', document.getElementById('tplConteudo').value.trim());
        fd.append('tipo',     document.getElementById('tplTipo').value);
        fd.append('ticket_type_id', document.getElementById('tplTicketType').value);
        fd.append('ativo','1');
        fetch(API,{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN||''}})
        .then(function(r){return r.json();})
        .then(function(json){
            if(json.success){ closeTplModal(); loadTemplates(); if(window.showToast) showToast('Template salvo!','success'); }
            else if(window.showToast) showToast(json.message||'Erro.','error');
        });
    };

    window.deleteTpl = function(id){
        confirmDialog({type:'danger',title:'Remover template',message:'Remover este template?'}).then(function(ok){
            if(!ok) return;
            var fd=new FormData(); fd.append('action','delete'); fd.append('id',id); fd.append('csrf_token',window.CSRF_TOKEN||'');
            fetch(API,{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':window.CSRF_TOKEN||''}})
            .then(function(r){return r.json();})
            .then(function(json){ if(json.success){ loadTemplates(); if(window.showToast) showToast('Removido.','success'); } });
        });
    };

    var btnAdd = document.getElementById('btnAddTemplate');
    if(btnAdd) btnAdd.addEventListener('click', openTplModal);

    loadTemplates();
})();
</script>
