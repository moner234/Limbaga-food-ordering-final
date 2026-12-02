<?php
declare(strict_types=1);

/**
 * First-time setup. Run from the api folder:
 *
 *   php bin/seed.php                       creates indexes + an "admin" user with a random password
 *   php bin/seed.php myadmin 'MyPassw0rd'  creates that admin instead
 *   php bin/seed.php --demo-menu           also adds a few sample menu items (only if the menu is empty)
 *
 * Safe to run again: it never overwrites an existing user or menu.
 */

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

require __DIR__ . '/../src/core.php';

use MongoDB\BSON\UTCDateTime;

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => !str_starts_with($a, '--')));
$demo = in_array('--demo-menu', $argv, true);

try {
    foreach (ensure_indexes() as $warning) {
        echo "Index warning: $warning\n";
    }

    $username = $args[0] ?? 'admin';
    $password = $args[1] ?? substr(bin2hex(random_bytes(8)), 0, 12);
    $users    = col('users');

    if ($users->countDocuments(['role' => 'Admin']) > 0) {
        echo "An Admin user already exists, so no new admin was created.\n";
    } else {
        $users->insertOne([
            'full_name' => 'Administrator', 'username' => $username, 'role' => 'Admin',
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => new UTCDateTime(),
        ]);
        echo "Created Admin user.\n  username: $username\n  password: $password\n  (change it after your first login)\n";
    }

    if ($demo) {
        $menu = col('menu_items');
        if ($menu->countDocuments() > 0) {
            echo "Menu already has items, so no samples were added.\n";
        } else {
            $samples = [
                ['Chicken Adobo',  'Food',     120.00, 'Classic soy-vinegar braise with rice'],
                ['Pork Sinigang',  'Food',     140.00, 'Sour tamarind soup with vegetables'],
                ['Halo-Halo',      'Desserts',  85.00, 'Shaved ice with sweet toppings'],
                ['Iced Tea',       'Drinks',    35.00, 'House blend, cold'],
                ['Calamansi Juice','Drinks',    45.00, 'Fresh-squeezed'],
                ['Special Platter','Special',  299.00, 'Good for sharing'],
            ];
            foreach ($samples as [$name, $cat, $price, $desc]) {
                $menu->insertOne(['name' => $name, 'category' => $cat, 'price' => $price, 'description' => $desc,
                                  'available' => true, 'image' => null, 'created_at' => new UTCDateTime()]);
            }
            echo 'Added ' . count($samples) . " sample menu items.\n";
        }
    }
    echo "Done.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed: ' . $e->getMessage() . "\n");
    exit(1);
}
