<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();
function csv_safe(mixed $value): string
{
 $text=(string)$value;
 if($text!==''&&preg_match('/^[\s]*[=+\-@]/u',$text))return "'".$text;
 return $text;
}
$rows=db()->query('SELECT o.order_number,u.name customer_name,u.email,o.status,o.payment_status,o.subtotal_paise,o.discount_paise,o.shipping_paise,o.total_paise,o.created_at FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 5000')->fetchAll();
audit_admin('export','orders',null,['rows'=>count($rows)]);
header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="pixileaf-orders.csv"');
$out=fopen('php://output','wb');fputcsv($out,['Order','Customer name','Email','Status','Payment status','Subtotal (paise)','Discount (paise)','Shipping (paise)','Total (paise)','Created at']);
foreach($rows as $row)fputcsv($out,array_map('csv_safe',$row));fclose($out);
