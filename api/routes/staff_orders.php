<?php
declare(strict_types=1);

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

// Counter orders, billing and receipts: Admin and Cashier. The dashboard is open to every staff role.
return function (Router $r): void {

    // ---------- dashboard ----------
    $r->add('GET', '/staff/dashboard', function () {
        auth_staff();
        $start  = day_start();
        $orders = col('orders');

        $sum = $orders->aggregate([
            ['$match' => ['status' => 'Completed', 'payment.paid_at' => ['$gte' => $start]]],
            ['$group' => ['_id' => null, 'total' => ['$sum' => '$total']]],
        ])->toArray();

        return [
            'orders_today'  => $orders->countDocuments(['created_at' => ['$gte' => $start]]),
            'revenue_today' => (float) ($sum[0]['total'] ?? 0),
            'pending'       => $orders->countDocuments(['status' => 'Pending']),
            'menu_count'    => col('menu_items')->countDocuments(['available' => true]),
            'recent'        => array_map('order_out', $orders->find([], ['sort' => ['created_at' => -1], 'limit' => 8])->toArray()),
        ];
    });

    // ---------- create an order at the counter ----------
    $r->add('POST', '/staff/orders', function () {
        $user = auth_staff(['Admin', 'Cashier']);
        [$lines, $total] = build_order_lines(body()['items'] ?? null, 99);
        $order = create_order($lines, $total, [
            'source'          => 'counter',
            'created_by'      => new ObjectId($user['id']),
            'created_by_name' => $user['full_name'],
        ]);
        respond(['order' => $order], 201);
    });

    // ---------- list orders: ?status=Pending|Completed&limit=8 ----------
    $r->add('GET', '/staff/orders', function () {
        auth_staff(['Admin', 'Cashier']);
        $status = (string) ($_GET['status'] ?? '');
        $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
        $filter = in_array($status, ['Pending', 'Completed'], true) ? ['status' => $status] : [];
        // Oldest pending first (first come, first served); most recently paid first.
        $sort   = $status === 'Pending' ? ['created_at' => 1] : ($status === 'Completed' ? ['payment.paid_at' => -1] : ['created_at' => -1]);
        $rows   = col('orders')->find($filter, ['sort' => $sort, 'limit' => $limit])->toArray();
        return ['orders' => array_map('order_out', $rows)];
    });

    // ---------- one order (for billing and the receipt) ----------
    $r->add('GET', '/staff/orders/{id}', function (array $p) {
        auth_staff(['Admin', 'Cashier']);
        $o = col('orders')->findOne(['_id' => oid($p['id'], 'Order')]);
        if (!$o) {
            throw new HttpError(404, 'Order not found.');
        }
        return ['order' => order_out($o), 'business' => [
            'name' => env('BUSINESS_NAME', 'Limbaga’s Hitoan'), 'address' => env('BUSINESS_ADDRESS', ''),
        ]];
    });

    // ---------- confirm payment ----------
    $r->add('POST', '/staff/orders/{id}/pay', function (array $p) {
        $user = auth_staff(['Admin', 'Cashier']);
        $b    = body();
        $id   = oid($p['id'], 'Order');

        $method = field($b, 'method');
        if (!in_array($method, PAY_METHODS, true)) {
            throw new HttpError(422, 'Choose a payment method.');
        }
        $orders = col('orders');
        $o      = $orders->findOne(['_id' => $id]);
        if (!$o) {
            throw new HttpError(404, 'Order not found.');
        }
        if (($o['status'] ?? '') !== 'Pending') {
            throw new HttpError(409, 'This order is already paid.');
        }

        $total    = (float) $o['total'];
        $received = (float) ($b['received'] ?? 0);
        if ($method === 'Cash') {
            if ($received + 0.001 < $total) {
                throw new HttpError(422, 'Amount received is less than the total.');
            }
            $change = round($received - $total, 2);
        } else {
            $received = $total;
            $change   = 0.0;
        }

        // Only a still-Pending order can be paid, so two clicks can never pay it twice.
        $res = $orders->updateOne(['_id' => $id, 'status' => 'Pending'], ['$set' => [
            'status'  => 'Completed',
            'payment' => ['method' => $method, 'amount_received' => $received, 'change' => $change,
                          'paid_at' => new UTCDateTime(), 'received_by' => $user['full_name'],
                          'received_by_id' => new ObjectId($user['id'])],
        ]]);
        if ($res->getModifiedCount() !== 1) {
            throw new HttpError(409, 'This order is already paid.');
        }
        return ['order' => order_out($orders->findOne(['_id' => $id]))];
    });
};
