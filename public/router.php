<?php
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
if(preg_match('~^/products/([a-z0-9-]+)/?$~i',$path,$match)){
 $_GET['slug']=$match[1];$_SERVER['SCRIPT_NAME']='/product.php';require __DIR__.'/product.php';return true;
}
if(preg_match('~^/categories/([a-z0-9-]+)/?$~i',$path,$match)){
 $_GET['slug']=$match[1];$_SERVER['SCRIPT_NAME']='/category.php';require __DIR__.'/category.php';return true;
}
return false;
