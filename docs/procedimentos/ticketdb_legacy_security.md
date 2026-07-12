# Arquivo legado `includes/config/ticketdb.php`

## Situação

O arquivo `includes/config/ticketdb.php` está atualmente listado no `.gitignore` do projeto e **não é versionado**.

Uma análise de conformidade identificou que este arquivo expõe operações de escrita (POST, PUT, DELETE) em `ticket_types` sem validação de token CSRF.

## Por que não foi corrigido no versionamento

- O arquivo consta no `.gitignore` (`/includes/config/ticketdb.php`).
- O arquivo **não é referenciado por nenhuma outra parte do código atual** (verificado via grep).
- Ele parece ter sido substituído por `includes/api/tipos_chamado/ticket_types_api.php`, que já possui validação de CSRF.

## Recomendação

1. **Verificar se o arquivo ainda existe em produção.**
2. **Se não estiver em uso**, removê-lo do servidor para eliminar a superfície de ataque.
3. **Se ainda estiver em uso** (ex.: algum frontend antigo aponta para ele), corrigir manualmente no servidor adicionando validação CSRF:

   ```php
   if ($method !== 'GET') {
       security_require_csrf_json($input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
   }
   ```

4. Considerar mover a lógica restante para `includes/api/tipos_chamado/ticket_types_api.php` e eliminar `ticketdb.php` definitivamente.

## Risco

Médio. Se o arquivo existir em produção e for acessível, um atacante poderia realizar ações de CSRF contra tipos de chamado.
