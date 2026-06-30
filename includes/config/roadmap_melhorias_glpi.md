# Roadmap de Melhorias do GLPI 2026

Documento de acompanhamento das funcionalidades ja implementadas, melhorias tecnicas em andamento e proximas evolucoes recomendadas para o projeto.

Atualizado em: 2026-05-24

Legenda:

- `[x]` Realizado.
- `[~]` Parcialmente implementado ou em evolucao.
- `[ ]` Pendente.

## 0. Atualizacao de Status - 2026-05-24

### Realizado nesta rodada de melhorias

- [x] Tela de SLA em Chamados reformulada visualmente para seguir o padrao atual do Painel de Administracao.
- [x] Painel de SLA extraido para partial propria em `includes/partials/admin_sla_panel.php`, iniciando a modularizacao segura do `admin.php`.
- [x] Correcao estrutural da matriz de SLA no `admin.js`, removendo uso incorreto de `colspan` nos campos Alta, Media e Baixa.
- [x] Criada classe central `includes/classes/Permissions.php` para iniciar a padronizacao de permissoes por perfil, nivel e grupo.
- [x] `includes/security.php` passou a usar a classe `Permissions` para login, admin e desenvolvedor.
- [x] Diretorios sensiveis protegidos com `.htaccess`: `backup`, `database`, `docs` e `includes/exports`.
- [x] Perfil `dev/desenvolvedor/developer` tratado como permissao superior para rotinas administrativas e tecnicas.
- [x] Agendamento de Tarefas reorganizado com a lista como area principal e formulario em painel/modal para criar ou editar.
- [x] Check Servidor restaurado e organizado em accordions tecnicos.
- [x] Exportacoes Tecnicas organizadas com subaccordions para exportacao de dados, comparacao de bancos e inventario do banco no projeto.
- [x] Atualizacao de Sistema estruturada com pacote oficial, analise de pacote, ciclo seguro, ambiente controlado, manutencao, aplicacao controlada e plano de retorno.
- [x] Geracao de pacote oficial com checksums `sha256`.
- [x] Geracao de extrato tecnico do sistema e tarefa agendada para manter manifestos de versao.
- [x] Comparacao entre bases `.sql`/`.zip` implementada para identificar diferencas de estrutura e gerar SQL conservador de ajuste.
- [x] Inventario do banco no projeto criado para mapear tabelas/campos usados no codigo.
- [x] Calendario operacional criado para feriados e recessos.
- [x] Relatorio de horarios de acesso criado como tarefa agendada.
- [x] Configuracao de banco por variavel de ambiente documentada em `includes/config/database_env.example.md`.
- [x] Formulario dinamico evoluido com campo de grid/repeticao para usuarios, data inicial, quantidade de dias e data final.
- [x] Formulario dinamico passou a suportar controle de exibicao de Assunto e Descricao Detalhada.
- [x] Formulario dinamico passou a suportar campo mes/ano para fluxo de ferias.
- [x] Tipos de solicitacao passaram a ter controle de visibilidade por grupos e usuarios autorizados.
- [x] Chamado sigiloso implementado com visibilidade restrita por grupo `CS`.
- [x] Abertura de chamado passou a exibir resumo das etapas anteriores na etapa final.
- [x] Base de Conhecimento dentro da abertura de chamado ganhou visualizacao lateral com redimensionamento e botao Voltar.

### Parcialmente realizado / ainda em evolucao

- [~] Modularizacao de `admin.php` e `admin.js`: iniciada por partials e organizacao de secoes, mas ainda falta separar completamente os blocos JS por modulo.
- [~] Seguranca completa por rota: ja existem `security.php`, CSRF, headers, auditoria e bloqueios de diretorio, mas ainda falta revisar todas as rotas antigas uma a uma.
- [~] Padronizacao visual total: varias telas foram atualizadas, mas ainda restam telas antigas e pequenos desalinhamentos para unificar.
- [~] Formularios Dinamicos como fluxo oficial: estrutura e integracao existem, mas ainda precisa homologacao completa antes de substituir todos os formularios antigos.
- [~] Atualizacao de Sistema: pacote, analise, simulacao e aplicacao controlada existem; ainda falta maturar testes automatizados completos e execucao final em ambiente Linux.

## 1. Funcionalidades Ja Implementadas

### 1.1 Base de Conhecimento

