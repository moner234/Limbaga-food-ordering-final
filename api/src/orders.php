<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

function order_label(int $n): string
{
    return '#' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}

function menu_out(array $m): array
{
    $category = (string) $m['category'];
    return [
        'id'          => (string) $m['_id'],
        'name'        => (string) $m['name'],
        'category'    => $category === 'Drink' ? 'Drinks' : $category,   // old data used "Drink"
        'price'       => (float) $m['price'],
        'description' => (string) ($m['description'] ?? ''),
        'available'   => (bool) ($m['available'] ?? false),
        'image_url'   => !empty($m['image']) ? base_url() . '/uploads/menu/' . $m['image'] : null,
    ];
}

function order_out(array $o): array
{
    $pay = $o['payment'] ?? null;
    return [
        'id'              => (string) $o['_id'],
        'order_no'        => (int) $o['order_no'],
        'label'           => order_label((int) $o['order_no']),
        'status'          => (string) $o['status'],
        'source'          => (string) ($o['source'] ?? 'counter'),
        'items'           => array_map(fn($l) => [
            'item_id'  => (string) $l['item_id'],
            'name'     => (string) $l['name'],
            'price'    => (float) $l['price'],
            'qty'      => (int) $l['qty'],
            'subtotal' => (float) $l['subtotal'],
        ], $o['items'] ?? []),
        'total'           => (float) $o['total'],
        'created_at'      => iso($o['created_at'] ?? null),
        'created_by_name' => (string) ($o['created_by_name'] ?? ''),
        'customer_name'   => $o['customer_name'] ?? null,
        'customer_phone'  => $o['customer_phone'] ?? null,
        'fulfillment'     => $o['fulfillment'] ?? null,
        'note'            => $o['note'] ?? null,
        'payment'         => $pay ? [
            'method'          => (string) $pay['method'],
            'amount_received' => (float) $pay['amount_received'],
            'change'          => (float) $pay['change'],
            'paid_at'         => iso($pay['paid_at'] ?? null),
            'received_by'     => (string) ($pay['received_by'] ?? ''),
        ] : null,
    ];
}

/**
 * Turn the cart sent by the browser into order lines.
 * Prices are re-read from the database and never trusted from the browser.
 * Returns [lines, total].
 */
function build_order_lines(mixed $cart, int $maxQty): array
{
    if (!is_array($cart) || !$cart) {
        throw new HttpError(422, 'Add at least one item to the order.');
    }
    $qty = [];
    foreach ($cart as $line) {
        $id = is_array($line) ? (string) ($line['id'] ?? '') : '';
        $n  = is_array($line) ? (int) ($line['qty'] ?? 0) : 0;
        if (!is_oid($id) || $n < 1 || $n > $maxQty) {
            throw new HttpError(422, 'Invalid item or quantity.');
        }
        $qty[$id] = ($qty[$id] ?? 0) + $n;
    }

    $found = [];
    $ids   = array_map(fn($i) => new ObjectId((string) $i), array_keys($qty));
    foreach (col('menu_items')->find(['_id' => ['$in' => $ids], 'available' => true]) as $m) {
        $found[(string) $m['_id']] = $m;
    }
    if (count($found) !== count($qty)) {
        throw new HttpError(409, 'An item is no longer available. Reload and try again.');
    }

    $lines = [];
    $total = 0.0;
    foreach ($qty as $id => $n) {
        $m     = $found[(string) $id];
        $price = (float) $m['price'];
        $sub   = round($price * $n, 2);
        $total += $sub;
        // Keep a copy of name and price, so old orders never change when the menu changes.
        $lines[] = ['item_id' => $m['_id'], 'name' => $m['name'], 'price' => $price, 'qty' => $n, 'subtotal' => $sub];
    }
    return [$lines, round($total, 2)];
}

/** Insert a new Pending order and return it. $extra holds who made it. */
function create_order(array $lines, float $total, array $extra): array
{
    $doc = [
        'order_no'   => next_sequence('orders'),
        'status'     => 'Pending',
        'items'      => $lines,
        'total'      => $total,
        'created_at' => new UTCDateTime(),
    ] + $extra;
    $res = col('orders')->insertOne($doc);
    return order_out(['_id' => $res->getInsertedId()] + $doc);
}
