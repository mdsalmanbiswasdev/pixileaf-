<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/orders.php';
require_login();
$items=cart_items();if(!$items){flash('notice','Your cart is empty.');redirect('cart.php');}
$stmt=db()->prepare('SELECT * FROM addresses WHERE user_id=? ORDER BY id DESC');$stmt->execute([current_user()['id']]);$addresses=$stmt->fetchAll();
$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $addressId=(int)($_POST['address_id']??0);
 $address=null;
 foreach($addresses as $candidate) if((int)$candidate['id']===$addressId) $address=$candidate;
 if(!$address){$errors[]='Choose one of your saved delivery addresses.';}
 else{
  try{
   $orderId=create_order_from_cart((int)current_user()['id'],$address,!empty($_SESSION['coupon_code'])?(string)$_SESSION['coupon_code']:null);
   unset($_SESSION['coupon_code']);
   redirect('payment.php?order='.$orderId);
  }catch(RuntimeException $e){$errors[]=$e->getMessage();}
 }
}
$subtotal=0;foreach($items as $item)$subtotal+=(int)$item['price_paise']*(int)$item['quantity'];
render_header('Checkout','Confirm your delivery address and order.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">One last step</span><h1>Checkout</h1><p>Prices, stock and coupon eligibility are verified on the server when your order is placed.</p></div>
<div class="wrap cart-layout section"><section class="panel"><h2>Delivery address</h2>
<?php foreach($errors as $error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endforeach ?>
<?php if(!$addresses): ?><p>Add a delivery address before checkout.</p><a class="button" href="<?= e(url('addresses.php')) ?>">Add an address</a><?php else: ?>
<form method="post"><?= csrf_field() ?><?php foreach($addresses as $address): ?><label class="panel" style="display:block"><input type="radio" name="address_id" value="<?= (int)$address['id'] ?>" required <?= (int)$address['id']===(int)($_POST['address_id']??$addresses[0]['id'])?'checked':'' ?>> <strong><?= e($address['recipient_name']) ?></strong> · <?= e($address['phone']) ?><br><?= e($address['line1']) ?> <?= e($address['line2']) ?>, <?= e($address['city']) ?>, <?= e($address['state']) ?> <?= e($address['postal_code']) ?></label><?php endforeach ?>
<p><a href="<?= e(url('addresses.php')) ?>">Manage addresses</a></p><button type="submit">Place order and continue to payment</button></form><?php endif ?></section>
<aside class="panel"><h2>Order summary</h2><?php foreach($items as $item): ?><div class="summary-row"><span><?= e($item['name']) ?> × <?= (int)$item['quantity'] ?></span><span><?= e(money((int)$item['price_paise']*(int)$item['quantity'])) ?></span></div><?php endforeach ?><div class="summary-row summary-total"><span>Subtotal (before shipping)</span><span><?= e(money($subtotal)) ?></span></div><p class="muted">Shipping rate is matched to your saved PIN code. Unsupported PIN codes cannot be ordered.</p></aside></div>
<?php render_footer(); ?>
