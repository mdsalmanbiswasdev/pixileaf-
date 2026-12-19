<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pageSlug='privacy';$pageTitle='Privacy policy';$defaultText='Draft only. Document the personal information collected, purposes, retention, processors, payment provider, user rights and support contact. PixiLeaf does not store payment-card details. Optional analytics and advertising scripts are disabled until consent.';require APP_PATH.'/views/partials/content-page.php';
