<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/razorpay.php';
require_login();
$orderId=(int)($_GET['order']??0);
$stmt=db()->prepare('SELECT *,reservation_expires_at>NOW() reservation_active FROM orders WHERE id=? AND user_id=?');$stmt->execute([$orderId,current_user()['id']]);$order=$stmt->fetch();
if(!$order){http_response_code(404);render_header('Order not found','',false);echo '<div class="wrap page-intro"><h1>Order not found</h1></div>';render_footer();exit;}
$error=null;$payment=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 if($order['status']!=='pending_payment'||!$order['reservation_active']){
  $error='This payment reservation has expired. The order cannot accept another payment attempt.';
 }elseif(($_POST['action']??'')==='cod' && filter_var(getenv('ALLOW_COD')?:'false',FILTER_VALIDATE_BOOLEAN)){
   $pdo=db();$pdo->beginTransaction();
   try{
    $lock=$pdo->prepare('SELECT status,payment_status,total_paise,reservation_expires_at>NOW() reservation_active FROM orders WHERE id=? AND user_id=? FOR UPDATE');$lock->execute([$orderId,current_user()['id']]);$locked=$lock->fetch();
    if(!$locked||$locked['status']!=='pending_payment'||$locked['payment_status']!=='pending'||!$locked['reservation_active'])throw new RuntimeException('This order reservation has expired.');
    $card=$pdo->prepare("SELECT id FROM payments WHERE order_id=? AND provider='razorpay' AND status IN ('created','pending') FOR UPDATE");$card->execute([$orderId]);
    if($card->fetch())throw new RuntimeException('A card payment attempt is still pending. Complete or allow it to expire before selecting COD.');
    $pdo->prepare("UPDATE orders SET status='confirmed',payment_status='pending',reservation_expires_at=NULL WHERE id=?")->execute([$orderId]);
    $pdo->prepare("INSERT INTO payments(order_id,provider,amount_paise,currency,status) VALUES(?,'cod',?,'INR','pending')")->execute([$orderId,$locked['total_paise']]);
    $pdo->commit();
    redirect('order-success.php?order='.rawurlencode($order['order_number']));
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
 }
 if(($_POST['action']??'')==='create-payment'&&$order['status']==='pending_payment'&&$order['reservation_active']){
  try{
   $pdo=db();$pdo->beginTransaction();
   $orderLock=$pdo->prepare('SELECT order_number,total_paise FROM orders WHERE id=? AND user_id=? AND status=\'pending_payment\' AND reservation_expires_at>NOW() FOR UPDATE');
   $orderLock->execute([$orderId,current_user()['id']]);$lockedOrder=$orderLock->fetch();
   if(!$lockedOrder)throw new RuntimeException('This order reservation has expired.');
   $existing=$pdo->prepare("SELECT * FROM payments WHERE order_id=? AND provider='razorpay' AND status IN ('created','pending') ORDER BY id DESC LIMIT 1 FOR UPDATE");
   $existing->execute([$orderId]);$payment=$existing->fetch();
   if(!$payment){
    $remote=razorpay_request('POST','orders',['amount'=>(int)$lockedOrder['total_paise'],'currency'=>'INR','receipt'=>$lockedOrder['order_number'],'notes'=>['internal_order_id'=>(string)$orderId]]);
    $pdo->prepare("INSERT INTO payments(order_id,provider,provider_order_id,amount_paise,currency,status) VALUES(?,'razorpay',?,?, 'INR','created')")->execute([$orderId,$remote['id'],(int)$lockedOrder['total_paise']]);
    $existing->execute([$orderId]);$payment=$existing->fetch();
   }
   $pdo->commit();
  }catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
 }
}
$credentials=(getenv('RAZORPAY_KEY_ID')?:'')!=='' && (getenv('RAZORPAY_KEY_SECRET')?:'')!=='';
if($credentials){$stmt=db()->prepare("SELECT * FROM payments WHERE order_id=? AND provider='razorpay' AND status IN ('created','pending') ORDER BY id DESC LIMIT 1");$stmt->execute([$orderId]);$payment=$stmt->fetch();}
$codQuery=db()->prepare("SELECT id FROM payments WHERE order_id=? AND provider='cod' AND status='pending'");$codQuery->execute([$orderId]);$isCodPending=(bool)$codQuery->fetchColumn();
render_header('Payment','Complete payment securely for your PixiLeaf order.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Secure checkout</span><h1>Payment</h1></div><div class="wrap cart-layout section">
<section class="panel"><h2>Order <?= e($order['order_number']) ?></h2><p>Total due: <strong><?= e(money((int)$order['total_paise'])) ?></strong></p><p>Payment is processed by Razorpay. PixiLeaf does not store card, CVV or UPI credentials.</p>
<?php if($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if($order['payment_status']==='paid'): ?><p class="alert alert-success">Payment received.</p><a class="button" href="<?= e(url('order-success.php?order='.rawurlencode($order['order_number']))) ?>">View order confirmation</a>
<?php elseif($isCodPending): ?><p class="alert">Cash on Delivery selected. Your order is confirmed and remains unpaid until PixiLeaf confirms collection.</p><a href="<?= e(url('track-order.php?order='.rawurlencode($order['order_number']))) ?>">Track order</a>
<?php elseif($credentials && $payment && $order['reservation_active'] && $order['status']==='pending_payment'): ?>
<button id="pay-now" type="button">Pay securely with Razorpay</button>
<p id="payment-message" role="status"></p>
<form id="verify-form" method="post" action="<?= e(url('verify-payment.php')) ?>"><?= csrf_field() ?><input type="hidden" name="order_id" value="<?= $orderId ?>"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.getElementById('pay-now').addEventListener('click',function(){
 const checkout=new Razorpay({key:<?= json_encode(getenv('RAZORPAY_KEY_ID'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,amount:<?= (int)$order['total_paise'] ?>,currency:'INR',name:'PixiLeaf',description:'Order <?= e($order['order_number']) ?>',order_id:<?= json_encode($payment['provider_order_id'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,handler:function(result){
  const form=document.getElementById('verify-form');
  for(const name of ['razorpay_order_id','razorpay_payment_id','razorpay_signature'])form.elements[name].value=result[name];
  document.getElementById('payment-message').textContent='Verifying payment securely…';form.submit();
 },modal:{ondismiss:function(){document.getElementById('payment-message').textContent='Payment not completed. Your order remains pending until reservation expiry.';}}});
 checkout.open();
});
</script>
<?php elseif($credentials && $order['reservation_active'] && $order['status']==='pending_payment'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create-payment"><button type="submit">Continue to Razorpay</button></form>
<?php elseif(!$order['reservation_active']||$order['status']!=='pending_payment'): ?><div class="alert">This payment reservation has expired or the order is no longer payable. Contact PixiLeaf if you completed a payment.</div>
<?php else: ?><div class="alert">Local demo mode: Razorpay is not configured. No demo payment can be marked successful. Set Razorpay server credentials in .env to accept live payments.</div><?php endif ?>
<?php if(filter_var(getenv('ALLOW_COD')?:'false',FILTER_VALIDATE_BOOLEAN) && $order['payment_status']==='pending'&&$order['reservation_active']&&$order['status']==='pending_payment'): ?><form method="post" class="panel"><?= csrf_field() ?><input type="hidden" name="action" value="cod"><button class="button-secondary">Place order with Cash on Delivery</button><p class="muted">COD remains unpaid until payment is collected.</p></form><?php endif ?>
</section><aside class="panel"><h2>Safe payments</h2><p>Never share your payment PIN, password or one-time code with anyone. Payment status is confirmed by PixiLeaf’s server.</p></aside></div>
<?php render_footer(); ?>
