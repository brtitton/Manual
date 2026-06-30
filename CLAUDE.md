# GLPI — Contexto para Claude Code

## Ambiente
- PHP 8.3.30 (Laragon local) — sintaxe moderna disponível (arrow functions, typed properties, `??`, etc.)
- Servidor: `localhost/glpi` | Produção: `ti.cohab.mg.gov.br/glpi`
- CSS carregado antes dos `<style>` inline → inline sobrescreve externo (mesmo specificity)
- `custom-colors.css` aplica `button { font-size: !important }` — sempre usar `!important` para override em botões

## Padrões obrigatórios

### Botões e cores
- **Botões primários**: `background: var(--custom-gradient) !important` — nunca `#2f86d3` hardcoded
- **Cores accent**: `var(--custom-primary)` — nunca `#2f86d3` ou `var(--primary)` (sem "custom-")
- **Tamanho e fonte**: todos os botões de ação usam `font-size: 0.875rem`, `padding: 0.45rem 1rem`, `border-radius: var(--ui-radius-md)` — sem variação ad-hoc
- **Alinhamento**: barra de ações sempre alinhada à **direita** (`justify-content: flex-end`); botões secundários à esquerda do primário dentro da barra
- **Reavaliar os 4 exports** (projeto, banco, pacote, dados) a cada inclusão/alteração/remoção de arquivo, diretório, tabela ou config — restauração total não pode deixar nada de fora

### Toggle ON/OFF (ligado/desligado)
- **Modelo canônico**: componente `.perf-toggle-track` do Timeout de inatividade (commit 8226ecd)
- **Ativo/Ligado**: cor verde (`var(--custom-primary)` ou `#22c55e`) — texto "Ativado" ou "Ligado"
- **Inativo/Desligado**: cor cinza claro (`#d1d5db`) — texto "Desativado" ou "Desligado"
- **Estrutura HTML**:
  ```html
  <label class="perf-toggle">
    <input type="checkbox" class="perf-toggle-input">
    <span class="perf-toggle-track"></span>
    <span class="perf-toggle-label">Ativado</span>
  </label>
  ```
- Nunca usar `<input type="checkbox">` puro como toggle visível — sempre o componente acima

### Mensagens e confirmações
- **Mensagens**: sempre `showToast()` — NUNCA `alert()` ou `confirm()` nativo
- **Confirmações**: sempre `confirmDialog({type, title, message})` de `includes/js/confirm-dialog.js`

### Layout e componentes
- **Page header**: usar `.page-header` + `var(--custom-gradient)` — botões internos usam `rgba(255,255,255,0.2)`
- **Modais profissionais**: estrutura `kb-modal-pro` = header gradiente + body scrollável + footer fixo

## Premissas de comportamento

**Sempre:**
- Preservar padrão atual do projeto — não alterar o que não está no escopo
- Não trocar bibliotecas existentes
- Não refatorar código fora do escopo solicitado
- Mostrar apenas arquivos alterados
- Mostrar somente trechos modificados (não o arquivo inteiro)
- Fornecer comandos Linux prontos para copiar (ambiente de produção é Linux)
- Informar riscos de produção antes de aplicar qualquer mudança

**Evitar:**
- Explicações longas, teoria, tutoriais, exemplos fictícios
- Documentação automática, README, testes não solicitados
- Repetir contexto já conhecido
- Sugerir melhorias fora do escopo
- Gerar exemplos
- Múltiplas soluções alternativas

**Formato obrigatório:**
- Respostas máximas de 200 palavras
- Código antes de explicações
- Mostrar apenas diffs (trechos alterados)
- Não explicar código gerado

### Governança de CSS — regras obrigatórias
- **Seletor de container de página é exclusivo**: `.xxx-page`, `.xxx-container`, `.xxx-wrapper` (raiz da página) **só pode existir em um único arquivo CSS** — nunca em arquivos de componente
- **Antes de criar qualquer seletor novo**: rodar `grep -rn ".nome-seletor {" includes/css/` para confirmar que não existe em outro arquivo
- **Arquivos de componente** (`includes/css/components/`) **nunca definem seletores de página** — somente seus próprios componentes
- **Largura de página**: containers raiz não usam `max-width` + `margin: 0 auto` — quem controla largura é o `<main>` via `calc(100vw - 85px)`
- **Diagnóstico de CSS duplicado**: `grep -rh "^\.seletor {" includes/css/ | sort | uniq -d` encontra duplicatas entre arquivos

## Bugs recorrentes encontrados
- `isset($_POST['campo'])` → SEMPRE retorna true quando JS envia `campo=0` — usar `(int)$_POST['campo'] === 1`
- SVG `fill="currentColor"` usa CSS `color:`, não `fill:` — botões olho (eye toggle) precisam de `color:` não `fill:`
- `position: fixed` quebra com ancestral que tenha `transform` ou `will-change: transform`
- `<details>/<summary>` mostram triângulo nativo — suprimir com `summary::-webkit-details-marker { display:none }` + `summary::marker { display:none; content:'' }`
- Modal com `overflow: hidden` bloqueia scroll → usar `overflow-y: auto` no body interno

## Arquivos CSS — ordem de carregamento (kb.php)
`custom-colors.css` → `home.css` → `theme.css` → `page-header.css` → `kb_admin.css` → `<style>` inline
Inline vem por último → sempre precisa de `!important` para ser sobrescrito por CSS externo

## APIs KB existentes
- `includes/api/kb/upload_anexo.php` — upload de arquivo para artigo (POST: article_id, file, csrf_token)
- `includes/api/kb/deletar_anexo.php` — deletar anexo (POST: attachment_id, csrf_token) [criado nesta sessão]
- `includes/api/kb/visualizar_artigo.php?id=X&admin=1` — retorna artigo com attachments[]
- `includes/api/admin/admin_module_detail_inventory.php` — inventário módulo×banco×arquivos [criado nesta sessão]
- `includes/api/admin/admin_database_export.php?action=list` — lista SQLs exportados [criado nesta sessão]

## Classes PHP importantes
- `ModuleDetailInventory` — mapeia módulos → tabelas (detecta SELECT/INSERT/etc.) + arquivos [criada nesta sessão]
- `ModuleMapper` — resolve path → módulo usando `includes/config/module_registry.json`
- `DatabaseUsageInventory` — inventário tabela×arquivo (pré-existente)

## JS — padrões
- `escapeHtml()` disponível globalmente em `admin_server_check.js` via helper importado
- `appendCsrf(formData)` — helper para adicionar CSRF em requests KB
- `window.CSRF_TOKEN` — disponível em todas as páginas admin/kb
- `switchTab()` em `kb-admin.js` — suporta `.kb-nav-tab` (novo) e `.admin-kb-tab` (legado)

## Módulo de Personalização
- `profile.php` tinha event listeners duplicados (inline + `profile-customization.js`) → guard `if (!window.PersonalizacaoModals)`
- `modals-personalizacao.css` criado para separar CSS dos modais de personalização (estava só em `profile.css`)
- Login (`Index.php`) agora inclui `custom-colors.css` e `toast.js`

## Estrutura KB Admin (kb.php?admin=1)
- Tabs modernos: `.kb-nav-shell` > `.kb-nav-tabs` > `.kb-nav-tab` + `.kb-nav-panels` > `.kb-nav-panel`
- `switchTab('articles'|'categories'|'applications')` — carrega dados via fetch
- Modais: `#article-modal`, `#category-modal`, `#application-modal` — todos com estrutura `kb-modal-pro`
- Anexos no modal: só aparecem ao editar (artigo com ID) — upload via `upload_anexo.php` após salvar
