# Premissas de Padronizacao do Projeto

Este documento define uma premissa permanente do projeto GLPI: toda nova funcionalidade, ajuste visual, tela, componente, API administrativa ou fluxo operacional deve respeitar a padronizacao geral do sistema.

## 1. Regra principal

Tudo que tiver relacionamento com o projeto deve ser salvo dentro do proprio projeto, em estrutura clara e rastreavel.

Exemplos:

- SQL estrutural: `database/migrations`.
- Documentacao tecnica: `includes/config` ou `docs`, conforme o tipo do documento.
- Scripts Linux/operacionais: `includes/config`.
- Assets, CSS e JS: diretorios ja existentes do projeto.

Nao criar arquivos tecnicos soltos fora do projeto quando eles forem necessarios para operacao, manutencao, auditoria, atualizacao ou implantacao.

## 2. Padronizacao visual obrigatoria

Sempre que uma tela for criada ou alterada, revisar e manter padrao em:

- Icones.
- Botoes.
- Localizacao dos botoes.
- Sequencia logica dos botoes.
- Cores.
- Fonte.
- Tamanho de fonte.
- Cor de fundo.
- Menus.
- Submenus.
- Accordions.
- Cabecalhos.
- Cards.
- Grids.
- Tabelas.
- Campos de formulario.
- Mensagens de alerta, sucesso, erro e confirmacao.
- Nomenclatura de menus, titulos, subtitulos e botoes.

## 3. Hierarquia e comportamento

- Usar o padrao de accordions administrativos ja aprovado para telas complexas.
- Evitar botoes desalinhados, tamanhos diferentes ou sequencia visual confusa.
- Manter os botoes de acao no mesmo local esperado pelo usuario.
- Em fluxos com etapas, respeitar a ordem natural da operacao.
- Em modulos administrativos, priorizar listas/grids como painel principal e formularios em modal, drawer ou area expansivel quando fizer sentido.

## 4. Padrao de cores e tema

- Usar tokens globais de tema sempre que existirem.
- Evitar introduzir novos azuis, verdes, fundos ou tons isolados sem necessidade.
- Quando o usuario escolher um esquema de cor, a interface deve aplicar tons coerentes em icones, fundos leves, headers, botoes e elementos de apoio.
- Manter contraste adequado em modo claro, escuro e acessibilidade.

## 5. Padrao de nomenclatura

Usar nomes consistentes em todo o projeto.

Exemplos:

- `Analytics`, e nao variacoes como `Analty` ou `Analticy`.
- `Base de Conhecimento`, com a mesma escrita em menus, botoes e titulos.
- `Painel de Administracao`, com a mesma escrita em todas as telas.
- `Exportacao de Projeto/Banco de Dados`, quando a funcionalidade envolver ambos.

## 6. Banco de dados

- Toda alteracao estrutural deve gerar arquivo `.sql` em `database/migrations`.
- O padrao oficial e `utf8mb4 COLLATE utf8mb4_general_ci`.
- Nao alterar charset/collation da producao por diferenca falsa em comparadores.
- Comparadores de banco devem separar ajustes seguros de itens destrutivos ou de alto risco.

## 7. Desenvolvimento e revisao

Antes de finalizar uma alteracao, revisar:

- Se a tela segue o padrao visual existente.
- Se os botoes estao no local correto e com tamanhos consistentes.
- Se icones estao proporcionais.
- Se menus/submenus e accordions seguem o mesmo comportamento.
- Se nomes e textos estao padronizados.
- Se arquivos do projeto foram salvos dentro da estrutura correta.
- Se a alteracao precisa de migration em `database/migrations`.

Esta premissa deve ser considerada em qualquer proxima etapa de melhoria do projeto.
