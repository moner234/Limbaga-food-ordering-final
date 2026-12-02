<?php
declare(strict_types=1);

// No login needed.
return function (Router $r): void {
    $r->add('GET', '/health', fn() => ['ok' => true]);

    $r->add('GET', '/info', fn() => [
        'name'    => env('BUSINESS_NAME', 'Limbaga’s Hitoan'),
        'address' => env('BUSINESS_ADDRESS', ''),
    ]);

    // Available items only: this is what customers and the counter order from.
    $r->add('GET', '/menu', function () {
        $items = col('menu_items')->find(['available' => true], ['sort' => ['category' => 1, 'name' => 1]]);
        return ['items' => array_map('menu_out', iterator_to_array($items, false))];
    });
};
