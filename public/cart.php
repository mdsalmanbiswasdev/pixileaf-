<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string)($_POST['action'] ?? '');
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

    if ($action === 'coupon') {
        $_SESSION['coupon_code'] = strtoupper(trim((string)($_POST['coupon'] ?? '')));
        redirect('cart.php');
    }

    if ($action === 'clear-coupon') {
        unset($_SESSION['coupon_code']);
        redirect('cart.php');
    }

    if ($action === 'buy-now' && !current_user()) {
        flash('notice', 'Sign in before starting checkout.');
        redirect('login.php');
    }

    $id = (int)($_POST['product_id'] ?? 0);
    $variantId = (int)($_POST['variant_id'] ?? 0);

    if ($action === 'add' || $action === 'update' || $action === 'buy-now') {

        $quantity = filter_var(
            $_POST['quantity'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 99]]
        );

        $stmt = db()->prepare(
            'SELECT p.slug,p.is_active,p.is_demo,
            v.id variant_id,
            EXISTS(
                SELECT 1 FROM product_variants av
                WHERE av.product_id=p.id AND av.is_active=1
            ) has_variants,
            IF(v.id IS NULL,p.stock,v.stock) stock
            FROM products p
            LEFT JOIN product_variants v
            ON v.id=? AND v.product_id=p.id AND v.is_active=1
            WHERE p.id=?'
        );

        $stmt->execute([$variantId ?: null, $id]);
        $product = $stmt->fetch();

        if (
            !$product ||
            !$product['is_active'] ||
            $product['is_demo'] ||
            ($variantId > 0 && !$product['variant_id']) ||
            ($variantId === 0 && $product['has_variants']) ||
            !$quantity ||
            $quantity > (int)$product['stock']
        ) {

            if ($isAjax) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');

                echo json_encode([
                    'success' => false,
                    'message' => 'That quantity is unavailable. Please check the current stock.'
                ]);

                exit;
            }

            flash('notice', 'That quantity is unavailable. Please check the current stock.');

            if ($product && !empty($product['slug'])) {
                redirect(product_url($product['slug']));
            }

            redirect('cart.php');
        }

        if (current_user()) {

            $pdo = db();

            $pdo->prepare(
                'INSERT INTO carts(user_id) VALUES(?)
                ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)'
            )->execute([current_user()['id']]);

            $cartId = (int)$pdo->lastInsertId();

            if ($action === 'add' || $action === 'buy-now') {

                $pdo->prepare(
                    'INSERT INTO cart_items(cart_id,product_id,variant_id,quantity)
                    VALUES(?,?,?,?)
                    ON DUPLICATE KEY UPDATE quantity=LEAST(quantity+VALUES(quantity),99)'
                )->execute([$cartId, $id, $variantId ?: null, $quantity]);

            } else {

                $pdo->prepare(
                    'INSERT INTO cart_items(cart_id,product_id,variant_id,quantity)
                    VALUES(?,?,?,?)
                    ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)'
                )->execute([$cartId, $id, $variantId ?: null, $quantity]);

            }

        } else {

            $key = $id . ($variantId ? ':' . $variantId : '');
            $existing = (int)($_SESSION['cart'][$key] ?? 0);

            $_SESSION['cart'][$key] = $action === 'add'
                ? min(99, $existing + $quantity)
                : $quantity;
        }

        if ($action === 'buy-now') {
            redirect('checkout.php');
        }

        if ($action === 'add' && $isAjax) {

            header('Content-Type: application/json; charset=utf-8');

            echo json_encode([
                'success' => true,
                'message' => 'Plant added to your cart successfully.',
                'cartCount' => cart_count()
            ]);

            exit;
        }

        if ($action === 'add') {
            flash('success', 'Plant added to your cart successfully.');
            redirect(product_url($product['slug']));
        }

        flash('success', 'Your cart has been updated.');
        redirect('cart.php');
    }

    if ($action === 'remove') {

        if (current_user()) {

            db()->prepare(
                'DELETE ci FROM cart_items ci
                JOIN carts c ON c.id=ci.cart_id
                WHERE c.user_id=? AND ci.product_id=? AND ci.variant_id <=> ?'
            )->execute([
                current_user()['id'],
                $id,
                $variantId ?: null
            ]);

        } else {

            unset($_SESSION['cart'][$id . ($variantId ? ':' . $variantId : '')]);

        }

        redirect('cart.php');
    }
}

$items = cart_items();
$subtotal = 0;

foreach ($items as $item) {
    $subtotal += (int)$item['price_paise'] * (int)$item['quantity'];
}

$discount = 0;
$coupon = null;
$couponError = null;

if (!empty($_SESSION['coupon_code'])) {

    $stmt = db()->prepare(
        'SELECT * FROM coupons WHERE code=? AND is_active=1'
    );

    $stmt->execute([$_SESSION['coupon_code']]);
    $coupon = $stmt->fetch();

    if (
        !$coupon ||
        $subtotal < (int)$coupon['minimum_paise'] ||
        ($coupon['starts_at'] && strtotime($coupon['starts_at']) > time()) ||
        ($coupon['expires_at'] && strtotime($coupon['expires_at']) < time()) ||
        ($coupon['usage_limit'] !== null &&
        (int)$coupon['used_count'] >= (int)$coupon['usage_limit'])
    ) {

        $couponError = 'Coupon is invalid, expired or does not meet its minimum order value.';

    } else {

        $discount = $coupon['discount_type'] === 'percent'
            ? basis_point_discount($subtotal, (int)$coupon['discount_value'])
            : min($subtotal, (int)$coupon['discount_value']);

    }
}

