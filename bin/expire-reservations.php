<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pdo=db();
$orders=$pdo->query("SELECT id,order_number,coupon_id FROM orders WHERE status='pending_payment' AND payment_status IN ('pending','failed') AND reservation_expires_at<=NOW() ORDER BY id LIMIT 100")->fetchAll();
$expired=0;
foreach($orders as $order){
 $pdo->beginTransaction();
 try{
  $lock=$pdo->prepare("SELECT id FROM orders WHERE id=? AND status='pending_payment' AND payment_status IN ('pending','failed') AND reservation_expires_at<=NOW() FOR UPDATE");
  $lock->execute([$order['id']]);if(!$lock->fetch()){$pdo->rollBack();continue;}
  $items=$pdo->prepare('SELECT product_id,variant_id,quantity FROM order_items WHERE order_id=? FOR UPDATE');$items->execute([$order['id']]);
  foreach($items as $item){
   if($item['variant_id']!==null){
    $pdo->prepare('UPDATE product_variants SET stock=stock+? WHERE id=?')->execute([$item['quantity'],$item['variant_id']]);
   }else{
    $pdo->prepare('UPDATE products SET stock=stock+? WHERE id=?')->execute([$item['quantity'],$item['product_id']]);
   }
   $pdo->prepare('INSERT INTO inventory_movements(product_id,variant_id,quantity_change,reason) VALUES(?,?,?,?)')
       ->execute([$item['product_id'],$item['variant_id'],(int)$item['quantity'],'Released expired reservation ' . $order['order_number']]);
  }
  $pdo->prepare("UPDATE payments SET status='cancelled' WHERE order_id=? AND status IN ('created','pending','failed')")->execute([$order['id']]);
  $pdo->prepare("UPDATE orders SET status='cancelled',payment_status='cancelled',reservation_expires_at=NULL WHERE id=?")->execute([$order['id']]);
  if($order['coupon_id']){
   $pdo->prepare('DELETE FROM coupon_redemptions WHERE order_id=?')->execute([$order['id']]);
   $pdo->prepare('UPDATE coupons SET used_count=GREATEST(used_count-1,0) WHERE id=?')->execute([$order['coupon_id']]);
  }
  $pdo->commit();$expired++;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'Order '.$order['order_number'].' reservation cleanup failed: '.$e->getMessage().PHP_EOL);}
}
fwrite(STDOUT,"Expired reservations released: {$expired}\n");
