# Plano de Ação — Migração para MVC

> **Objetivo:** reorganizar o projeto em uma arquitetura MVC de forma gradual, sem quebrar URLs existentes.  
> **Prazo estimado:** 8–12 semanas (contínuo).  
> **Não altere código sem revisar este plano.**

---

## 1. Princípios

- **Incremental:** migrar página por página, começando pelas menores.
- **Compatível:** manter URLs antigas via wrappers finos.
- **Seguro:** reutilizar `Auth`, `Permissions` e funções de `security.php` nos middlewares.
- **Tipado:** usar `declare(strict_types=1)`, tipos de parâmetros e retorno.
- **Compartível com PHP 8.1:** produção ainda usa 8.1; evitar recursos exclusivos do 8.3.

---

## 2. Estrutura proposta

```
glpi/
├── app/
│   ├── Core/
│   │   ├── Application.php      # Container/DI mínimo
│   │   ├── Router.php           # Roteamento
│   │   ├── Request.php          # Wrapper da requisição
│   │   ├── Response.php         # Wrapper da resposta
│   │   ├── Controller.php       # Controller base
│   │   ├── View.php             # Engine de views
│   │   └── Session.php          # Sessão (wrapper)
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── AuthController.php
│   │   │   ├── HomeController.php
│   │   │   ├── ChamadoController.php
│   │   │   ├── AdminController.php
│   │   │   ├── KbController.php
│   │   │   └── Api/
│   │   │       ├── ChamadoApiController.php
│   │   │       └── AuthApiController.php
│   │   └── Middleware/
│   │       ├── RequireLogin.php
│   │       ├── RequireCsrf.php
│   │       ├── RequireAdmin.php
│   │       └── ApplySecurityHeaders.php
│   ├── Models/
│   │   ├── Usuario.php
│   │   ├── UsuarioRepository.php
│   │   ├── Chamado.php
│   │   ├── ChamadoRepository.php
│   │   ├── KbArticle.php
│   │   └── Settings.php
│   ├── Services/
│   │   ├── AuthService.php
│   │   ├── ChamadoService.php
│   │   └── NotificacaoService.php
│   ├── Views/
│   │   ├── layouts/
│   │   │   ├── public.php
│   │   │   └── app.php
│   │   ├── partials/
│   │   │   ├── sidebar.php
│   │   │   ├── head.php
│   │   │   └── footer.php
│   │   ├── home/
│   │   │   └── index.php
│   │   ├── chamados/
│   │   │   ├── listar.php
│   │   │   └── abrir.php
│   │   └── auth/
│   │       └── login.php
│   └── helpers.php
├── routes/
│   ├── web.php
│   └── api.php
├── bootstrap.php
├── public/                      # DocumentRoot futuro
│   ├── index.php
│   └── .htaccess
├── includes/                    # LEGADO (mantido)
├── composer.json                # Autoload PSR-4
└── database/migrations/         # Mantido
```

---

## 3. Fases da migração

### Fase 0 — Fundação (1 semana)

**Objetivo:** criar a estrutura base sem mexer no legado.

#### 3.1 Configurar autoload

```json
// composer.json
{
    "autoload": {
        "psr-4": {
            "App\\": "app/"
        }
    }
}
```

```bash
composer dump-autoload
```

#### 3.2 Criar `bootstrap.php`

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/config/database.php';

use App\Core\Application;

return Application::getInstance();
```

#### 3.3 Criar classes Core

- `App\Core\Router`
- `App\Core\Request`
- `App\Core\Response`
- `App\Core\Controller`
- `App\Core\View`

**Exemplo mínimo de Router:**

```php
<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable|array $handler): self
    {
        return $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): self
    {
        return $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable|array $handler): self
    {
        $this->routes[$method][$path] = $handler;
        return $this;
    }

    public function dispatch(string $method, string $path): void
    {
        $handler = $this->routes[$method][$path] ?? null;

        if ($handler === null) {
            http_response_code(404);
            echo 'Página não encontrada';
            return;
        }

        $request = new Request();
        $response = is_array($handler)
            ? (new $handler[0]())->{$handler[1]}($request)
            : $handler($request);

        $response->send();
    }
}
```

#### 3.4 Criar rotas iniciais

```php
// routes/web.php
<?php
use App\Core\Router;
use App\Http\Controllers\HomeController;

