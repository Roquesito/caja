<?php
declare(strict_types=1);

namespace Core;

final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, params:array<int,string>, handler:callable|array, middleware:array<int,string>}> */
    private array $routes = [];

    public function get(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    public function add(string $method, string $pattern, callable|array $handler, array $middleware = []): void
    {
        $pattern = '/' . trim($pattern, '/');
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$params): string {
            $params[] = $m[1];
            return '([^/]+)';
        }, $pattern);
        $this->routes[] = [
            'method'     => strtoupper($method),
            'pattern'    => $pattern,
            'regex'      => '#^' . $regex . '$#',
            'params'     => $params,
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (preg_match($route['regex'], $path, $matches)) {
                array_shift($matches);
                $routeParams = [];
                foreach ($route['params'] as $idx => $name) {
                    $routeParams[$name] = $matches[$idx] ?? null;
                }
                return ['route' => $route, 'params' => $routeParams];
            }
        }
        return null;
    }

    public function dispatch(Request $request): void
    {
        $matched = $this->match($request->method(), $request->path());
        if ($matched === null) {
            if ($request->isJson()) {
                Response::json(['error' => 'Ruta no encontrada'], 404);
            } else {
                http_response_code(404);
                echo '<h1>404 - Página no encontrada</h1><p><a href="/">Volver al inicio</a></p>';
            }
            return;
        }

        $route = $matched['route'];
        $params = $matched['params'];

        foreach ($route['middleware'] as $mw) {
            if ($mw === 'auth' && !Auth::check()) {
                if ($request->isJson()) {
                    Response::json(['error' => 'No autenticado'], 401);
                    return;
                }
                Response::redirect('/login');
            }
            if (str_starts_with($mw, 'role:')) {
                $roles = explode(',', substr($mw, 5));
                if (!Auth::hasRole($roles)) {
                    if ($request->isJson()) {
                        Response::json(['error' => 'Sin permisos suficientes'], 403);
                        return;
                    }
                    Response::redirect('/', 'error', 'No tienes permisos para acceder a este módulo.');
                }
            }
            if ($mw === 'csrf' && $request->method() === 'POST') {
                $token = (string) ($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
                if (!Csrf::verify($token)) {
                    if ($request->isJson()) {
                        Response::json(['error' => 'Token CSRF inválido. Recarga la página.'], 419);
                        return;
                    }
                    Response::redirect($request->path(), 'error', 'Sesión expirada o token inválido. Intenta nuevamente.');
                }
            }
        }

        $handler = $route['handler'];
        if (is_array($handler)) {
            [$class, $action] = $handler;
            $controller = new $class();
            $controller->$action($request, $params);
            return;
        }

        $handler($request, $params);
    }
}