- Layout ajustado ao padrao visual do sistema.
- Integracao com o menu lateral utilizado nas telas principais.
- Listagem de categorias e artigos em grid.
- Filtro por categoria corrigido.
- Controle de permissoes por perfil:
  - Usuario comum sem acoes administrativas.
  - Admin com permissao para incluir, editar e excluir.
- Sugestao de artigos na abertura de chamados.
- Botao de Base de Conhecimento na etapa 3 da abertura de chamado.
- Visualizacao melhorada dos artigos.
- Suporte a anexos em artigos.
- Preview de PDF e imagem.
- Botoes padronizados para voltar, visualizar e baixar documento.

### 1.2 Usuarios

- Formulario visualmente reformulado.
- Layout mais profissional e responsivo.
- Mascaras e validacoes em campos como CPF, telefone e e-mail.
- Ajuste dos campos:
  - E-mail institucional.
  - E-mail pessoal.
  - Telefone.
  - Perfil interno.
  - Consentimento para envio no telefone pessoal.
  - Consentimento para envio no e-mail pessoal.
- Recuperacao correta dos campos ao editar usuario.
- Controle de edicao por perfil:
  - Admin pode alterar usuario, perfil, grupo e dados administrativos.
  - Usuario comum nao pode alterar campos administrativos.

### 1.3 Chamados

- Melhorias visuais na grid de chamados.
- Modo compacto/confortavel.
- Coluna de tempo/SLA redesenhada.
- Exibicao de:
  - Estado do SLA.
  - Data de abertura.
  - Situacao vencido/nao vencido.
- Ajustes de altura das linhas da grid.
- Ajuste de grid para melhor uso da tela.
- Data de abertura incluida nos detalhes da solicitacao.
- Upload de anexos revisado.
- Suporte a PDF em anexos.
- Visualizacao de PDF corrigida.
- Inclusao de drag and drop para anexos.
- Responsividade mobile nos campos de anexo.
- Redirecionamento para `home.php` apos envio bem-sucedido do chamado.
- Botoes Voltar adicionados em fluxos importantes.
- Ajuste de envio de e-mail ao solicitante com:
  - Status.
  - Prioridade.
  - Responsavel.

### 1.4 Painel Administrativo

- Funcionalidade de Agendamento de Tarefas criada.
- Grid de tarefas agendadas.
- Layout visual profissional para cadastro e acompanhamento das tarefas.
- Preparacao para execucao em Linux via cron.
- Funcionalidade de Check Servidor adicionada ao painel administrativo.
- Exportacao integral da base de dados em `.sql` adicionada ao Check Servidor.
- Exportacao `.sql` restrita a administradores, com arquivo gerado em `includes/exports/database_dumps`.
- Exportacao completa do diretorio do projeto adicionada ao Check Servidor.
- Exportacao do projeto restrita a administradores, com arquivo gerado em `includes/exports/project_archives`.
- Formato preferencial `.zip`, com fallback `.tar.gz` quando `ZipArchive` nao estiver disponivel.
- Check Servidor ampliado com validacoes de API interna, compactacao, cliente HTTP e espaco livre.
- Botao Voltar padronizado.
- Criacao de estrutura para auditoria.
- SLA configuravel por tipo/prioridade.
- Modulo paralelo de Formularios Dinamicos criado para administradores.
- Cadastro de formularios dinamicos por tipo/motivo, sem substituir o fluxo atual de chamados.
- Cadastro de campos dinamicos com texto, texto longo, CPF, e-mail, telefone, numero, sim/nao, select, multiacesso, data e anexo.
- Suporte inicial a campo obrigatorio, mascara, opcoes e condicao simples de exibicao.

### 1.5 Analytics

- Melhorias visuais na tela de Analytics.
- Extracao de dados reformulada.
- Inclusao de filtros por:
  - Tipo de solicitacao.
  - Usuario.
  - Setor.
- Extracao envolvendo multiplas tabelas.
- Exportacao padronizada.
- Ajuste de escopo por perfil:
  - Admin visualiza dados gerais.
  - Usuario comum deve visualizar apenas seus dados.
- Base para dashboards por perfil.

### 1.6 Auditoria

- Funcionalidade de auditoria criada.
- Acesso restrito para perfil admin.
- Filtros visuais ajustados.
- Exportacao de auditoria adicionada.
- Preparacao para registro de eventos criticos.

### 1.7 Seguranca e Infraestrutura

