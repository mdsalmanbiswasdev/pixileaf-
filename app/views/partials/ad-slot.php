<?php
$allowedPages = ['home','shop','category','product','blog'];
$blockedPages = ['cart','checkout','payment','account','admin','order-confirmation'];
if (!isset($placementKey,$currentPage) || in_array($currentPage,$blockedPages,true) || !in_array($currentPage,$allowedPages,true)) return;
$setting = db()->prepare("SELECT value FROM settings WHERE `key`='ads_enabled'");$setting->execute();
$adsGloballyEnabled = $setting->fetchColumn() === '1';
$placement = db()->prepare('SELECT provider,approved_slot_id,enabled,eligible_page FROM ad_placements WHERE placement_key=?');
$placement->execute([$placementKey]);$ad = $placement->fetch();
$client = getenv('ADSENSE_CLIENT_ID') ?: '';
if (!$adsGloballyEnabled || !$ad || !$ad['enabled'] || $ad['eligible_page']!==$currentPage
    || $ad['provider']!=='adsense' || !preg_match('/^ca-pub-[0-9]{16}$/',$client)
    || !preg_match('/^[0-9]{6,20}$/',(string)$ad['approved_slot_id'])) return;
?>
<div class="ad-slot" data-ad-client="<?= e($client) ?>" data-ad-slot="<?= e($ad['approved_slot_id']) ?>" aria-label="Advertisement">
  <ins class="adsbygoogle" style="display:block" data-ad-client="<?= e($client) ?>" data-ad-slot="<?= e($ad['approved_slot_id']) ?>" data-ad-format="auto" data-full-width-responsive="true"></ins>
</div>
