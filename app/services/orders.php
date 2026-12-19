<?php
declare(strict_types=1);

function create_order_from_cart(int $userId, array $address, ?string $couponCode): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $cartQuery = $pdo->prepare('SELECT id FROM carts WHERE user_id=? FOR UPDATE');
        $cartQuery->execute([$userId]);
        $cart = $cartQuery->fetch();
        if (!$cart) {
            throw new RuntimeException('Your cart is empty.');
        }
        $itemsQuery = $pdo->prepare(
            'SELECT p.id,p.sku,p.name,p.price_paise,p.stock,ci.quantity,ci.variant_id,v.sku variant_sku,
                    v.name variant_name,v.price_paise variant_price_paise,v.stock variant_stock
             FROM cart_items ci JOIN products p ON p.id=ci.product_id
             LEFT JOIN product_variants v ON v.id=ci.variant_id AND v.is_active=1
             WHERE ci.cart_id=? AND p.is_active=1 AND p.is_demo=0 FOR UPDATE'
        );
        $itemsQuery->execute([$cart['id']]);
        $items = $itemsQuery->fetchAll();
        if (!$items) {
            throw new RuntimeException('Your cart is empty.');
        }
        $subtotal = 0;
        foreach ($items as &$item) {
            if (($item['variant_id'] !== null && $item['variant_sku'] === null)
                || (int)$item['quantity'] < 1
                || (int)($item['variant_id'] !== null ? $item['variant_stock'] : $item['stock']) < (int)$item['quantity']) {
                throw new RuntimeException('A cart item is no longer available in the requested quantity.');
            }
            $item['effective_price_paise'] = $item['variant_id'] !== null && $item['variant_price_paise'] !== null
                ? (int)$item['variant_price_paise'] : (int)$item['price_paise'];
            $item['effective_sku'] = $item['variant_sku'] ?? $item['sku'];
            $subtotal += $item['effective_price_paise'] * (int)$item['quantity'];
        }
        unset($item);
        $discount = 0;
        $couponId = null;
        if ($couponCode) {
            $couponQuery = $pdo->prepare('SELECT * FROM coupons WHERE code=? AND is_active=1 FOR UPDATE');
            $couponQuery->execute([strtoupper(trim($couponCode))]);
            $coupon = $couponQuery->fetch();
            $now = new DateTimeImmutable();
            if (!$coupon || ((int)$coupon['minimum_paise'] > $subtotal)
                || ($coupon['starts_at'] && new DateTimeImmutable($coupon['starts_at']) > $now)
                || ($coupon['expires_at'] && new DateTimeImmutable($coupon['expires_at']) < $now)
                || ($coupon['usage_limit'] !== null && (int)$coupon['used_count'] >= (int)$coupon['usage_limit'])) {
                throw new RuntimeException('That coupon is not valid for this order.');
            }
            $discount = $coupon['discount_type'] === 'percent'
                ? basis_point_discount($subtotal, (int)$coupon['discount_value'])
                : min($subtotal, (int)$coupon['discount_value']);
            $couponId = (int)$coupon['id'];
        }
        $zoneQuery = $pdo->prepare('SELECT rate_paise FROM shipping_zones WHERE postal_prefix=? AND is_active=1 FOR UPDATE');
        $zoneQuery->execute([$address['postal_code']]);
        $zone = $zoneQuery->fetch();
        if (!$zone) {
            throw new RuntimeException('Delivery is not configured for this PIN code yet. Please contact the nursery.');
        }
        $shipping = (int)$zone['rate_paise'];
        $addressJson = json_encode($address, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $orderNumber = 'PL' . date('ymd') . strtoupper(bin2hex(random_bytes(4)));
        $orderInsert = $pdo->prepare(
            "INSERT INTO orders(order_number,user_id,status,payment_status,subtotal_paise,discount_paise,shipping_paise,total_paise,coupon_id,shipping_address_snapshot,reservation_expires_at)
             VALUES(?,?,'pending_payment','pending',?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL 20 MINUTE))"
        );
        $orderInsert->execute([$orderNumber,$userId,$subtotal,$discount,$shipping,$subtotal-$discount+$shipping,$couponId,$addressJson]);
        $orderId = (int)$pdo->lastInsertId();
        $itemInsert = $pdo->prepare('INSERT INTO order_items(order_id,product_id,variant_id,variant_snapshot,sku_snapshot,name_snapshot,quantity,unit_price_paise,line_total_paise) VALUES(?,?,?,?,?,?,?,?,?)');
        $stockUpdate = $pdo->prepare('UPDATE products SET stock=stock-? WHERE id=? AND stock>=?');
        $variantStockUpdate = $pdo->prepare('UPDATE product_variants SET stock=stock-? WHERE id=? AND stock>=?');
        $movement = $pdo->prepare('INSERT INTO inventory_movements(product_id,variant_id,quantity_change,reason) VALUES(?,?,?,?)');
        foreach ($items as $item) {
            $quantity = (int)$item['quantity'];
            if ($item['variant_id'] !== null) {
                $variantStockUpdate->execute([$quantity,$item['variant_id'],$quantity]);
                $stockUpdated = $variantStockUpdate->rowCount();
            } else {
                $stockUpdate->execute([$quantity,$item['id'],$quantity]);
                $stockUpdated = $stockUpdate->rowCount();
            }
            if ($stockUpdated !== 1) {
                throw new RuntimeException('Stock changed while placing your order. Please try again.');
            }
            $itemInsert->execute([$orderId,$item['id'],$item['variant_id'],$item['variant_name'],$item['effective_sku'],$item['name'],$quantity,$item['effective_price_paise'],$item['effective_price_paise']*$quantity]);
            $movement->execute([$item['id'],$item['variant_id'],-$quantity,'Reserved for order ' . $orderNumber]);
        }
        if ($couponId) {
            $pdo->prepare('UPDATE coupons SET used_count=used_count+1 WHERE id=?')->execute([$couponId]);
            $pdo->prepare('INSERT INTO coupon_redemptions(coupon_id,order_id,user_id) VALUES(?,?,?)')->execute([$couponId,$orderId,$userId]);
        }
        $pdo->prepare('DELETE FROM cart_items WHERE cart_id=?')->execute([$cart['id']]);
        $pdo->commit();
        return $orderId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