- Inicio da revisao de boas praticas de seguranca.
- Estrutura para controle de sessao.
- Uso de CSRF em rotas sensiveis.
- Revisao de prepared statements em pontos criticos.
- Validacao de upload.
- Sanitizacao de saida HTML em varias telas.
- Debug controlado para console/F12.
- Reducao de acessos externos.
- Bibliotecas externas substituidas por arquivos locais quando possivel.
- Ajustes para compatibilidade com Linux.
- Documento de orientacao para agendamento de tarefas em Linux.

### 1.8 Acessibilidade e Tema

- Tema claro/escuro.
- Ajustes de contraste no tema escuro.
- Controle global de acessibilidade.
- Modos de acessibilidade:
  - Normal.
  - Alto contraste.
  - Protanopia.
  - Deuteranopia.
  - Tritanopia.
- Botao de acessibilidade discreto.
- Botao pode ser arrastado.
- Posicao do botao salva no navegador.
- Botao recolhido como ponto, expandindo ao passar o mouse ou receber foco.

### 1.9 Integracoes e Automacoes

- Preparacao de fluxo com n8n.
- Planejamento e inicio da funcionalidade para chamados de alteracao de senha.
- Gatilho para envio de link de definicao de senha.
- Planejamento para armazenar senha em formato utilizavel por automacao externa.
- Preparacao para retorno do n8n no historico do chamado.

## 2. Melhorias Tecnicas em Andamento

### 2.1 Seguranca

- Revisar todas as rotas PHP para garantir:
  - Controle de sessao.
  - Controle de perfil.
  - CSRF em POST.
  - SQL com prepared statements.
  - Validacao de upload.
  - Sanitizacao de saida HTML.
- Criar politica de senha centralizada.
- Criar bloqueio temporario apos muitas tentativas de login.
- Criar cabecalhos HTTP de seguranca.
- Criar log de tentativas de acesso negado.
- Revisar permissoes por perfil em todos os modulos.

### 2.2 Compatibilidade Linux

- Validar caminhos sem dependencia de Windows.
- Validar permissoes de escrita em:
  - `includes/exports`
  - `includes/exports/database_dumps`
  - `includes/exports/project_archives`
  - `includes/logs`
  - `backup/scheduled`
  - `uploads`
- Validar extensao PHP `zip` para exportacao `.zip` do projeto ou `PharData` para fallback `.tar.gz`.
- Validar `curl` ou `allow_url_fopen` para integracoes e APIs externas.
- Validar SMTP em producao.
- Validar timezone do PHP, MySQL/MariaDB e sistema operacional.
- Validar upload e preview de PDF no servidor Linux.
- Configurar cron de tarefas agendadas.

### 2.3 Qualidade Visual

- Padronizar botoes Voltar em todos os modulos.
- Padronizar cards, grids e formularios.
- Reduzir inconsistencias entre telas antigas e novas.
- Melhorar responsividade mobile.
- Revisar contraste no tema escuro em telas internas.

## 3. Proximas Funcionalidades Recomendadas

### 3.1 Catalogo de Solicitacoes

Criar uma area administrativa para configurar tipos de solicitacao, motivos, campos obrigatorios, SLA e grupo responsavel.

Tabelas sugeridas:

- `solicitacao_tipos`
- `solicitacao_motivos`
- `solicitacao_campos`
- `solicitacao_campo_opcoes`
- `chamado_respostas_campos`

Beneficios:

- Evita criar formularios fixos no codigo.
- Permite criar tipos diferentes de chamado com facilidade.
- Facilita o caso "Usuario Novo".
- Permite configurar campos condicionais.
- Facilita integracao com n8n.

### 3.2 Formularios Dinamicos

Mecanismo paralelo criado para campos dinamicos por tipo/motivo de chamado. Proxima etapa: integrar de forma controlada ao `openticket.php` apenas para tipos marcados como dinamicos.

Campos suportados inicialmente:

- Texto.
- Texto longo.
- CPF.
- E-mail.
- Telefone.
- Numero.
- Sim/Nao.
- Selecao unica.
- Multiplas opcoes.
- Data.
- Anexo.

Recursos:

- Campo obrigatorio.
- Mascara do campo.
- Campo condicional.
- Ordem de exibicao.
- Ajuda/descricao do campo.
- Validacao por tipo.

### 3.3 Tipo de Chamado "Usuario Novo"

Implementar formulario especifico usando a estrutura dinamica.

Campos de cadastro:

