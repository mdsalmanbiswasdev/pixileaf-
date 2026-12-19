<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pageSlug='terms';$pageTitle='Terms and conditions';$defaultText='Draft only. The owner must review and add approved business identity, pricing, product availability, order acceptance, payment, liability and dispute terms before launch.';require APP_PATH.'/views/partials/content-page.php';
