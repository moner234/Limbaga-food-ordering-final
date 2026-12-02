<?php
declare(strict_types=1);

// Everything the API needs except the web router. The seed script loads this too.
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/helpers.php';

load_env(__DIR__ . '/../.env');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/orders.php';
