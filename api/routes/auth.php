<?php
declare(strict_types=1);

use MongoDB\BSON\UTCDateTime;

return function (Router $r): void {

    // ---------- staff login ----------
    $r->add('POST', '/auth/staff/login', function () {
        $b        = body();
        $username = field($b, 'username');
        $password = is_string($b['password'] ?? null) ? $b['password'] : '';
        $role     = field($b, 'role');

        if ($username === '' || $password === '') {
            throw new HttpError(422, 'Please enter your username and password.');
        }
        if (!in_array($role, STAFF_ROLES, true)) {
            throw new HttpError(422, 'Choose a role.');
        }

        $user = col('users')->findOne(['username' => $username, 'role' => $role]);
        // Always run password_verify so an unknown user takes as long as a wrong password.
        $hash = $user['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $ok   = password_verify($password, (string) $hash);
        if (!$user || !$ok) {
            throw new HttpError(401, 'Wrong username, password, or role.');
        }
        return ['token' => jwt_issue('staff', (string) $user['_id']), 'type' => 'staff', 'user' => staff_out($user)];
    });

    // ---------- customer register ----------
    $r->add('POST', '/auth/customer/register', function () {
        $b     = body();
        $name  = field($b, 'full_name');
        $email = field($b, 'email');
        $pw    = is_string($b['password'] ?? null) ? $b['password'] : '';

        if (field($b, 'website') !== '') {                       // honeypot for bots
            throw new HttpError(400, 'Something went wrong. Try again.');
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
            throw new HttpError(422, 'Enter your full name (2 to 50 characters).');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            throw new HttpError(422, 'Enter a valid email address.');
        }
        $phone = (string) preg_replace('/[\s\-()]/', '', field($b, 'phone'));
        if (preg_match('/^\+639(\d{9})$/', $phone, $m)) {
            $phone = '09' . $m[1];
        }
        if (!preg_match('/^09\d{9}$/', $phone)) {
            throw new HttpError(422, 'Enter a valid mobile number, like 09171234567.');
        }
        if (strlen($pw) < 8 || strlen($pw) > 72) {
            throw new HttpError(422, 'Password must be 8 to 72 characters.');
        }

        col('customers')->createIndex(['email_lower' => 1], ['unique' => true]);   // no-op after the first time
        $doc = [
            'full_name' => $name, 'email' => $email, 'email_lower' => strtolower($email), 'phone' => $phone,
            'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'failed_logins' => 0, 'created_at' => new UTCDateTime(),
        ];
        try {
            $res = col('customers')->insertOne($doc);
        } catch (MongoDB\Driver\Exception\BulkWriteException $e) {
            throw new HttpError(409, 'That email is already registered. Log in instead.');
        }
        $customer = ['_id' => $res->getInsertedId()] + $doc;
        respond(['token' => jwt_issue('customer', (string) $customer['_id']), 'type' => 'customer', 'user' => customer_out($customer)], 201);
    });

    // ---------- customer login (locks for 10 minutes after 5 wrong passwords) ----------
    $r->add('POST', '/auth/customer/login', function () {
        $b     = body();
        $email = field($b, 'email');
        $pw    = is_string($b['password'] ?? null) ? $b['password'] : '';
        $col   = col('customers');
        $c     = $email !== '' ? $col->findOne(['email_lower' => strtolower($email)]) : null;
        $now   = time();

        if ($c && ($c['locked_until'] ?? null) instanceof UTCDateTime
            && $c['locked_until']->toDateTime()->getTimestamp() > $now) {
            throw new HttpError(429, 'Too many failed attempts. Try again in a few minutes.');
        }

        $hash = $c['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $ok   = password_verify($pw, (string) $hash);

        if ($c && $ok) {
            $col->updateOne(['_id' => $c['_id']], ['$set' => ['failed_logins' => 0], '$unset' => ['locked_until' => '']]);
            return ['token' => jwt_issue('customer', (string) $c['_id']), 'type' => 'customer', 'user' => customer_out($c)];
        }
        if ($c) {
            $fails = (int) ($c['failed_logins'] ?? 0) + 1;
            $set   = $fails >= 5
                ? ['failed_logins' => 0, 'locked_until' => new UTCDateTime(($now + 600) * 1000)]
                : ['failed_logins' => $fails];
            $col->updateOne(['_id' => $c['_id']], ['$set' => $set]);
        }
        throw new HttpError(401, 'Wrong email or password.');
    });

    // ---------- who am I (the React app calls this on page load) ----------
    $r->add('GET', '/auth/me', function () {
        $claims = token_claims();
        if (($claims['typ'] ?? '') === 'staff') {
            return ['type' => 'staff', 'user' => auth_staff()];
        }
        return ['type' => 'customer', 'user' => auth_customer()];
    });
};
