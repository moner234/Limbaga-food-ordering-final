<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

date_default_timezone_set('Asia/Manila');

const STAFF_ROLES     = ['Admin', 'Cashier', 'Manager'];
const MENU_CATEGORIES = ['Food', 'Drinks', 'Desserts', 'Special'];
const PAY_METHODS     = ['Cash', 'GCash', 'Maya'];

/** An error that becomes a JSON response like {"error": "..."} with the given HTTP status. */
final class HttpError extends RuntimeException
{
    public function __construct(public int $status, string $message)
    {
        parent::__construct($message);
    }
}

// ---------------------------------------------------------------- config

function load_env(string $file): void
{
    if (!is_file($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim(trim($value), "\"'");
    }
}

function env(string $key, string $default = ''): string
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    $v = getenv($key);
    return ($v !== false && $v !== '') ? $v : $default;
}

// ---------------------------------------------------------------- request / response

/** Request body as an array. Works for JSON and for multipart/form-data (photo uploads). */
function body(): array
{
    static $parsed = null;
    if ($parsed !== null) {
        return $parsed;
    }
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($type, 'application/json') !== false) {
        $data   = json_decode((string) file_get_contents('php://input'), true);
        $parsed = is_array($data) ? $data : [];
    } else {
        $parsed = $_POST;
    }
    return $parsed;
}

/** Trimmed string field (empty string if missing or not a string). */
function field(array $src, string $key): string
{
    return is_string($src[$key] ?? null) ? trim($src[$key]) : '';
}

function flag(mixed $v): bool
{
    return in_array(strtolower((string) $v), ['1', 'true', 'on', 'yes'], true);
}

function respond(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

// ---------------------------------------------------------------- ids, dates, money

function is_oid(mixed $s): bool
{
    return is_string($s) && (bool) preg_match('/^[a-f0-9]{24}$/', $s);
}

function oid(mixed $s, string $what = 'Record'): ObjectId
{
    if (!is_oid($s)) {
        throw new HttpError(404, "$what not found.");
    }
    return new ObjectId($s);
}

function iso(mixed $d): ?string
{
    return $d instanceof UTCDateTime ? $d->toDateTime()->format(DATE_ATOM) : null;
}

/** Midnight (Philippine time) of the given day as a MongoDB date. */
function day_start(string $ymd = 'today'): UTCDateTime
{
    return new UTCDateTime((new DateTimeImmutable($ymd . ' 00:00:00', new DateTimeZone('Asia/Manila')))->getTimestamp() * 1000);
}

// ---------------------------------------------------------------- tokens (HS256 JWT, no library needed)

function b64u(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function b64u_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/'), true);
}

function jwt_secret(): string
{
    $secret = env('JWT_SECRET');
    if (strlen($secret) < 32) {
        throw new HttpError(500, 'The server is not set up yet: set JWT_SECRET in api/.env (32+ characters).');
    }
    return $secret;
}

function jwt_issue(string $type, string $id): string
{
    $now    = time();
    $ttl    = max(1, (int) env('TOKEN_TTL_HOURS', '12')) * 3600;
    $head   = b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $claims = b64u(json_encode(['sub' => $id, 'typ' => $type, 'iat' => $now, 'exp' => $now + $ttl]));
    $sig    = b64u(hash_hmac('sha256', "$head.$claims", jwt_secret(), true));
    return "$head.$claims.$sig";
}

function jwt_verify(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }
    [$head, $claims, $sig] = $parts;
    $expected = b64u(hash_hmac('sha256', "$head.$claims", jwt_secret(), true));
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $data = json_decode(b64u_decode($claims), true);
    if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
        return null;
    }
    return $data;
}
