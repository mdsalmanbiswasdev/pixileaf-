<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/razorpay.php';

require_admin();

$pdo = db();
$error = null;

/*
|--------------------------------------------------------------------------
| Order actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $id = (int)($_POST['order_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');

    if ($id < 1) {
        $error = 'Invalid order.';
    }

    // Confirm collected COD payment
    elseif ($action === 'collect-cod') {
        $pdo->beginTransaction();

        try {
            if (!filter_var(getenv('ALLOW_COD') ?: 'false', FILTER_VALIDATE_BOOLEAN)) {
                throw new RuntimeException('COD is disabled.');
            }

            $q = $pdo->prepare(
                'SELECT order_number,status,payment_status FROM orders WHERE id=? FOR UPDATE'
            );
            $q->execute([$id]);
            $order = $q->fetch();

            $q = $pdo->prepare(
                "SELECT id FROM payments WHERE order_id=? AND provider='cod' AND status='pending' FOR UPDATE"
            );
            $q->execute([$id]);
            $payment = $q->fetch();

            if (!$order || $order['status'] !== 'delivered'
                || $order['payment_status'] !== 'pending' || !$payment) {
                throw new RuntimeException('Confirm COD only after delivery and collection are verified.');
            }

            $pdo->prepare(
                "UPDATE payments SET status='paid',provider_payment_id=? WHERE id=?"
            )->execute(['COD-' . $order['order_number'], $payment['id']]);

            $pdo->prepare(
                "UPDATE orders SET payment_status='paid' WHERE id=?"
            )->execute([$id]);

            audit_admin('confirm_cod_collected', 'order', (string)$id);

            $pdo->commit();
            redirect('admin/orders.php?id=' . $id);

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }

    // Razorpay refund
    elseif ($action === 'refund') {
        $pdo->beginTransaction();

        try {
            $q = $pdo->prepare(
                'SELECT order_number,payment_status FROM orders WHERE id=? FOR UPDATE'
            );
            $q->execute([$id]);
            $order = $q->fetch();

            $q = $pdo->prepare(
                "SELECT id,provider_payment_id,amount_paise
                 FROM payments
                 WHERE order_id=? AND provider='razorpay' AND status='paid'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE"
            );
            $q->execute([$id]);
            $payment = $q->fetch();

            if (!$order || $order['payment_status'] !== 'paid'
                || !$payment || !$payment['provider_payment_id']) {
                throw new RuntimeException('Only a verified Razorpay payment can be refunded.');
            }

            $q = $pdo->prepare(
                "SELECT COALESCE(SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.amount')) AS UNSIGNED)),0)
                 FROM payment_events
                 WHERE payment_id=? AND event_type='refund.processed'"
            );
            $q->execute([$payment['id']]);
            $alreadyRefunded = (int)$q->fetchColumn();

            $refundAmount = (int)$payment['amount_paise'] - $alreadyRefunded;

            if ($refundAmount <= 0) {
                throw new RuntimeException('This payment has already been fully refunded.');
            }

            $q = $pdo->prepare(
                'SELECT id,status FROM refunds WHERE payment_id=? FOR UPDATE'
            );
            $q->execute([$payment['id']]);
            $existing = $q->fetch();

            if ($existing && in_array($existing['status'], ['requested', 'pending'], true)) {
                throw new RuntimeException('A refund is already pending.');
            }

            if ($existing) {
                $pdo->prepare(
                    "UPDATE refunds SET status='requested',provider_refund_id=NULL,amount_paise=? WHERE id=?"
                )->execute([$refundAmount, $existing['id']]);
            } else {
                $pdo->prepare(
                    "INSERT INTO refunds(order_id,payment_id,amount_paise,status)
                     VALUES(?,?,?,'requested')"
                )->execute([$id, $payment['id'], $refundAmount]);
            }

            $pdo->commit();

            try {
                $result = razorpay_request(
                    'POST',
                    'payments/' . rawurlencode($payment['provider_payment_id']) . '/refund',
                    [
                        'amount' => $refundAmount,
                        'notes' => ['reason' => 'Admin requested refund']
                    ]
                );

                $remoteStatus = ($result['status'] ?? '') === 'failed'
                    ? 'failed'
                    : 'pending';

                $pdo->prepare(
                    'UPDATE refunds SET provider_refund_id=?,status=? WHERE payment_id=?'
                )->execute([
                    $result['id'] ?? null,
                    $remoteStatus,
                    $payment['id']
                ]);

                audit_admin('request_refund', 'order', (string)$id, [
                    'provider_status' => $remoteStatus
                ]);

                redirect('admin/orders.php?id=' . $id);

            } catch (Throwable $e) {
                $pdo->prepare(
                    "UPDATE refunds SET status='pending'
                     WHERE payment_id=? AND status='requested'"
                )->execute([$payment['id']]);

                audit_admin('refund_request_uncertain', 'order', (string)$id);

                error_log('Refund request uncertain for order ' . $id . ': ' . $e->getMessage());

                $error = 'Refund status is uncertain. Check the Razorpay dashboard before retrying.';
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }

    // Update order status
    elseif ($action === 'status') {
        $status = (string)($_POST['status'] ?? '');

        $allowed = [
            'confirmed',
            'processing',
            'shipped',
            'delivered',
            'cancelled'
        ];

        if (!in_array($status, $allowed, true)) {
            $error = 'Invalid order status.';
        } else {
            $pdo->beginTransaction();

            try {
                $q = $pdo->prepare(
                    'SELECT order_number,status,payment_status,coupon_id
                     FROM orders WHERE id=? FOR UPDATE'
                );
                $q->execute([$id]);
                $order = $q->fetch();

                if (!$order) {
                    throw new RuntimeException('Order not found.');
                }

                $codEnabled = filter_var(
                    getenv('ALLOW_COD') ?: 'false',
                    FILTER_VALIDATE_BOOLEAN
                );

                if (in_array($status, ['confirmed','processing','shipped','delivered'], true)
                    && $order['payment_status'] !== 'paid' && !$codEnabled) {
                    throw new RuntimeException('Only paid orders or enabled COD orders may be fulfilled.');
                }

                // Release reserved inventory when eligible cancellation occurs
                if ($status === 'cancelled'
                    && $order['status'] !== 'cancelled'
                    && !in_array($order['status'], ['shipped','delivered','refunded'], true)
                    && $order['payment_status'] !== 'paid') {

                    $q = $pdo->prepare(
                        'SELECT product_id,variant_id,quantity
                         FROM order_items WHERE order_id=? FOR UPDATE'
                    );
                    $q->execute([$id]);

                    foreach ($q as $item) {
                        if ($item['variant_id'] !== null) {
                            $pdo->prepare(
                                'UPDATE product_variants SET stock=stock+? WHERE id=?'
                            )->execute([$item['quantity'], $item['variant_id']]);
                        } else {
                            $pdo->prepare(
                                'UPDATE products SET stock=stock+? WHERE id=?'
                            )->execute([$item['quantity'], $item['product_id']]);
                        }

                        $pdo->prepare(
                            'INSERT INTO inventory_movements
                             (product_id,variant_id,admin_user_id,quantity_change,reason)
                             VALUES(?,?,?,?,?)'
                        )->execute([
                            $item['product_id'],
                            $item['variant_id'],
                            current_user()['id'],
                            (int)$item['quantity'],
                            'Released after admin cancellation'
                        ]);
                    }

                    if ($order['coupon_id']) {
                        $pdo->prepare(
                            'DELETE FROM coupon_redemptions WHERE order_id=?'
                        )->execute([$id]);

                        $pdo->prepare(
                            'UPDATE coupons SET used_count=GREATEST(used_count-1,0) WHERE id=?'
                        )->execute([$order['coupon_id']]);
                    }

                    $pdo->prepare(
                        "UPDATE payments SET status='cancelled'
                         WHERE order_id=? AND status IN ('created','pending')"
                    )->execute([$id]);
                }

                $pdo->prepare(
                    "UPDATE orders
                     SET status=?,
                     payment_status=IF(?='cancelled' AND payment_status<>'paid','cancelled',payment_status),
                     reservation_expires_at=IF(?='cancelled',NULL,reservation_expires_at)
                     WHERE id=?"
                )->execute([$status, $status, $status, $id]);

                if ($status === 'shipped') {
                    $tracking = trim((string)($_POST['tracking_number'] ?? ''));
                    $carrier = trim((string)($_POST['carrier'] ?? ''));
                    $trackingUrl = trim((string)($_POST['tracking_url'] ?? ''));

                    if ($trackingUrl !== ''
                        && (!filter_var($trackingUrl, FILTER_VALIDATE_URL)
                        || !str_starts_with($trackingUrl, 'https://'))) {
                        throw new RuntimeException('Enter a valid HTTPS tracking URL.');
                    }

                    $pdo->prepare(
                        "INSERT INTO shipments
                         (order_id,carrier,tracking_number,tracking_url,status,shipped_at)
                         VALUES(?,?,?,?,'shipped',NOW())
                         ON DUPLICATE KEY UPDATE
                         carrier=VALUES(carrier),
                         tracking_number=VALUES(tracking_number),
                         tracking_url=VALUES(tracking_url),
                         status='shipped',
                         shipped_at=NOW()"
                    )->execute([
                        $id,
                        $carrier ?: null,
                        $tracking ?: null,
                        $trackingUrl ?: null
                    ]);
                }

                if ($status === 'delivered') {
                    $pdo->prepare(
                        "UPDATE shipments SET status='delivered',delivered_at=NOW() WHERE order_id=?"
                    )->execute([$id]);
                }

                if ($status === 'cancelled') {
                    $pdo->prepare(
                        "UPDATE shipments SET status='cancelled' WHERE order_id=?"
                    )->execute([$id]);
                }

                audit_admin('status_change', 'order', (string)$id, [
                    'status' => $status
                ]);

                $pdo->commit();
                redirect('admin/orders.php?id=' . $id);

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    } else {
        $error = 'Unknown order action.';
    }
}

/*
|--------------------------------------------------------------------------
| Filters and order list
|--------------------------------------------------------------------------
*/

