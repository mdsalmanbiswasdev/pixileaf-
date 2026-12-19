<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
if(isset($_GET['pin'])){
 $pin=trim((string)$_GET['pin']);render_header('Delivery coverage','Check whether your PIN code is serviceable.',false);
 echo '<div class="wrap page-intro"><h1>Delivery coverage</h1>';
 if(preg_match('/^\d{6}$/',$pin)){
  $stmt=db()->prepare('SELECT name,rate_paise FROM shipping_zones WHERE postal_prefix=? AND is_active=1');$stmt->execute([$pin]);$zone=$stmt->fetch();
  echo $zone?'<p>Delivery is configured for this PIN. Shipping rate: '.e(money((int)$zone['rate_paise'])).'.</p>':'<p>Delivery is not configured for this PIN code yet. Please contact PixiLeaf before ordering.</p>';
 }else echo '<p>Enter a valid six-digit Indian PIN code.</p>';
 echo '<a href="'.e(url('shop.php')).'">Continue shopping</a></div>';render_footer();exit;
}
require_login();
$number=trim((string)($_GET['order']??''));$stmt=db()->prepare('SELECT o.* FROM orders o WHERE o.order_number=? AND o.user_id=?');$stmt->execute([$number,current_user()['id']]);$order=$stmt->fetch();
if(!$order){http_response_code(404);render_header('Order not found','',false);echo '<div class="wrap page-intro"><h1>Order not found</h1><p>Check that you are signed in to the account that placed this order.</p></div>';render_footer();exit;}
$stmt=db()->prepare('SELECT carrier,tracking_number,tracking_url,status,shipped_at,delivered_at FROM shipments WHERE order_id=? ORDER BY id DESC LIMIT 1');$stmt->execute([$order['id']]);$shipment=$stmt->fetch();
render_header('Track your order','Track the status of your PixiLeaf order.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Order tracking</span><h1><?= e($order['order_number']) ?></h1></div><div class="wrap"><section class="panel"><p>Order status: <strong><?= e($order['status']) ?></strong></p><p>Payment status: <strong><?= e($order['payment_status']) ?></strong></p>
<?php if($shipment): ?><p>Shipment: <?= e($shipment['status']) ?></p><?php if($shipment['carrier']): ?><p>Carrier: <?= e($shipment['carrier']) ?></p><?php endif ?><?php if($shipment['tracking_number']): ?><p>Tracking number: <?= e($shipment['tracking_number']) ?></p><?php endif ?><?php if($shipment['tracking_url'] && preg_match('~^https://~i',$shipment['tracking_url'])): ?><a href="<?= e($shipment['tracking_url']) ?>" rel="noopener noreferrer">Carrier tracking page</a><?php endif ?>
<?php else: ?><p>Shipment tracking will appear after dispatch.</p><?php endif ?>
<?php if($order['payment_status']!=='paid' && $order['status']==='pending_payment'): ?><a class="button" href="<?= e(url('payment.php?order='.(int)$order['id'])) ?>">Continue payment</a><?php endif ?></section></div>
<?php render_footer(); ?>
