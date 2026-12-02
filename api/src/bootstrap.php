<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';
require_once __DIR__ . '/Router.php';

// ---------------------------------------------------------------- CORS
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', env('CORS_ORIGIN', 'http://localhost:5173')));
if ($origin !== '' && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Authorization, Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Max-Age: 600');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---------------------------------------------------------------- routes
$router = new Router();
foreach (['public', 'auth', 'customer', 'staff_menu', 'staff_orders', 'staff_reports', 'staff_users'] as $file) {
    (require __DIR__ . '/../routes/' . $file . '.php')($router);
}

// ---------------------------------------------------------------- run
try {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!str_starts_with($path, '/api')) {
        throw new HttpError(404, 'Not found.');
    }
    $path = rtrim(substr($path, 4), '/') ?: '/';
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (HttpError $e) {
    respond(['error' => $e->getMessage()], $e->status);
} catch (MongoDB\Driver\Exception\ConnectionException $e) {
    error_log('MongoDB: ' . $e->getMessage());
    respond(['error' => 'Cannot reach the database. Make sure MongoDB is running.'], 503);
} catch (Throwable $e) {
    error_log($e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    respond(['error' => 'Something went wrong on the server.'], 500);
}
