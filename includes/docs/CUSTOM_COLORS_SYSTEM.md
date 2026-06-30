# Sistema de Cores Personalizadas GLPI

## 📋 Visão Geral

Sistema implementado que permite ao usuário escolher a cor do tema visual em **TODO o sistema GLPI** através do perfil.

## 🎯 O Que Muda de Cor

### ✅ Page Headers (Cabeçalhos)
- **Fundo**: Gradiente da cor escolhida
- **Texto**: Branco (sempre)
- **Onde**: Todas as páginas do sistema

### ✅ Sidebar - Itens Ativos
- **Fundo da sidebar**: Branco (mantido original)
- **Texto normal**: Preto (mantido original)
- **Item ATIVO**: Fundo da cor escolhida
- **Hover**: Fundo da cor escolhida

## 🎨 10 Cores Disponíveis

| Cor | Hex | Preview |
|-----|-----|---------|
| Azul | #2f86d3 | 🔵 |
| Verde | #2a8c62 | 🟢 |
| Roxo | #6b52a0 | 🟣 |
| Vermelho | #a84455 | 🔴 |
| Escuro | #2c3d52 | ⚫ |
| Laranja | #e67e22 | 🟠 |
| Ciano | #17a2b8 | 🔷 |
| Rosa | #e91e63 | 🌸 |
| Verde-Água | #009688 | 💚 |
| Índigo | #3f51b5 | 💙 |

## 📂 Arquivos Principais

- `includes/css/custom-colors.css` - Variáveis CSS
- `includes/js/custom-colors.js` - 10 esquemas de cores
- `profile.php` - Seletor visual (paleta)

## 🚀 Como Usar

1. Acesse **Perfil** no menu
2. Clique no ícone 🎨 (paleta)
3. Escolha uma cor
4. Navegue pelo sistema - tudo atualiza automaticamente

## 💾 Persistência

- Salvo em `localStorage` do navegador
- Chave: `glpi-banner-color`
- Sincroniza entre abas abertas

## 🔧 Adicionar em Nova Página

```html
<!-- No <head>, após material-icons -->
<link rel="stylesheet" href="includes/css/custom-colors.css?v=20260603" />

<!-- Antes do theme.js -->
<script src="includes/js/custom-colors.js?v=20260603"></script>
```

## 🎯 Usar no CSS

```css
.meu-elemento {
    background: var(--custom-gradient);
    color: var(--custom-primary);
    border: 2px solid var(--custom-primary-dark);
}
```

## ✅ Páginas Integradas

home.php | admin.php | chamados.php | openticket.php | users.php | notify.php | analytic.php | kb.php | kb_v2.php | kb_analytics.php | profile.php | system_modular_update.php

---

**Versão**: 2.0 (10 cores)  
**Data**: 03/06/2026
