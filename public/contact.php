<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pageSlug='contact';$pageTitle='Contact us';$defaultText='Contact details are not yet configured. Add a verified support email, phone number, operating hours and business address before launch. Do not publish unmonitored contact details.';require APP_PATH.'/views/partials/content-page.php';
