<?php
declare(strict_types=1);

// Sales report: Admin and Manager. GET /staff/sales?range=today|week|month|custom&from=YYYY-MM-DD&to=YYYY-MM-DD
return function (Router $r): void {

    $r->add('GET', '/staff/sales', function () {
        auth_staff(['Admin', 'Manager']);

        $today = date('Y-m-d');
        $range = (string) ($_GET['range'] ?? 'today');
        switch ($range) {
            case 'week':
                $from = date('Y-m-d', strtotime('monday this week'));
                $to   = $today;
                break;
            case 'month':
                $from = date('Y-m-01');
                $to   = $today;
                break;
            case 'custom':
                $from = (string) ($_GET['from'] ?? $today);
                $to   = (string) ($_GET['to'] ?? $today);
                foreach (['from', 'to'] as $k) {
                    $d = DateTime::createFromFormat('Y-m-d', $$k);
                    if (!$d || $d->format('Y-m-d') !== $$k) {
                        $$k = $today;
                    }
                }
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }
                break;
            default:
                $range = 'today';
                $from  = $to = $today;
        }

        $tz    = new DateTimeZone('Asia/Manila');
        $start = day_start($from);
        $end   = new MongoDB\BSON\UTCDateTime((new DateTimeImmutable($to . ' 00:00:00', $tz))->modify('+1 day')->getTimestamp() * 1000);
        $match = ['$match' => ['status' => 'Completed', 'payment.paid_at' => ['$gte' => $start, '$lt' => $end]]];
        $orders = col('orders');

        $sum   = $orders->aggregate([$match, ['$group' => ['_id' => null, 'n' => ['$sum' => 1], 'total' => ['$sum' => '$total']]]])->toArray();
        $count = (int) ($sum[0]['n'] ?? 0);
        $sales = (float) ($sum[0]['total'] ?? 0);

        $byDay = $orders->aggregate([$match,
            ['$group' => ['_id' => ['$dateToString' => ['format' => '%Y-%m-%d', 'date' => '$payment.paid_at', 'timezone' => 'Asia/Manila']],
                          'n' => ['$sum' => 1], 'total' => ['$sum' => '$total']]],
            ['$sort' => ['_id' => 1]],
        ])->toArray();

        $byPay = $orders->aggregate([$match,
            ['$group' => ['_id' => '$payment.method', 'n' => ['$sum' => 1], 'total' => ['$sum' => '$total']]],
            ['$sort' => ['total' => -1]],
        ])->toArray();

        $best = $orders->aggregate([$match,
            ['$unwind' => '$items'],
            ['$group' => ['_id' => '$items.item_id', 'name' => ['$first' => '$items.name'],
                          'qty' => ['$sum' => '$items.qty'], 'sales' => ['$sum' => '$items.subtotal']]],
            ['$sort' => ['qty' => -1, 'sales' => -1]],
            ['$limit' => 10],
        ])->toArray();

        return [
            'range'     => $range, 'from' => $from, 'to' => $to,
            'count'     => $count, 'sales' => $sales, 'average' => $count > 0 ? round($sales / $count, 2) : 0.0,
            'by_day'    => array_map(fn($d) => ['date' => (string) $d['_id'], 'orders' => (int) $d['n'], 'total' => (float) $d['total']], $byDay),
            'by_method' => array_map(fn($d) => ['method' => (string) $d['_id'], 'orders' => (int) $d['n'], 'total' => (float) $d['total']], $byPay),
            'best'      => array_map(fn($d) => ['name' => (string) $d['name'], 'qty' => (int) $d['qty'], 'sales' => (float) $d['sales']], $best),
        ];
    });
};
