<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/razorpay.php';
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed');}
require_login();verify_csrf();
$orderId=(int)($_POST['order_id']??0);$remoteOrder=(string)($_POST['razorpay_order_id']??'');$paymentId=(string)($_POST['razorpay_payment_id']??'');$signature=(string)($_POST['razorpay_signature']??'');
$stmt=db()->prepare('SELECT o.order_number,o.id,p.provider_order_id,p.amount_paise FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=? AND o.user_id=? AND p.provider_order_id=? AND p.provider=\'razorpay\'');
$stmt->execute([$orderId,current_user()['id'],$remoteOrder]);$local=$stmt->fetch();
if(!$local||$paymentId===''||$signature===''){http_response_code(400);exit('Payment details could not be verified.');}
$keySecret=getenv('RAZORPAY_KEY_SECRET')?:'';
if($keySecret===''){http_response_code(503);exit('Payment verification is not configured. Please contact support.');}
$expected=hash_hmac('sha256',$remoteOrder.'|'.$paymentId,$keySecret);
if(!hash_equals($expected,$signature)){http_response_code(400);exit('Payment signature verification failed.');}
try{
 $payment=razorpay_request('GET','payments/'.rawurlencode($paymentId));
 if(($payment['order_id']??'')!==$remoteOrder || (int)($payment['amount']??0)!==(int)$local['amount_paise'] || ($payment['currency']??'')!=='INR'){
   http_response_code(400);exit('Payment amount or order does not match.');
 }
 if(($payment['status']??'')==='captured'){
  $pdo=db();$pdo->beginTransaction();
  try{
   $pdo->prepare("UPDATE payments SET provider_payment_id=?,status=IF(status='refunded','refunded','paid') WHERE order_id=? AND provider_order_id=?")->execute([$paymentId,$orderId,$remoteOrder]);
   $pdo->prepare("UPDATE orders SET payment_status=IF(payment_status='refunded','refunded','paid'),status=CASE WHEN payment_status='refunded' THEN status WHEN status='pending_payment' AND reservation_expires_at>NOW() THEN 'confirmed' WHEN status='pending_payment' THEN 'cancelled' ELSE status END,reservation_expires_at=IF(payment_status='refunded',reservation_expires_at,NULL) WHERE id=?")->execute([$orderId]);
   $pdo->commit();
  }catch(Throwable $e){$pdo->rollBack();throw $e;}
  redirect('order-success.php?order='.rawurlencode($local['order_number']));
 }
 db()->prepare("UPDATE payments SET provider_payment_id=?,status='pending' WHERE order_id=? AND provider_order_id=?")->execute([$paymentId,$orderId,$remoteOrder]);
 flash('notice','Payment is not captured yet. Your order will update when the payment provider confirms it.');
 redirect('payment.php?order='.$orderId);
}catch(Throwable $e){error_log('Payment verification error: '.$e->getMessage());http_response_code(503);exit('Payment verification is temporarily unavailable. Please contact support with your order number.');}