- Nome.
- Cargo.
- CPF.
- Matricula.
- E-mail pessoal.
- Telefone pessoal.
- Trabalhou CAMG.
- Usuario CAMG, se aplicavel.
- Setor.
- Possui MASP.
- Numero do MASP, se aplicavel.
- Tipo de funcionario.

Campos de acesso:

- Rede.
- E-mail.
- Totvs.
- SEI.
- SGH.
- CEDOC.
- SharePoint.
- Outros acessos cadastraveis.

### 3.4 Workflow de Chamados

Criar configuracao administrativa para controlar o ciclo de vida do chamado.

Status sugeridos:

- Aberto.
- Em atendimento.
- Agendado.
- Aguardando usuario.
- Aguardando terceiro.
- Resolvido.
- Fechado.
- Cancelado.

Regras configuraveis:

- Quem pode alterar para cada status.
- Se exige comentario.
- Se envia e-mail.
- Se conta SLA.
- Se permite reabertura.

### 3.5 Painel do Tecnico

Criar uma tela focada no atendimento diario.

Indicadores:

- Meus chamados.
- Chamados sem responsavel.
- Vencendo hoje.
- Vencidos.
- Agendados para hoje.
- Aguardando usuario.

Acoes rapidas:

- Assumir chamado.
- Alterar status.
- Responder.
- Agendar.
- Encerrar.

### 3.6 Notificacoes Internas

Criar notificacoes dentro do sistema, alem de e-mail.

Eventos:

- Chamado atribuido.
- Usuario respondeu.
- SLA proximo do vencimento.
- Chamado vencido.
- Tarefa agendada executada.
- Falha em automacao.

### 3.7 Historico Avancado do Chamado

Criar uma timeline completa do chamado.

Eventos registrados:

- Criacao.
- Alteracao de status.
- Alteracao de responsavel.
- Inclusao de anexo.
- Resposta do usuario.
- Resposta do tecnico.
- E-mail enviado.
- Automacao executada.
- Retorno do n8n.

### 3.8 Relatorios Gerenciais

Criar relatorios prontos para gestao.

Relatorios sugeridos:

- Chamados por setor.
- Chamados por tipo.
- Chamados por tecnico.
- Tempo medio de atendimento.
- SLA cumprido x vencido.
- Top 10 motivos.
- Evolucao mensal.
- Chamados por prioridade.

Exportacoes:

- Excel.
- CSV.
- PDF.

### 3.9 Central de Configuracoes

Criar uma tela administrativa para parametrizar o sistema.

Configuracoes:

- SMTP.
- Nome do sistema.
- Versao.
- Timezone.
- Caminhos de upload.
- Caminhos de backup.
- Modo debug.
- URL do n8n.
- Politica de senha.
- Parametros de SLA.

### 3.10 Integracao n8n Avancada

Expandir integracoes com n8n.

Fluxos possiveis:

- Alteracao de senha.
- Criacao de usuario.
- Liberacao de grupos.
- Criacao de e-mail.
- Liberacao VPN.
- Criacao/atualizacao no SharePoint.
- Retorno automatico no chamado.
- Encerramento automatico quando a automacao concluir.

## 4. Ordem Recomendada de Implementacao

1. Catalogo de Solicitacoes.
2. Formularios Dinamicos.
3. Tipo de chamado Usuario Novo.
4. Workflow de Chamados.
5. Painel do Tecnico.
6. Notificacoes Internas.
7. Historico Avancado do Chamado.
8. Relatorios Gerenciais.
9. Central de Configuracoes.
10. Integracao n8n avancada.

## 5. Observacoes de Banco de Dados

Sempre que houver mudanca em tabelas, deve ser gerado um arquivo `.sql` de exportacao no projeto para registro e aplicacao em outros ambientes.

Padrao recomendado:

- Charset: `utf8mb4`
- Collation: `utf8mb4_general_ci`
- Engine: `InnoDB`

Diretorio recomendado para scripts:

`includes/config/sql`

Nome sugerido:

`YYYYMMDD_descricao_da_alteracao.sql`

## 6. Observacoes para Producao Linux

Antes da publicacao em Linux, validar:

- Permissoes de escrita.
- Cron configurado.
- SMTP funcionando.
- Timezone alinhado entre PHP, banco e sistema operacional.
- Upload e preview de PDF.
- Paths sem dependencia de Windows.
- Logs de erro em diretorio protegido.
- Debug desativado ou restrito.
