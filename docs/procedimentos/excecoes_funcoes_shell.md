# Exceções de Uso de Funções Shell (`shell_exec` / `proc_open`)

Este documento registra as exceções aprovadas para o uso de funções externas de shell no projeto, conforme a Seção 4.4 do `AGENTS.md` ("O que evitar").

---

## 1. Resumo

| Arquivo | Função | Comando externo | Justificativa |
|---------|--------|-----------------|---------------|
| `includes/api/contratos/extrair_pdf_info.php` | `shell_exec()` | `pdftotext` (poppler-utils) | Extração de texto de boletos PDF com layouts variados. |
| `includes/classes/AutomationStudioRepository.php` | `proc_open()` | `powershell.exe` | Execução de comandos Active Directory no Windows Server. |

---

## 2. `includes/api/contratos/extrair_pdf_info.php`

### 2.1. O que faz

Extrai texto de arquivos PDF de boletos importados para identificar campos como nome do titular, contrato, vencimento, valor e código de barras.

### 2.2. Por que `shell_exec` é usado

A extração de texto de PDFs com layouts heterogêneos (boletos de diferentes bancos/convênios) é mais confiável com ferramentas especializadas como `pdftotext` (poppler-utils) do que com bibliotecas PHP puras, especialmente para PDFs baseados em imagem ou com encoding misto.

### 2.3. Controles de segurança existentes

- O binário é localizado com caminhos absolutos conhecidos e validados:
  - `/usr/bin/pdftotext`
  - `/usr/local/bin/pdftotext`
  - `C:\\poppler\\Library\\bin\\pdftotext.exe`
- O caminho do PDF passado por `shell_exec` é escapado com `escapeshellarg()`.
- O diretório de varredura é restrito a subpastas de `includes/docs/` via `realpath()` e validação de prefixo.
- A API exige autenticação de administrador e token CSRF válido.
- Em produção (Ubuntu), o pacote `poppler-utils` deve estar instalado:
  ```bash
  sudo apt-get install poppler-utils
  ```

### 2.4. Riscos

- Execução de comando no servidor se o caminho do binário for comprometido.
- Dependência de binário externo no ambiente de produção.

### 2.5. Critérios para remoção futura

Substituir `shell_exec` por uma biblioteca PHP pura quando:

- Todos os modelos de boleto em uso forem padronizados.
- For viável extrair texto via `smalot/pdfparser` ou similar sem perda de precisão.
- Os parsers específicos `BoletoModelo5Parser` e `BoletoModelo6Parser` cobrirem 100% dos casos.

---

## 3. `includes/classes/AutomationStudioRepository.php`

### 3.1. O que faz

Executa operações no Active Directory (AD) a partir do módulo Automation Studio: validação de usuário, desbloqueio e redefinição de senha.

### 3.2. Por que `proc_open` é usado

O Active Directory no ambiente da Cohab é gerenciado via cmdlets do PowerShell (`Get-ADUser`, `Unlock-ADAccount`, `Set-ADAccountPassword`). Não há uma alternativa nativa em PHP para executar esses comandos sem chamar o PowerShell.

### 3.3. Controles de segurança existentes

- O comando é construído com `escapeshellarg()`.
- A senha do bind é descriptografada apenas no momento da execução e passada via variável de ambiente (`AS_AD_BIND_PASSWORD`), não via linha de comando.
- O script PowerShell é escrito em arquivo temporário e removido imediatamente após a execução (`@unlink($scriptPath)`).
- A operação é validada contra um whitelist de caracteres: `preg_replace('/[^a-z_]/', '', $operation)`.
- O módulo Automation Studio requer permissões de administrador.
- O retorno de erro é mascarado (`maskText`) para evitar vazamento de credenciais em logs.

### 3.4. Riscos

- Execução de PowerShell no servidor Windows.
- Dependência de ambiente Windows Server com RSAT/ActiveDirectory module.
- Arquivo temporário de script pode permanecer em caso de falha inesperada (mitigado pelo `try/catch` e `unlink`).

### 3.5. Critérios para remoção futura

Substituir `proc_open` quando:

- Existir uma API REST/SOAP do AD ou serviço intermediário dedicado.
- O Automation Studio for descontinuado ou migrado para outra tecnologia.

---

## 4. Revisão e aprovação

Estas exceções devem ser revisadas anualmente ou sempre que:

- Novos modelos de boleto forem introduzidos.
- A infraestrutura de AD for alterada.
- Uma biblioteca PHP madura e testada tornar-se disponível para substituir os comandos externos.

Responsável pela revisão: desenvolvedor principal + equipe de segurança/infraestrutura.
