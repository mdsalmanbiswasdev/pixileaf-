<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
header('Content-Type: application/xml; charset=utf-8');
$base=rtrim(getenv('APP_URL')?:'https://pixileaf.in','/');
$urls=[$base.'/',$base.'/shop.php'];
foreach(db()->query('SELECT slug FROM categories WHERE is_active=1') as $row)$urls[]=$base.'/categories/'.rawurlencode($row['slug']);
foreach(db()->query('SELECT slug FROM products WHERE is_active=1 AND is_demo=0') as $row)$urls[]=$base.'/products/'.rawurlencode($row['slug']);
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach($urls as $urlValue)echo '<url><loc>'.htmlspecialchars($urlValue,ENT_XML1|ENT_QUOTES,'UTF-8').'</loc></url>'."\n";
echo "</urlset>";
