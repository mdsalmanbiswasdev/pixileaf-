<?php
require_once dirname(__DIR__,2) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$raw=file_get_contents('php://input')?:'';
$signature=(string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE']??'');
$eventId=(string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID']??'');
$secret=getenv('RAZORPAY_WEBHOOK_SECRET')?:'';
if(strlen($raw)>1048576){http_response_code(413);exit('Webhook payload is too large.');}
if($secret===''||!preg_match('/^[A-Za-z0-9_-]{1,140}$/',$eventId)||$signature===''||!hash_equals(hash_hmac('sha256',$raw,$secret),$signature)){http_response_code(400);exit('Invalid webhook signature or event identifier.');}
$data=json_decode($raw,true);
if(!is_array($data)||!isset($data['event'])){http_response_code(400);exit('Invalid webhook body.');}
$event=(string)$data['event'];
$paymentEntity=$data['payload']['payment']['entity']??null;
$refundEntity=$data['payload']['refund']['entity']??null;
$isRefund=str_starts_with($event,'refund.');
if($isRefund&&is_array($refundEntity)){
 $providerPaymentId=(string)($refundEntity['payment_id']??'');
 $stmt=db()->prepare("SELECT p.id payment_id,p.order_id,p.amount_paise,o.total_paise,p.provider_payment_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.provider_payment_id=? AND p.provider='razorpay'");
 $stmt->execute([$providerPaymentId]);
}elseif(is_array($paymentEntity)){
 $remoteOrder=(string)($paymentEntity['order_id']??'');
 $stmt=db()->prepare("SELECT p.id payment_id,p.order_id,p.amount_paise,o.total_paise,p.provider_payment_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.provider_order_id=? AND p.provider='razorpay'");
 $stmt->execute([$remoteOrder]);
}else{http_response_code(200);exit('Ignored unrelated event.');}
$local=$stmt->fetch();
if(!$local){http_response_code(404);exit('Unknown payment reference.');}
$paymentId=$isRefund?$providerPaymentId:(string)($paymentEntity['id']??'');
$entity=$isRefund?$refundEntity:$paymentEntity;
$eventPayload=json_encode(['payment_id'=>$paymentId,'entity_id'=>(string)($entity['id']??''),'amount'=>(int)($entity['amount']??0),'currency'=>(string)($entity['currency']??'')],JSON_THROW_ON_ERROR);
$pdo=db();$pdo->beginTransaction();
try{
 $pdo->prepare('INSERT INTO payment_events(payment_id,provider_event_id,event_type,payload) VALUES(?,?,?,?)')->execute([$local['payment_id'],$eventId,$event,$eventPayload]);
 if($event==='payment.captured'){
  if((int)($paymentEntity['amount']??0)!==(int)$local['amount_paise']||($paymentEntity['currency']??'')!=='INR'){
   error_log('Razorpay captured payment amount/currency mismatch for internal order ' . (int)$local['order_id']);
  }else{
   $pdo->prepare("UPDATE payments SET provider_payment_id=?,status=IF(status='refunded','refunded','paid') WHERE id=?")->execute([$paymentId,$local['payment_id']]);
   $pdo->prepare("UPDATE orders SET status=CASE WHEN payment_status='refunded' THEN status WHEN status='pending_payment' AND reservation_expires_at>NOW() THEN 'confirmed' WHEN status='pending_payment' THEN 'cancelled' ELSE status END,payment_status=IF(payment_status='refunded','refunded','paid'),reservation_expires_at=IF(payment_status='refunded',reservation_expires_at,NULL) WHERE id=?")->execute([$local['order_id']]);
   $late=$pdo->prepare("SELECT status FROM orders WHERE id=?");$late->execute([$local['order_id']]);
   if($late->fetchColumn()==='cancelled')$pdo->prepare("INSERT INTO audit_logs(action,entity_type,entity_id,details) VALUES('late_payment_captured','order',?,?)")->execute([(string)$local['order_id'],json_encode(['follow_up'=>'Review captured payment and issue refund if the reservation expired.'],JSON_THROW_ON_ERROR)]);
  }
 }elseif($event==='payment.failed'){
  $pdo->prepare("UPDATE payments SET provider_payment_id=?,status='failed' WHERE id=? AND status IN ('created','pending')")->execute([$paymentId,$local['payment_id']]);
  $pdo->prepare("UPDATE orders SET payment_status='failed' WHERE id=? AND payment_status IN ('pending','failed')")->execute([$local['order_id']]);
 }elseif($isRefund){
  $refundId=(string)($refundEntity['id']??'');
  $refundStatus=$event==='refund.processed'?'processed':(($refundEntity['status']??'')==='failed'?'failed':'pending');
  $pdo->prepare("INSERT INTO refunds(order_id,payment_id,provider_refund_id,amount_paise,status) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE provider_refund_id=VALUES(provider_refund_id),status=VALUES(status)")
      ->execute([$local['order_id'],$local['payment_id'],$refundId?:null,(int)($refundEntity['amount']??$local['amount_paise']),$refundStatus]);
  if($refundStatus==='processed'){
   $sum=$pdo->prepare("SELECT COALESCE(SUM(amount_paise),0) FROM refunds WHERE payment_id=? AND status='processed'");
   $sum->execute([$local['payment_id']]);$refunded=(int)$sum->fetchColumn();
   if($refunded >= (int)$local['amount_paise']){
    $pdo->prepare("UPDATE payments SET status='refunded' WHERE id=?")->execute([$local['payment_id']]);
    $pdo->prepare("UPDATE orders SET status='refunded',payment_status='refunded' WHERE id=?")->execute([$local['order_id']]);
   }
  }
 }
 $pdo->commit();
 http_response_code(200);echo 'ok';
}catch(PDOException $e){
 if($pdo->inTransaction())$pdo->rollBack();
 if($e->getCode()==='23000'){http_response_code(200);echo 'duplicate';exit;}
 error_log('Razorpay webhook processing failed: '.$e->getMessage());http_response_code(500);echo 'retry';
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();
 error_log('Razorpay webhook processing failed: '.$e->getMessage());http_response_code(500);echo 'retry';
}
