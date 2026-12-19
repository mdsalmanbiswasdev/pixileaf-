<?php
require_once dirname(__DIR__).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
$pageSlug='faq';$pageTitle='Frequently asked questions';$defaultText='How do I care for my plant? Refer to the plant-specific care instructions on its product page. What is delivery time? Delivery promises must be configured and verified by the nursery before publishing. How do I contact support? Please use the contact details configured by the PixiLeaf owner.';require APP_PATH.'/views/partials/content-page.php';
