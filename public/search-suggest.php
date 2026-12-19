<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
header('Content-Type: application/json; charset=utf-8');
$term=trim((string)($_GET['q']??''));
if(mb_strlen($term)<2||mb_strlen($term)>80){echo '[]';exit;}
$stmt=db()->prepare('SELECT name,slug FROM products WHERE is_active=1 AND (name LIKE ? OR botanical_name LIKE ?) ORDER BY name LIMIT 8');
$like='%'.$term.'%';$stmt->execute([$like,$like]);
echo json_encode($stmt->fetchAll(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
