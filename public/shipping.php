<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pageSlug='shipping';$pageTitle='Shipping information';$defaultText='Shipping is limited to PIN codes configured by the business in the admin panel. Delivery timeframes, packing details and live plant transit eligibility must be set by the owner after confirming carrier service levels. No delivery promise is made by this draft.';require APP_PATH.'/views/partials/content-page.php';
