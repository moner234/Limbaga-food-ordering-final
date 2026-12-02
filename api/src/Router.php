<?php
declare(strict_types=1);

/** Tiny router: add('GET', '/staff/orders/{id}', fn(array $params) => [...]). Handlers return the JSON data. */
final class Router
{
    /** @var array<int, array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex          = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        $pathMatched = false;
        foreach ($this->routes as [$routeMethod, $regex, $handler]) {
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            if ($routeMethod !== $method) {
                $pathMatched = true;
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            respond($handler($params));
        }
        throw new HttpError($pathMatched ? 405 : 404, $pathMatched ? 'Method not allowed.' : 'Not found.');
    }
}
