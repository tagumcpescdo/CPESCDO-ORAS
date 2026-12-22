<?php
declare(strict_types=1);

namespace App\Core;

use App\Exceptions\AppException;

final class Router
{
    /** @var array<string, callable(Request): Response> */
    private array $routes = [];

    /** Registers one route and its allowed HTTP method. */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[strtoupper($method) . ' ' . $path] = $handler;
    }

    /** Dispatches a request or returns a 404/405 response. */
    public function dispatch(Request $request): Response
    {
        $route = $request->method() . ' ' . $request->path();
        if (isset($this->routes[$route])) {
            return ($this->routes[$route])($request);
        }
        foreach ($this->routes as $registered => $_handler) {
            if (substr($registered, strpos($registered, ' ') + 1) === $request->path()) {
                $allowed = [];
                foreach (array_keys($this->routes) as $routeKey) {
                    [$method, $path] = explode(' ', $routeKey, 2);
                    if ($path === $request->path()) {
                        $allowed[] = $method;
                    }
                }
                header('Allow: ' . implode(', ', array_unique($allowed)) . ', OPTIONS');
                return Response::failure('Method not allowed.', 405);
            }
        }
        return Response::failure('Not found.', 404);
    }
}
