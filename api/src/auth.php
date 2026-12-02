<?php
declare(strict_types=1);

function bearer_token(): string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $h = $v;
            }
        }
    }
    return preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : '';
}

function token_claims(): array
{
    $token  = bearer_token();
    $claims = $token !== '' ? jwt_verify($token) : null;
    if (!$claims) {
        throw new HttpError(401, 'Please log in.');
    }
    return $claims;
}

function staff_out(array $u): array
{
    return ['id' => (string) $u['_id'], 'full_name' => (string) $u['full_name'],
            'username' => (string) $u['username'], 'role' => (string) $u['role']];
}

function customer_out(array $c): array
{
    return ['id' => (string) $c['_id'], 'full_name' => (string) $c['full_name'],
            'email' => (string) $c['email'], 'phone' => (string) $c['phone']];
}

/**
 * Require a logged-in staff member. The user is re-read from the database on every
 * request, so a deleted user or a changed role takes effect immediately.
 * auth_staff() = any role, auth_staff(['Admin', 'Manager']) = only those roles.
 */
function auth_staff(array $roles = []): array
{
    $claims = token_claims();
    if (($claims['typ'] ?? '') !== 'staff' || !is_oid($claims['sub'] ?? null)) {
        throw new HttpError(403, 'Staff only.');
    }
    $u = col('users')->findOne(['_id' => new MongoDB\BSON\ObjectId($claims['sub'])]);
    if (!$u) {
        throw new HttpError(401, 'Please log in again.');
    }
    $user = staff_out($u);
    if ($roles && !in_array($user['role'], $roles, true)) {
        throw new HttpError(403, 'Access denied for your role.');
    }
    return $user;
}

function auth_customer(): array
{
    $claims = token_claims();
    if (($claims['typ'] ?? '') !== 'customer' || !is_oid($claims['sub'] ?? null)) {
        throw new HttpError(403, 'Customers only.');
    }
    $c = col('customers')->findOne(['_id' => new MongoDB\BSON\ObjectId($claims['sub'])]);
    if (!$c) {
        throw new HttpError(401, 'Please log in again.');
    }
    return customer_out($c);
}