return function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/home', [HomeController::class, 'index']);
};
```

---

### Fase 1 — Piloto: `home.php` e `logout.php` (1 semana)

**Por que começar pelo home:**
- Página pequena (~566 linhas).
- Baixo risco de regressão.
- Lógica clara: saudação, resumo de chamados, links por nível.

#### Passos

1. Criar `app/Models/Usuario.php` e `UsuarioRepository.php`.
2. Criar `app/Models/ChamadoRepository.php` com métodos `contarAbertos`, `contarAndamento`, `contarConcluidos`.
3. Criar `app/Http/Controllers/HomeController.php`.
4. Criar `app/Views/home/index.php`.
5. Criar `app/Views/layouts/app.php` reutilizando sidebar existente.
6. Substituir `home.php` por wrapper:

```php
<?php
declare(strict_types=1);

$app = require __DIR__ . '/bootstrap.php';
$app->router()->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', '/home');
```

7. Fazer o mesmo para `logout.php` via `AuthController::logout`.

#### Wrapper `home.php`

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = '/home';

$app = require __DIR__ . '/bootstrap.php';
$app->router()->dispatch($method, $path);
```

---

### Fase 2 — APIs CRUD pequenas (1–2 semanas)

Migrar endpoints simples primeiro:

- `get_motivos.php`
- `includes/api/auth/check_ip.php`
- `includes/api/chamados/get_motives.php`

**Wrapper exemplo:**
```php
<?php
require_once __DIR__ . '/../../../bootstrap.php';
$app->router()->dispatch('GET', '/api/chamados/motivos');
```

---

### Fase 3 — Domínios maiores (3–4 semanas)

Migrar por ordem de risco/complexidade:

1. `profile.php` → `ProfileController`
2. `chamados.php` → `ChamadoController::index`
3. `openticket.php` → `ChamadoController::create`
4. `kb.php` / `kb_article.php` → `KbController`

**Regra:** durante essa fase, **mova o código existente**, não o reescreva. A lógica de negócio vai para `Services`; a persistência para `Repositories`; a apresentação para `Views`.

---

### Fase 4 — Admin e relatórios (2–3 semanas)

- `admin.php` e partials `admin_*_panel.php` → `AdminController` + views.
- `relatorios.php`, `analytic.php` → controllers dedicados.

---

### Fase 5 — Redirecionamento para `public/` (1 semana)

Quando todas as páginas da raiz forem wrappers ou rotas:

1. Mover `index.php` de entrada para `public/index.php`.
2. Configurar Apache/Nginx para apontar DocumentRoot para `public/`.
3. Bloquear acesso direto a `app/`, `includes/`, `vendor/`, `database/`, `backup/`.

**.htaccess em `public/`:**
```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [QSA,L]
```

---

## 4. Exemplo completo: `HomeController`

### 4.1 Model

```php
<?php
declare(strict_types=1);

namespace App\Models;

final class Usuario
{
    public function __construct(
        public int $id,
        public string $nome,
        public string $email,
        public string $nivel,
        public string $cargo,
        public string $grupo,
        public ?string $foto,
    ) {}
}
```

### 4.2 Repository

```php
<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class UsuarioRepository
{
    public function __construct(private PDO $conn) {}

    public function buscarPorId(int $id): ?Usuario
    {
        $stmt = $this->conn->prepare("SELECT id, nome, email, nivel, cargo, grupo, foto FROM usuarios WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return new Usuario(
            id: (int)$row['id'],
            nome: (string)$row['nome'],
            email: (string)$row['email'],
            nivel: (string)$row['nivel'],
            cargo: (string)$row['cargo'],
            grupo: (string)$row['grupo'],
            foto: !empty($row['foto']) ? (string)$row['foto'] : null,
        );
    }
}
```

