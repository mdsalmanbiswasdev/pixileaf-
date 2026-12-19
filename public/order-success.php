<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_login();
$number=trim((string)($_GET['order']??''));
$stmt=db()->prepare('SELECT * FROM orders WHERE order_number=? AND user_id=?');$stmt->execute([$number,current_user()['id']]);$order=$stmt->fetch();
if(!$order){http_response_code(404);render_header('Order not found','',false);echo '<div class="wrap page-intro"><h1>Order not found</h1></div>';render_footer();exit;}
$stmt=db()->prepare('SELECT * FROM order_items WHERE order_id=?');$stmt->execute([$order['id']]);$items=$stmt->fetchAll();
$address=json_decode($order['shipping_address_snapshot'],true)?:[];
render_header('Order confirmation','Your PixiLeaf order details.',false);
?>
<div class="wrap page-intro"><span class="eyebrow"><?= $order['payment_status']==='paid'&&$order['status']!=='cancelled'?'Thank you':'Order received' ?></span><h1><?= $order['status']==='cancelled'&&$order['payment_status']==='paid'?'Payment was received after the reservation expired. Please contact support.':($order['payment_status']==='paid'?'Your order is confirmed.':'Your order is awaiting payment confirmation.') ?></h1><p>Order number: <strong><?= e($order['order_number']) ?></strong></p></div>
<div class="wrap cart-layout"><section class="panel"><h2>Items</h2><?php foreach($items as $item): ?><div class="summary-row"><span><?= e($item['name_snapshot']) ?> × <?= (int)$item['quantity'] ?></span><span><?= e(money((int)$item['line_total_paise'])) ?></span></div><?php endforeach ?><div class="summary-row"><span>Subtotal</span><span><?= e(money((int)$order['subtotal_paise'])) ?></span></div><div class="summary-row"><span>Discount</span><span>−<?= e(money((int)$order['discount_paise'])) ?></span></div><div class="summary-row"><span>Shipping</span><span><?= e(money((int)$order['shipping_paise'])) ?></span></div><div class="summary-row summary-total"><span>Total</span><span><?= e(money((int)$order['total_paise'])) ?></span></div></section>
<aside class="panel"><h2>Delivery address</h2><p><?= e($address['recipient_name']??'') ?><br><?= e($address['phone']??'') ?><br><?= e($address['line1']??'') ?> <?= e($address['line2']??'') ?><br><?= e($address['city']??'') ?>, <?= e($address['state']??'') ?> <?= e($address['postal_code']??'') ?></p><p>Payment: <strong><?= e($order['payment_status']) ?></strong></p><a class="button button-secondary" href="<?= e(url('track-order.php?order='.rawurlencode($order['order_number']))) ?>">Track this order</a></aside></div>
<?php if($order['payment_status']==='paid'&&$order['status']!=='cancelled'&&(!empty(getenv('GOOGLE_TAG_ID'))||!empty(getenv('GOOGLE_ADS_CONVERSION_ID')))): ?><div id="purchase-data" data-order-id="<?= (int)$order['id'] ?>" data-csrf="<?= e(csrf_token()) ?>" data-endpoint="<?= e(url('analytics-purchase.php')) ?>" hidden></div><?php endif ?>
<?php render_footer(); ?>