$selectedId = (int)($_GET['id'] ?? 0);
$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? '');

$validFilters = [
    'pending_payment','confirmed','processing','shipped',
    'delivered','cancelled','refunded'
];

$where = [];
$params = [];

if ($statusFilter !== '' && in_array($statusFilter, $validFilters, true)) {
    $where[] = 'o.status=?';
    $params[] = $statusFilter;
}

if ($search !== '') {
    $where[] = '(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}

$sql = '
    SELECT o.id,o.order_number,o.status,o.payment_status,
           o.total_paise,o.created_at,u.name customer_name,
           u.email customer_email
    FROM orders o
    JOIN users u ON u.id=o.user_id
';

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY o.id DESC LIMIT 100';

$q = $pdo->prepare($sql);
$q->execute($params);
$orders = $q->fetchAll();

/*
|--------------------------------------------------------------------------
| Selected order details
|--------------------------------------------------------------------------
*/

$selected = null;
$items = [];
$payments = [];
$refunds = [];
$shipment = null;

if ($selectedId > 0) {
    $q = $pdo->prepare(
        'SELECT o.*,u.name customer_name,u.email customer_email,
                u.phone customer_phone
         FROM orders o
         JOIN users u ON u.id=o.user_id
         WHERE o.id=?'
    );
    $q->execute([$selectedId]);
    $selected = $q->fetch();

    if ($selected) {
        $itemsQuery = $pdo->prepare(
            'SELECT * FROM order_items WHERE order_id=? ORDER BY id'
        );
        $itemsQuery->execute([$selectedId]);
        $items = $itemsQuery->fetchAll();

        $paymentQuery = $pdo->prepare(
            'SELECT * FROM payments WHERE order_id=? ORDER BY id DESC'
        );
        $paymentQuery->execute([$selectedId]);
        $payments = $paymentQuery->fetchAll();

        $refundQuery = $pdo->prepare(
            'SELECT * FROM refunds WHERE order_id=? ORDER BY id DESC'
        );
        $refundQuery->execute([$selectedId]);
        $refunds = $refundQuery->fetchAll();

        $shipmentQuery = $pdo->prepare(
            'SELECT * FROM shipments WHERE order_id=? LIMIT 1'
        );
        $shipmentQuery->execute([$selectedId]);
        $shipment = $shipmentQuery->fetch() ?: null;
    }
}

$address = [];

if ($selected && !empty($selected['shipping_address_snapshot'])) {
    $address = json_decode(
        (string)$selected['shipping_address_snapshot'],
        true
    ) ?: [];
}

render_header('Orders admin', 'Manage orders, payments and fulfillment.', false);
?>

<style>
.orders-toolbar {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    align-items:center;
    margin-bottom:22px;
}
.orders-toolbar input,
.orders-toolbar select {
    padding:12px 14px;
    border:1px solid #deded8;
    border-radius:8px;
    background:#fff;
    min-height:44px;
}
.orders-toolbar input { flex:1; min-width:190px; }
.orders-table-wrap { overflow-x:auto; }
.orders-table {
    width:100%;
    border-collapse:collapse;
    min-width:760px;
}
.orders-table th,
.orders-table td {
    padding:14px 12px;
    border-bottom:1px solid #ecece7;
    text-align:left;
    vertical-align:middle;
}
.orders-table th {
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:.06em;
    color:#777;
}
.orders-table td { font-size:14px; }
.order-status {
    display:inline-block;
    padding:5px 9px;
    border-radius:30px;
    background:#edf2e9;
    font-size:12px;
    font-weight:600;
}
.order-detail-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}
.order-detail-grid .panel { min-width:0; }
.order-form {
    display:grid;
    gap:12px;
    margin-top:16px;
}
.order-form input,
.order-form select {
    width:100%;
    padding:11px 12px;
    border:1px solid #deded8;
    border-radius:7px;
}
.order-actions {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:14px;
}
.order-muted { color:#777; font-size:13px; }
.order-product-row {
    display:flex;
    justify-content:space-between;
    gap:16px;
    padding:12px 0;
    border-bottom:1px solid #eee;
}
.order-section { margin-top:24px; }
@media(max-width:700px) {
    .order-detail-grid { grid-template-columns:1fr; }
    .orders-toolbar { align-items:stretch; }
}
</style>

<div class="wrap page-intro">
    <span class="eyebrow">Store management</span>
    <h1>Orders</h1>
    <p>Review purchases, verify payments and manage delivery.</p>
    <a href="<?= e(url('admin/index.php')) ?>">Back to dashboard</a>
</div>

<div class="wrap section">

    <?php if ($error): ?>
        <p class="alert" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <section class="panel">
        <h2>All orders</h2>

        <form method="get" class="orders-toolbar">
            <input
                type="search"
                name="q"
                placeholder="Search order, customer, email or phone"
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($validFilters as $filter): ?>
                    <option value="<?= e($filter) ?>" <?= $statusFilter === $filter ? 'selected' : '' ?>>
                        <?= e(ucwords(str_replace('_', ' ', $filter))) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Search</button>
            <a class="button" href="<?= e(url('admin/orders.php')) ?>">Reset</a>
        </form>

        <div class="orders-table-wrap">
            <table class="orders-table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th>Order status</th>
                        <th>Payment</th>
                        <th>Total</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$orders): ?>
                    <tr>
                        <td colspan="7">No orders found.</td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td>
                            <strong><?= e($order['order_number']) ?></strong>
                        </td>
                        <td>
                            <?= e($order['customer_name']) ?><br>
                            <span class="order-muted"><?= e($order['customer_email']) ?></span>
                        </td>
                        <td><?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?></td>
                        <td><span class="order-status"><?= e(ucwords(str_replace('_', ' ', $order['status']))) ?></span></td>
                        <td><?= e(ucwords($order['payment_status'])) ?></td>
                        <td><strong><?= e(money((int)$order['total_paise'])) ?></strong></td>
                        <td>
                            <a class="button" href="<?= e(url('admin/orders.php?id=' . (int)$order['id'])) ?>">
                                View order
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($selected): ?>

        <div class="order-section">
            <div class="page-intro">
                <span class="eyebrow">Order details</span>
                <h2><?= e($selected['order_number']) ?></h2>
                <p>
                    Created <?= e(date('d M Y, h:i A', strtotime($selected['created_at']))) ?>
                </p>
            </div>

            <div class="order-detail-grid">

                <section class="panel">
                    <h2>Customer</h2>
                    <p><strong><?= e($selected['customer_name']) ?></strong></p>
                    <p><?= e($selected['customer_email']) ?></p>
                    <p><?= e($selected['customer_phone'] ?? '') ?></p>
                </section>

                <section class="panel">
                    <h2>Delivery address</h2>
                    <p><strong><?= e($address['recipient_name'] ?? '') ?></strong></p>
                    <p><?= e($address['phone'] ?? '') ?></p>
                    <p>
                        <?= e($address['line1'] ?? '') ?>
                        <?= e($address['line2'] ?? '') ?><br>
                        <?= e($address['city'] ?? '') ?>,
                        <?= e($address['state'] ?? '') ?>
                        <?= e($address['postal_code'] ?? '') ?>
                    </p>
                </section>

                <section class="panel">
                    <h2>Order summary</h2>
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <strong><?= e(money((int)$selected['subtotal_paise'])) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Discount</span>
                        <strong>-<?= e(money((int)$selected['discount_paise'])) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Shipping</span>
                        <strong><?= e(money((int)$selected['shipping_paise'])) ?></strong>
                    </div>
                    <div class="summary-row summary-total">
                        <span>Total</span>
                        <strong><?= e(money((int)$selected['total_paise'])) ?></strong>
                    </div>
                </section>

                <section class="panel">
                    <h2>Current status</h2>
                    <p>Order: <strong><?= e(ucwords(str_replace('_', ' ', $selected['status']))) ?></strong></p>
                    <p>Payment: <strong><?= e(ucwords($selected['payment_status'])) ?></strong></p>
                    <?php if ($selected['reservation_expires_at']): ?>
                        <p class="order-muted">
                            Reservation expires:
                            <?= e($selected['reservation_expires_at']) ?>
                        </p>
                    <?php endif; ?>
                </section>

            </div>

            <section class="panel order-section">
                <h2>Products ordered</h2>

                <?php foreach ($items as $item): ?>
                    <div class="order-product-row">
                        <div>
                            <strong><?= e($item['name_snapshot']) ?></strong>
                            <?php if ($item['variant_snapshot']): ?>
                                <br><span class="order-muted"><?= e($item['variant_snapshot']) ?></span>
                            <?php endif; ?>
                            <br><span class="order-muted">
                                SKU: <?= e($item['sku_snapshot']) ?>
                                · Qty: <?= (int)$item['quantity'] ?>
                            </span>
                        </div>
                        <strong><?= e(money((int)$item['line_total_paise'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </section>

            <div class="order-detail-grid order-section">

                <section class="panel">
                    <h2>Update order status</h2>

                    <form method="post" class="order-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="order_id" value="<?= (int)$selected['id'] ?>">

                        <label for="order-status">New status</label>
                        <select name="status" id="order-status" required>
                            <?php foreach (['confirmed','processing','shipped','delivered','cancelled'] as $status): ?>
                                <option value="<?= e($status) ?>" <?= $selected['status'] === $status ? 'selected' : '' ?>>
                                    <?= e(ucwords($status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <p class="order-muted">
                            When selecting Shipped, enter the courier information below.
                        </p>

                        <label for="carrier">Courier / Carrier</label>
                        <input id="carrier" name="carrier" value="<?= e($shipment['carrier'] ?? '') ?>" placeholder="Courier name">

                        <label for="tracking-number">Tracking number</label>
                        <input id="tracking-number" name="tracking_number" value="<?= e($shipment['tracking_number'] ?? '') ?>" placeholder="Tracking number">

                        <label for="tracking-url">Tracking URL (HTTPS)</label>
                        <input id="tracking-url" type="url" name="tracking_url" value="<?= e($shipment['tracking_url'] ?? '') ?>" placeholder="https://...">

                        <button type="submit">Save order status</button>
                    </form>
                </section>

                <section class="panel">
                    <h2>Shipment information</h2>

                    <?php if ($shipment): ?>
                        <p>Carrier: <?= e($shipment['carrier'] ?? 'Not provided') ?></p>
                        <p>Tracking number: <?= e($shipment['tracking_number'] ?? 'Not provided') ?></p>
                        <p>Shipment status: <?= e($shipment['status']) ?></p>
                        <?php if ($shipment['tracking_url']): ?>
                            <a href="<?= e($shipment['tracking_url']) ?>" target="_blank" rel="noopener noreferrer">
                                Open tracking page
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="order-muted">Shipment has not been created yet.</p>
                    <?php endif; ?>
                </section>

            </div>

            <section class="panel order-section">
                <h2>Payment records</h2>

                <?php if (!$payments): ?>
                    <p class="order-muted">No payment records found.</p>
                <?php endif; ?>

                <?php foreach ($payments as $payment): ?>
                    <div class="order-product-row">
                        <div>
                            <strong><?= e(strtoupper($payment['provider'])) ?></strong>
                            <br><span class="order-muted">
                                Status: <?= e($payment['status']) ?>
                                · <?= e($payment['currency']) ?>
                            </span>
                            <?php if ($payment['provider_payment_id']): ?>
                                <br><span class="order-muted">
                                    Payment ID: <?= e($payment['provider_payment_id']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <strong><?= e(money((int)$payment['amount_paise'])) ?></strong>
                    </div>
                <?php endforeach; ?>

                <?php if (getenv('ALLOW_COD') && $selected['payment_status'] === 'pending'
                    && $selected['status'] === 'delivered'): ?>
                    <form method="post" class="order-actions"
                          data-confirm="Confirm that the COD money has actually been collected?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="collect-cod">
                        <input type="hidden" name="order_id" value="<?= (int)$selected['id'] ?>">
                        <button type="submit">Confirm COD collected</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="panel order-section">
                <h2>Refund records</h2>

                <?php if (!$refunds): ?>
                    <p class="order-muted">No refund records.</p>
                <?php endif; ?>

                <?php foreach ($refunds as $refund): ?>
                    <div class="order-product-row">
                        <div>
                            <strong>Refund #<?= (int)$refund['id'] ?></strong>
                            <br><span class="order-muted">
                                Status: <?= e($refund['status']) ?>
                            </span>
                            <?php if ($refund['provider_refund_id']): ?>
                                <br><span class="order-muted">
                                    Provider ID: <?= e($refund['provider_refund_id']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <strong><?= e(money((int)$refund['amount_paise'])) ?></strong>
                    </div>
                <?php endforeach; ?>

                <?php
                $hasPaidRazorpay = false;
                foreach ($payments as $payment) {
                    if ($payment['provider'] === 'razorpay'
                        && $payment['status'] === 'paid'
                        && !empty($payment['provider_payment_id'])) {
                        $hasPaidRazorpay = true;
                        break;
                    }
                }
                ?>

                <?php if ($hasPaidRazorpay && $selected['payment_status'] === 'paid'): ?>
                    <form method="post" class="order-actions"
                          data-confirm="Request a refund through Razorpay?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="refund">
                        <input type="hidden" name="order_id" value="<?= (int)$selected['id'] ?>">
                        <button type="submit">Request Razorpay refund</button>
                    </form>
                    <p class="order-muted">
                        Refund requests are sent to Razorpay. Check the provider dashboard if a request has uncertain status.
                    </p>
                <?php endif; ?>
            </section>

        </div>

    <?php elseif ($selectedId > 0): ?>

        <p class="alert">Order not found.</p>

    <?php endif; ?>

</div>

<?php render_footer(); ?>