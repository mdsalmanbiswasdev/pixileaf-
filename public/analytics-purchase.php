<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo '{}';exit;}
require_login();
try{verify_csrf();}catch(Throwable $e){http_response_code(419);echo '{}';exit;}
$orderId=(int)($_POST['order_id']??0);
$stmt=db()->prepare("SELECT order_number,total_paise FROM orders WHERE id=? AND user_id=? AND payment_status='paid' AND status<>'cancelled'");
$stmt->execute([$orderId,current_user()['id']]);$order=$stmt->fetch();
if(!$order){http_response_code(404);echo '{}';exit;}
$stmt=db()->prepare("INSERT IGNORE INTO analytics_events(order_id,event_type) VALUES(?,'purchase')");$stmt->execute([$orderId]);
if($stmt->rowCount()!==1){http_response_code(204);exit;}
echo json_encode(['transaction_id'=>$order['order_number'],'value'=>paise_decimal((int)$order['total_paise']),'currency'=>'INR'],JSON_THROW_ON_ERROR);
