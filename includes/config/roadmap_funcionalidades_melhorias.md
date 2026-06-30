# Roadmap de funcionalidades e melhorias tecnicas

Atualizado em: 24/05/2026

Este arquivo registra o que ja foi implementado no projeto e o que ainda pode ser evoluido nas proximas etapas.

## Implementado

### Atualizacao consolidada em 24/05/2026

- [x] Tela de SLA em Chamados redesenhada no padrao atual do Painel de Administracao.
- [x] Painel de SLA modularizado em `includes/partials/admin_sla_panel.php`.
- [x] Classe central de permissoes criada em `includes/classes/Permissions.php`.
- [x] `security.php` integrado a classe central de permissoes.
- [x] Protecao direta por `.htaccess` adicionada em diretorios sensiveis: `backup`, `database`, `docs` e `includes/exports`.
- [x] Perfil `dev/desenvolvedor/developer` consolidado como perfil tecnico superior.
- [x] Check Servidor restaurado e organizado por accordions.
- [x] Exportacoes Tecnicas organizadas por subaccordions.
- [x] Comparacao de bases `.sql`/`.zip` implementada com geracao de SQL conservador.
- [x] Inventario de uso de tabelas/campos no projeto implementado.
- [x] Fluxo de Atualizacao de Sistema implementado com pacote oficial, checksums, analise, ciclo seguro, ambiente controlado, manutencao e retorno.
- [x] Calendario operacional de feriados/recessos implementado.
- [x] Relatorio de horarios de acesso implementado como tarefa agendada.
- [x] Formulario dinamico evoluido com grid de usuarios e campo mes/ano.
- [x] Controle de visibilidade de tipos de solicitacao por grupo/usuario implementado.
- [x] Chamados sigilosos implementados com restricao por grupo `CS`.

### Base de Conhecimento

- Ajuste da listagem de artigos abaixo da pesquisa na tela `base_conhecimento/home_kb.php`.
- Controle de acoes por perfil:
  - Usuario comum visualiza apenas status e consulta.
  - Admin pode incluir, editar e excluir.
- Ajuste do filtro por categoria para atualizar corretamente a grid de artigos.
- Tela de entrada da Base de Conhecimento alinhada ao layout geral do sistema, com menu lateral e padrao visual do projeto.
- Integracao com abertura de chamados:
  - Na etapa 3 do `openticket.php`, o usuario ve o botao de Base de Conhecimento quando houver artigos relacionados.
  - Botao fica inativo quando nao houver artigo.
  - Consulta em grid com Artigo, Titulo e Status.

### Abertura e acompanhamento de chamados

- Ajuste de upload de anexos para permitir PDF.
- Inclusao de area de arrastar e soltar arquivos nos anexos.
- Melhorias de responsividade mobile nos anexos.
- Inclusao do botao Voltar na primeira etapa de abertura de chamado.
- Apos enviar o chamado com sucesso, retorno para `home.php`.
- Ajuste no rodape/faixa inferior para reduzir espessura.
- Ajuste visual da coluna Tempo na grid de chamados.
- Inclusao de modo compacto/confortavel na grid de chamados.
- Simplificacao da coluna Tempo para priorizar:
  - Estado do SLA.
  - Vencido ou nao vencido.
  - Data de abertura do chamado.
- Ajuste de altura das linhas em modo compacto.
- Inclusao da data de abertura em Detalhes da Solicitacao antes do Tipo.
- Ajustes para a grid nao entrar por baixo da tela.
- Implementado SLA configuravel por tipo de chamado e prioridade, com prazo exibido na coluna Tempo.

### Usuarios

- Reformulacao visual do formulario `users.php` e `users.js`.
- Ajuste dos campos:
  - Concorda envio telefone pessoal.
  - Concorda envio email pessoal.
  - Perfil interno.
- Recuperacao dos campos ao editar pelo administrador.
- Restricao para usuario comum nao alterar:
  - Usuario.
  - Perfil interno.
  - Grupo.
