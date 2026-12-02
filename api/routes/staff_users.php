<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

function password_problem(string $password): string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Password must be 72 characters or fewer.';
    }
    return '';
}

/** A user who processed orders must stay, or the sales records would lose their owner. */
function user_has_orders(ObjectId $id): bool
{
    return col('orders')->countDocuments([
        '$or' => [
            ['created_by' => $id], ['created_by' => (string) $id],
            ['payment.received_by_id' => $id],
        ],
    ], ['limit' => 1]) > 0;
}

// User management: Admin only.
return function (Router $r): void {
    $collation = ['locale' => 'en', 'strength' => 2];   // case-insensitive username check

    $r->add('GET', '/staff/users', function () {
        auth_staff(['Admin']);
        $rows = col('users')->find([], ['sort' => ['role' => 1, 'full_name' => 1]])->toArray();
        return ['users' => array_map(fn($u) => staff_out($u) + [
            'created_at' => iso($u['created_at'] ?? null),
            'has_orders' => user_has_orders($u['_id']),
        ], $rows)];
    });

    $r->add('POST', '/staff/users', function () use ($collation) {
        auth_staff(['Admin']);
        $b        = body();
        $fullName = field($b, 'full_name');
        $username = field($b, 'username');
        $role     = field($b, 'role');
        $password = is_string($b['password'] ?? null) ? $b['password'] : '';

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            throw new HttpError(422, 'Enter the full name (2 to 100 characters).');
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
            throw new HttpError(422, 'Username must be 3 to 30 characters: letters, numbers, dot, dash or underscore.');
        }
        if (!in_array($role, STAFF_ROLES, true)) {
            throw new HttpError(422, 'Choose a role.');
        }
        if (($problem = password_problem($password)) !== '') {
            throw new HttpError(422, $problem);
        }
        $users = col('users');
        if ($users->findOne(['username' => $username], ['collation' => $collation])) {
            throw new HttpError(409, 'That username is already taken.');
        }
        $doc = ['full_name' => $fullName, 'username' => $username, 'role' => $role,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => new UTCDateTime()];
        try {
            $res = $users->insertOne($doc);
        } catch (MongoDB\Driver\Exception\BulkWriteException) {
            throw new HttpError(409, 'That username is already taken.');
        }
        respond(['user' => staff_out(['_id' => $res->getInsertedId()] + $doc)], 201);
    });

    $r->add('PUT', '/staff/users/{id}', function (array $p) {
        $me     = auth_staff(['Admin']);
        $b      = body();
        $id     = oid($p['id'], 'User');
        $users  = col('users');
        $target = $users->findOne(['_id' => $id]);
        if (!$target) {
            throw new HttpError(404, 'That user no longer exists.');
        }
        $isSelf   = (string) $id === $me['id'];
        $fullName = field($b, 'full_name');
        $role     = field($b, 'role');
        $password = is_string($b['password'] ?? null) ? $b['password'] : '';

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
            throw new HttpError(422, 'Enter the full name (2 to 100 characters).');
        }
        if (!$isSelf && !in_array($role, STAFF_ROLES, true)) {
            throw new HttpError(422, 'Choose a role.');
        }
        if ($password !== '' && ($problem = password_problem($password)) !== '') {
            throw new HttpError(422, $problem);
        }
        $set = ['full_name' => $fullName];
        if (!$isSelf) {
            $set['role'] = $role;   // nobody can change their own role
        }
        if ($password !== '') {
            $set['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $users->updateOne(['_id' => $id], ['$set' => $set]);
        return ['user' => staff_out($users->findOne(['_id' => $id]))];
    });

    $r->add('DELETE', '/staff/users/{id}', function (array $p) {
        $me     = auth_staff(['Admin']);
        $id     = oid($p['id'], 'User');
        $users  = col('users');
        $target = $users->findOne(['_id' => $id]);
        if (!$target) {
            throw new HttpError(404, 'That user no longer exists.');
        }
        if ((string) $id === $me['id']) {
            throw new HttpError(409, 'You cannot delete your own account.');
        }
        if (user_has_orders($id)) {
            throw new HttpError(409, '“' . $target['username'] . '” has processed orders and cannot be deleted. This keeps the sales records correct.');
        }
        $users->deleteOne(['_id' => $id]);
        return ['ok' => true];
    });
};
