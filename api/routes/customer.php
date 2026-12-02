<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;

// Online orders. A customer token can only ever see and create their own orders.
return function (Router $r): void {

    $r->add('POST', '/customer/orders', function () {
        $customer = auth_customer();
        $b        = body();

        $fulfil = field($b, 'fulfillment');
        if (!in_array($fulfil, ['Pickup', 'Dine-in'], true)) {
            throw new HttpError(422, 'Choose Pickup or Dine-in.');
        }
        $note = mb_substr(field($b, 'note'), 0, 100);
        $cid  = new ObjectId($customer['id']);

        if (col('orders')->countDocuments(['customer_id' => $cid, 'status' => 'Pending']) >= 3) {
            throw new HttpError(409, 'You already have 3 orders waiting at the counter. Please pick them up first.');
        }

        [$lines, $total] = build_order_lines($b['items'] ?? null, 20);
        $order = create_order($lines, $total, [
            'source'          => 'online',
            'created_by'      => null,
            'created_by_name' => $customer['full_name'] . ' (online)',
            'customer_id'     => $cid,
            'customer_name'   => $customer['full_name'],
            'customer_phone'  => $customer['phone'],
            'fulfillment'     => $fulfil,
            'note'            => $note,
        ]);
        respond(['order' => $order], 201);
    });

    $r->add('GET', '/customer/orders', function () {
        $customer = auth_customer();
        $orders   = col('orders')->find(
            ['customer_id' => new ObjectId($customer['id'])],
            ['sort' => ['created_at' => -1], 'limit' => 20]
        );
        return ['orders' => array_map('order_out', iterator_to_array($orders, false))];
    });
};
