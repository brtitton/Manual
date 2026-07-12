# Procedimento: Abrir chamado para solicitação de senha

> Aplica-se a: usuários finais do sistema AUTO / GLPI.
> Público: equipe de suporte e usuários.
> Última atualização: 11/07/2026

---

## 1. Objetivo

Este procedimento orienta o usuário final a abrir um chamado do tipo **Senha** para solicitar a redefinição ou alteração de senha de forma segura, utilizando o fluxo automatizado do sistema.

> Use este fluxo quando precisar de uma nova senha para si mesmo. Se o chamado for para outra pessoa, siga a seção [5. Chamado para terceiros](#5-chamado-para-terceiros).

---

## 2. Antes de começar

- Tenha acesso ao sistema com login ativo.
- Saiba qual senha precisa alterar (ex.: senha do computador, senha de e-mail, senha de sistema interno).
- Decida se você tem acesso ao e-mail corporativo ou particular cadastrado no perfil.

---

## 3. Passo a passo

### 3.1 Acessar a abertura de chamado

1. Faça login no sistema.
2. No menu lateral, clique em **Chamado → Abrir Chamado**.
3. A tela de abertura de chamado será exibida.

### 3.2 Selecionar o tipo de solicitação

1. Na etapa 1, localize e clique no tipo de chamado com o nome **"Senha"** (ou similar, ex.: "Senha / Acesso").
2. O sistema avançará automaticamente para a etapa 2.

### 3.3 Preencher motivo e destinatário

1. No campo **Motivo**, selecione a opção relacionada à alteração de senha, por exemplo:
   - **Alterar senha**
   - **Redefinir senha**
   - **Trocar senha**

2. No campo **Quem solicitou**, selecione:
   - **Para mim** → se a senha é para o seu próprio usuário.
   - **Para terceiros** → se a senha é para outra pessoa (veja a seção 5).

### 3.4 Escolher como receber o link seguro

> Esta etapa aparece apenas quando o chamado é **Para mim** e o tipo/motivo indicam alteração de senha.

O sistema oferece duas opções para você informar a nova senha com segurança:

#### Opção A — Tenho acesso ao e-mail

1. Selecione **"Sim, tenho acesso"**.
2. Escolha onde deseja receber o link seguro:
   - **E-mail corporativo** (recomendado)
   - **E-mail particular** (só aparece se você cadastrou e autorizou no perfil)
3. O sistema enviará um e-mail com o link assim que o chamado for criado.

#### Opção B — Não tenho acesso ao e-mail

1. Selecione **"Não tenho acesso"**.
2. O sistema exibirá o link seguro na própria tela do GLPI após a criação do chamado.
3. Clique no link exibido para informar a nova senha.

### 3.5 Preencher urgência, assunto e descrição

1. No campo **Urgência**, selecione o nível adequado:
   - **Baixa** → não impede o trabalho no momento.
   - **Média** → impacto moderado (padrão).
   - **Alta** → impede o trabalho e precisa de atenção imediata.

2. No campo **Assunto**, digite um resumo. Exemplo:
   > Solicitação de alteração de senha do computador

3. No campo **Descrição detalhada**, explique o motivo da solicitação. Exemplo:
   > Preciso redefinir a senha do meu usuário de rede pois esqueci a senha atual.

### 3.6 Enviar o chamado

1. Revise os dados preenchidos.
2. Clique no botão **"Abrir chamado"** ou **"Enviar"**.
3. Anote o número do chamado exibido na tela.

---

## 4. Após abrir o chamado

### 4.1 Se escolheu receber por e-mail

1. Acesse o e-mail escolhido (caixa de entrada e spam/lixeira).
2. Procure a mensagem com assunto relacionado à **definição de senha**.
3. Clique no botão **"Informar nova senha"**.
4. Na tela aberta, digite a nova senha duas vezes e confirme.
5. A senha será enviada de forma segura para a equipe de TI processar.

> O link é válido por **30 minutos** e pode ser usado uma única vez.

### 4.2 Se escolheu link na tela do GLPI

1. Após criar o chamado, clique no link exibido na mensagem de confirmação.
2. Digite a nova senha duas vezes e confirme.
3. A senha será enviada de forma segura para a equipe de TI processar.

---

## 5. Chamado para terceiros

Se a senha for para outra pessoa:

1. No campo **Quem solicitou**, selecione **"Para terceiros"**.
2. Preencha o **Assunto** e a **Descrição** informando:
   - Nome completo da pessoa.
   - Usuário ou matrícula, se souber.
   - Qual senha precisa ser alterada.
   - Motivo da solicitação.
3. Envie o chamado.
4. A equipe de TI atenderá manualmente e orientará a pessoa sobre os próximos passos.

---

## 6. Regras para a nova senha

A senha informada deve atender às regras de segurança configuradas no sistema. Geralmente:

- Mínimo de 8 caracteres.
- Pelo menos uma letra maiúscula.
- Pelo menos um número.
- Pelo menos um caractere especial (quando exigido).

> Não informe senhas já usadas anteriormente.

---

## 7. Problemas comuns

| Problema | Solução |
|---|---|
| Não recebi o e-mail com o link | Verifique spam/lixeira. Se não encontrar, reabra um novo chamado ou entre em contato com o suporte. |
| O link expirou | O link vale 30 minutos. Solicite um novo chamado para gerar outro link. |
| A tela não mostrou as opções de e-mail | Confirme se selecionou o tipo **Senha** e o motivo **Alterar senha / Redefinir senha** e **Para mim**. |
| E-mail particular não aparece como opção | Cadastre e autorize o e-mail particular no seu perfil antes de abrir o chamado. |
| Esqueci qual senha preciso alterar | Abra o chamado normalmente e descreva no campo **Descrição** qual sistema ou acesso está bloqueado. |

---

## 8. Telas e arquivos envolvidos

| Etapa | Tela / Arquivo |
|---|---|
| Abertura do chamado | `openticket.php` |
| Validação do fluxo de senha | `includes/classes/TicketPasswordReset.php` |
| Tela de definição de senha | `senha_chamado.php` |
| Envio de e-mail com link | `includes/api/email/enviar_email_simples.php` |
| Automação do fluxo | `includes/classes/AutomationEngine.php` |
| Log de envios | `includes/logs/email_dispatch.log` |

---

## 9. Segurança

- A senha informada é criptografada e só pode ser lida pela equipe de TI autorizada.
- Nunca envie senhas por e-mail, WhatsApp ou outros canais fora do sistema.
- Se desconfiar de acesso indevido, abra um chamado informando a suspeita.

---

## 10. Referências

- Procedimento de recuperação de senha pela tela de login: `docs/procedimentos/solicitacao_recuperacao_senha.md`
- Análise técnica do fluxo: `docs/procedimentos/analise_fluxo_recuperacao_senha_20260618.md`