### 4.3 Controller

```php
<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\{Controller, Request, Response};
use App\Models\{UsuarioRepository, ChamadoRepository};

final class HomeController extends Controller
{
    public function __construct(
        private UsuarioRepository $usuarios,
        private ChamadoRepository $chamados,
    ) {}

    public function index(Request $request): Response
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $usuario = $this->usuarios->buscarPorId($userId);

        if (!$usuario) {
            return $this->redirect('Index.php');
        }

        return $this->view('home.index', [
            'usuario'   => $usuario,
            'saudacao'  => $this->saudacao(),
            'resumo'    => [
                'abertos'    => $this->chamados->contarAbertos($usuario),
                'andamento'  => $this->chamados->contarAndamento($usuario),
                'concluidos' => $this->chamados->contarConcluidos($usuario),
            ],
        ]);
    }

    private function saudacao(): string
    {
        $hora = (int)date('H');
        return match (true) {
            $hora >= 5 && $hora < 12  => 'Bom dia',
            $hora >= 12 && $hora < 18 => 'Boa tarde',
            default                   => 'Boa noite',
        };
    }
}
```

### 4.4 View

```php
<?php
/**
 * @var \App\Models\Usuario $usuario
 * @var array $resumo
 */
$this->layout('layouts.app', ['titulo' => 'Início', 'usuario' => $usuario]);
?>

<section class="home-hero">
    <h1><?= e($saudacao) ?>, <?= e(explode(' ', $usuario->nome)[0] ?? $usuario->nome) ?></h1>
</section>

<div class="home-resumo">
    <div class="card">Abertos: <strong><?= (int)$resumo['abertos'] ?></strong></div>
    <div class="card">Andamento: <strong><?= (int)$resumo['andamento'] ?></strong></div>
    <div class="card">Concluídos: <strong><?= (int)$resumo['concluidos'] ?></strong></div>
</div>
```

---

## 5. Middleware

### 5.1 RequireLogin

```php
<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\{Request, Response};

final class RequireLogin
{
    public function handle(Request $request, callable $next): Response
    {
        if (empty($_SESSION['logged_in']) || empty($_SESSION['user_id'])) {
            return new Response('', 302, ['Location' => 'Index.php']);
        }

        return $next($request);
    }
}
```

### 5.2 Aplicação no Router

```php
$router->get('/home', [HomeController::class, 'index'])
       ->middleware(RequireLogin::class);
```

---

## 6. Riscos e mitigações

| Risco | Mitigação |
|-------|-----------|
| Quebrar URLs antigas | Manter wrappers nos arquivos originais. |
| Regressão em permissões | Reutilizar `Permissions`, `Auth` e `security.php`. |
| Crescimento do `app/Core/` | Começar mínimo; evitar frameworks pesados. |
| Resistência a mudar tudo | Migração por domínio, com testes manuais. |
| Performance do autoload | Usar Composer dump-autoload -o em produção. |

---

## 7. Checklist de validação por fase

### Fase 0
- [ ] `composer.json` com autoload PSR-4.
- [ ] `bootstrap.php` carregando segurança e autoload.
- [ ] `Router`, `Request`, `Response`, `Controller`, `View` funcionando.
- [ ] `routes/web.php` registrando rotas.

### Fase 1
- [ ] `home.php` é um wrapper que delega para `HomeController`.
- [ ] `logout.php` delega para `AuthController`.
- [ ] Layout base reutiliza sidebar e temas existentes.
- [ ] Nenhum SQL/JS/HTML no controller além de preparar dados.

### Fase 2
- [ ] APIs pequenas têm wrappers e controllers.
- [ ] Respostas JSON padronizadas.

### Fase 3–4
- [ ] Cada página migrada mantém URL antiga.
- [ ] Controllers tipados e testáveis.
- [ ] Views usam `e()` para escape.

### Fase 5
- [ ] DocumentRoot aponta para `public/`.
- [ ] Pastas internas bloqueadas.
- [ ] `.env` fora do DocumentRoot.