render_header('Your cart', 'Review your PixiLeaf cart.', false);
?>

<div class="wrap page-intro">
    <span class="eyebrow">Nearly home</span>
    <h1>Your cart</h1>
</div>

<div class="wrap section">

<?php if (!$items): ?>

    <div class="empty-state">
        <h2>Your cart is waiting for a little green.</h2>
        <p>Browse the nursery and find your new favourite.</p>
        <a class="button" href="<?= e(url('shop.php')) ?>">Explore plants</a>
    </div>

<?php else: ?>

    <div class="cart-layout">

        <section class="panel table-scroll">

            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Plant</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($items as $item):
                    $key = (int)$item['product_id'] .
                        ($item['variant_id'] ? '-' . (int)$item['variant_id'] : '');
                ?>

                    <tr>
                        <td>
                            <div class="cart-product">
                                <img
                                    src="<?= e(product_image($item['image_path'] ?? null)) ?>"
                                    alt=""
                                >

                                <span>
                                    <a href="<?= e(product_url($item['slug'])) ?>">
                                        <?= e($item['name']) ?>
                                    </a>

                                    <?php if ($item['variant_name']): ?>
                                        <br>
                                        <small><?= e($item['variant_name']) ?></small>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </td>

                        <td>
                            <?= e(money((int)$item['price_paise'])) ?>
                        </td>

                        <td>
                            <form
                                method="post"
                                class="quantity-row"
                                data-auto-submit="true"
                            >
                                <?= csrf_field() ?>

                                <input type="hidden" name="action" value="update">

                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="<?= (int)$item['product_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="variant_id"
                                    value="<?= (int)($item['variant_id'] ?? 0) ?>"
                                >

                                <label
                                    class="sr-only"
                                    for="qty-<?= e($key) ?>"
                                >
                                    Quantity for <?= e($item['name']) ?>
                                </label>

                                <input
                                    id="qty-<?= e($key) ?>"
                                    data-quantity
                                    type="number"
                                    name="quantity"
                                    min="1"
                                    max="<?= min(99, (int)$item['stock']) ?>"
                                    value="<?= (int)$item['quantity'] ?>"
                                >
                            </form>
                        </td>

                        <td>
                            <?= e(money(
                                (int)$item['price_paise'] *
                                (int)$item['quantity']
                            )) ?>
                        </td>

                        <td>
                            <form method="post">
                                <?= csrf_field() ?>

                                <input type="hidden" name="action" value="remove">

                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="<?= (int)$item['product_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="variant_id"
                                    value="<?= (int)($item['variant_id'] ?? 0) ?>"
                                >

                                <button class="button-secondary button-small">
                                    Remove
                                </button>
                            </form>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

            <form method="post" class="panel">
                <?= csrf_field() ?>

                <input type="hidden" name="action" value="coupon">

                <label for="coupon">Coupon code</label>

                <input
                    id="coupon"
                    name="coupon"
                    value="<?= e($_SESSION['coupon_code'] ?? '') ?>"
                    maxlength="40"
                >

                <button class="button-small">Apply</button>

                <?php if ($couponError): ?>
                    <p role="alert"><?= e($couponError) ?></p>
                <?php elseif ($discount): ?>
                    <p>
                        Coupon applied: <?= e(money($discount)) ?> off

                        <button
                            class="button-secondary button-small"
                            form="clear-coupon"
                        >
                            Remove
                        </button>
                    </p>
                <?php endif; ?>
            </form>

            <form id="clear-coupon" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clear-coupon">
            </form>

        </section>

        <aside class="panel">

            <h2>Order summary</h2>

            <div class="summary-row">
                <span>Subtotal</span>
                <span><?= e(money($subtotal)) ?></span>
            </div>

            <?php if ($discount): ?>
                <div class="summary-row">
                    <span>Discount</span>
                    <span>−<?= e(money($discount)) ?></span>
                </div>
            <?php endif; ?>

            <div class="summary-row">
                <span>Shipping</span>
                <span>Calculated after PIN verification</span>
            </div>

            <div class="summary-row summary-total">
                <span>Estimated total before shipping</span>
                <span><?= e(money($subtotal - $discount)) ?></span>
            </div>

            <p class="muted">
                Shipping zones and rates must be configured for your PIN before checkout.
            </p>

            <?php if (current_user()): ?>
                <a class="button" href="<?= e(url('checkout.php')) ?>">
                    Continue to checkout
                </a>
            <?php else: ?>
                <a class="button" href="<?= e(url('login.php')) ?>">
                    Sign in to checkout
                </a>
            <?php endif; ?>

        </aside>

    </div>

<?php endif; ?>

</div>

<?php render_footer(); ?>