- Ajuste de tamanho dos campos de e-mail.
- Reducao dos campos de telefone.
- Mascara e validacao visual para CPF, telefone e e-mail.

### Admin e agendamento de tarefas

- Criada funcionalidade de Agendamento de Tarefas no painel administrativo.
- Criada tabela `scheduled_tasks`.
- Criadas tarefas padrao:
  - Relatorio semanal de chamados.
  - Backup semanal dos dados.
  - Resumo diario de chamados abertos.
  - Relatorio mensal da Base de Conhecimento.
  - Relatorio semanal de auditoria.
  - Oportunidades semanais para KB.
- Ajuste visual profissional do grid de tarefas.
- Ajuste do texto sobreposto no grid.
- Inclusao de campo de destinatarios de e-mail nas tarefas.
- Envio de relatorios agendados por e-mail usando a configuracao existente de SMTP do projeto.
- Criada configuracao administrativa de SLA por tipo/prioridade dentro de Chamados.
- Criado roteiro Linux em:

```text
includes/config/agendamento_tarefas_linux.md
```

### Auditoria

- Criada funcionalidade de Auditoria do Sistema somente para admin.
- Registro de eventos relevantes do sistema.
- Tela de auditoria com cards de resumo.
- Filtros por:
  - Busca livre.
  - Acao.
  - Entidade.
  - Usuario.
  - Criticidade.
  - IP.
  - Data inicial.
  - Data final.
- Paginacao com Carregar mais.
- Detalhes tecnicos expansivos por registro.
- Ajuste visual da distribuicao dos filtros.
- Exportacao da auditoria em:
  - Excel via CSV.
  - TXT.
- Exportacao respeitando os filtros aplicados na tela.

### Analytics e Extracao de Dados

- Ajuste visual da funcionalidade de Extracao de Dados dentro do Analytics.
- Inclusao de outras bases/tabelas na extracao.
- Listagem de tabelas existentes.
- Correcao de erro na extracao de dados.
- Ajuste de escopo:
  - Usuario comum deve visualizar apenas suas proprias informacoes.
  - Admin visualiza todos os dados.
- Inclusao de botao Voltar no modulo.

### Perfil e navegacao

- Inclusao de botao Voltar no Painel de Administracao.
- Ajuste de posicao do botao Voltar para seguir o padrao do sistema.
- Inclusao de botao Voltar em `profile.php`.

### E-mail

- Ajuste no envio de e-mail ao solicitante para preencher:
  - Status.
  - Prioridade.
  - Responsavel.
- Reaproveitamento da configuracao existente em `includes/config/email_config.php`.

### Tema escuro

- Ajustes gerais de contraste para tema escuro.
- Melhoria de leitura com textos claros em areas escuras.
- Ajustes especificos em telas administrativas, auditoria, analytics, grids e formularios.

### Seguranca e infraestrutura

- Varredura inicial do projeto para boas praticas de seguranca.
- Inclusao de debug controlado para aparecer no console/F12.
- Remocao/substituicao de acessos externos para bibliotecas, usando arquivos locais.
- Ajustes em arquivos CSS locais para reduzir dependencias externas.
- Revisao de visualizacao de anexos, principalmente PDF.

## Pendencias e proximas melhorias sugeridas

### Chamados

- Criar filtros adicionais na grid de chamados:
  - Tipo de solicitacao.
  - Usuario solicitante.
  - Responsavel.
  - Periodo de abertura.
  - Status agrupado.
- Criar visao salva de filtros por usuario/admin.
- Criar exportacao da grid de chamados para Excel/CSV.
- Criar painel de SLA com indicadores por tipo de solicitacao.
- Criar alerta visual/relatorio para chamados proximos do vencimento do SLA.
- Criar historico de alteracao de regra de SLA por tipo/prioridade.
- Melhorar historico individual do chamado, exibindo linha do tempo:
  - Criacao.
  - Alteracao de status.
  - Responsavel.
  - Comentarios.
  - Anexos.
  - E-mails enviados.

