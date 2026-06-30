# Integração n8n - Grid usuários/equipamento/rede

Este documento descreve como o n8n deve ler as linhas gravadas pelo campo dinâmico do tipo **Grid usuários/equipamento/rede**.

## Tabelas envolvidas

- `ticket_dynamic_asset_grid_rows`: linhas preenchidas no chamado.
- `chamados`: chamado principal e status do atendimento.
- `usuarios`: origem do usuário selecionado na grid.
- `asset_inventory`: cadastro de patrimônio e MAC usado pelo formulário.
- `network_points`: cadastro de estação `G14####` e ponto de rede.

## Como alimentar os cadastros técnicos

No sistema, acesse **Painel de Administração -> Configurações do Sistema -> Cadastros técnicos**.

O cadastro pode ser feito manualmente ou por CSV.

### Patrimônio e MAC

Formato CSV:

```csv
patrimonio;mac;descricao;tipo
152999;AA:BB:CC:DD:EE:FF;Notebook da diretoria;Notebook
```

Campos gravados em `asset_inventory`:

- `patrimonio`: código informado no formulário.
- `mac_address`: MAC usado pela automação.
- `descricao`: identificação livre para consulta.
- `tipo_equipamento`: notebook, desktop, impressora ou outro tipo interno.

### Estação e ponto de rede

Formato CSV:

```csv
estacao;ponto_rede;descricao
G140123;PT-001;Estação sala 14
0124;PT-002;Estação sala 15
```

Campos gravados em `network_points`:

- `estacao`: sempre normalizada para `G14` + quatro dígitos.
- `ponto_rede`: ponto físico/lógico usado pela automação.
- `descricao`: observação de localização.

## Consulta principal para o n8n

```sql
SELECT
    r.id AS linha_id,
    r.chamado_id,
    c.status,
    c.tipo_solicitacao,
    c.motivo,
    c.data_criacao,
    r.row_index,
    r.usuario_id,
    r.usuario_nome,
    r.usuario_acesso,
    r.usuario_email,
    r.patrimonio,
    r.mac_address,
    r.estacao_origem,
    r.ponto_rede_origem,
    r.estacao_destino,
    r.ponto_rede_destino,
    r.telefone,
    r.created_at
FROM ticket_dynamic_asset_grid_rows r
INNER JOIN chamados c ON c.id = r.chamado_id
WHERE c.status IN ('ABERTO', 'ATENDIMENTO', 'EM ANDAMENTO')
ORDER BY r.created_at ASC, r.chamado_id ASC, r.row_index ASC;
```

## Leitura incremental recomendada

Guarde no n8n o maior `linha_id` processado com sucesso e busque apenas registros novos:

```sql
SELECT
    r.*,
    c.status,
    c.tipo_solicitacao,
    c.motivo
FROM ticket_dynamic_asset_grid_rows r
INNER JOIN chamados c ON c.id = r.chamado_id
WHERE r.id > {{ $json.ultimo_linha_id_processado }}
ORDER BY r.id ASC;
```

## Regras dos dados

- `usuario_acesso` vem da tabela `usuarios.usuario`.
- `patrimonio` deve existir no cadastro `asset_inventory` para preencher o `mac_address`.
- `estacao_origem` e `estacao_destino` seguem o padrão `G14` + quatro dígitos, por exemplo `G140123`.
- `ponto_rede_origem` e `ponto_rede_destino` são preenchidos a partir da tabela `network_points`.
- `telefone` é gravado apenas com números para facilitar automação.

## Estrutura esperada no n8n

1. Node MySQL: executar a consulta incremental.
2. Node IF: validar se existem linhas.
3. Node Function ou Set: montar payload para o script de rede.
4. Node Execute Command, SSH ou HTTP Request: executar a automação.
5. Node MySQL: registrar retorno no chamado, se necessário.

Exemplo de payload JSON por linha:

```json
{
  "chamado_id": 123,
  "usuario_acesso": "joao.silva",
  "patrimonio": "152999",
  "mac_address": "AA:BB:CC:DD:EE:FF",
  "origem": {
    "estacao": "G140123",
    "ponto_rede": "PT-001"
  },
  "destino": {
    "estacao": "G140456",
    "ponto_rede": "PT-002"
  },
  "telefone": "31999999999"
}
```

## Observação operacional

O formulário grava apenas as linhas informadas pelo usuário. A automação deve atualizar o chamado ou registrar log depois de executar a rotina externa, para evitar reprocessamento quando o fluxo for executado novamente.