### Base de Conhecimento

- Criar indicador de artigos mais acessados.
- Criar indicador de artigos que resolveram chamados.
- Permitir ao usuario avaliar artigo como util/nao util.
- Criar fluxo para sugerir artigo a partir de chamados recorrentes.
- Criar revisao periodica de artigos desatualizados.

### Auditoria

- Criar tela de detalhes dedicada para um evento de auditoria.
- Criar exportacao em XLSX real, se o servidor tiver biblioteca adequada.
- Criar retencao configuravel de logs antigos.
- Criar alertas para eventos criticos:
  - Exclusao de usuario.
  - Exclusao de chamado.
  - Muitas falhas de login.
  - Alteracao de perfil.
- Criar relatorio agendado de eventos criticos somente.

### Agendamento de Tarefas

- Criar historico detalhado de execucoes por tarefa.
- Criar tela para visualizar logs de execucao.
- Permitir anexar multiplos relatorios no mesmo e-mail.
- Criar tarefa de limpeza de arquivos temporarios antigos.
- Criar tarefa de backup com compactacao `.zip` ou `.tar.gz`.
- Criar tarefa de checagem de chamados agendados para reabrir automaticamente via cron no Linux.

### Analytics

- Melhorar filtros por tipo de solicitacao e usuario.
- Criar dashboards por perfil:
  - Admin.
  - Tecnico.
  - Usuario comum.
- Criar comparativos mensais.
- Criar graficos de tendencia:
  - Chamados abertos.
  - Chamados fechados.
  - Tempo medio de atendimento.
  - Tipos mais recorrentes.
- Criar exportacao padronizada dos dashboards.

### Usuarios e perfis

- Criar matriz de permissoes por perfil.
- Separar permissoes finas:
  - Ver chamados.
  - Assumir chamados.
  - Excluir chamados.
  - Administrar usuarios.
  - Administrar Base de Conhecimento.
  - Ver Analytics.
  - Ver Auditoria.
- Criar log de alteracoes cadastrais por usuario.

### Anexos

- Padronizar limite de tamanho por tipo de arquivo.
- Criar preview de PDF embutido mais robusto.
- Criar validacao de MIME type no servidor.
- Criar rotina de limpeza de anexos orfaos.
- Criar armazenamento organizado por ano/mes/chamado.

### Seguranca

- Revisar todas as rotas PHP para garantir:
  - Controle de sessao.
  - Controle de perfil.
  - CSRF em POST.
  - SQL com prepared statements.
  - Validacao de upload.
  - Sanitizacao de saida HTML.
- Criar politica de senha.
- Criar bloqueio temporario apos muitas tentativas de login.
- Criar cabecalhos HTTP de seguranca.
- Criar log de tentativas de acesso negado.
- Criar revisao para compatibilidade total com Linux, evitando caminhos Windows.

### Operacao em Linux

- Configurar cron de tarefas agendadas conforme `agendamento_tarefas_linux.md`.
- Validar permissoes de escrita em:
  - `includes/exports`
  - `includes/logs`
  - `backup/scheduled`
  - `uploads`
- Validar SMTP em producao.
- Validar timezone do PHP, MySQL/MariaDB e sistema operacional.
- Validar upload e preview de PDF no servidor Linux.

## Observacoes

- As funcionalidades administrativas sensiveis devem permanecer restritas a perfil `admin`.
- Usuario comum deve acessar apenas seu proprio escopo de informacoes.
- Sempre que possivel, novas funcionalidades devem reaproveitar o padrao visual ja aplicado em Usuarios, Auditoria, Analytics e Agendamento de Tarefas.
- Evitar dependencias externas via CDN; priorizar arquivos locais dentro do projeto.
- Sempre que houver alteracao estrutural em tabelas, registrar tambem um arquivo `.sql` em `database/migrations`.
