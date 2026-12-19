<?php
$saved = null;
try {
    $stmt = db()->prepare('SELECT value FROM settings WHERE `key`=?');
    $stmt->execute(['page_' . $pageSlug]);
    $saved = $stmt->fetchColumn();
} catch (PDOException $e) {
    if (getenv('APP_ENV') !== 'local') throw $e;
}
$content = is_string($saved) && $saved !== '' ? $saved : $defaultText;
render_header($pageTitle, $pageDescription ?? $pageTitle . ' information from PixiLeaf.');
?>
<div class="wrap page-intro"><span class="eyebrow">PixiLeaf</span><h1><?= e($pageTitle) ?></h1></div>
<article class="wrap panel">
  <?php if (in_array($pageSlug,['shipping','returns','privacy','terms'],true)): ?><p class="alert">DRAFT POLICY — owner review required before publishing. Replace this content with approved business and legal terms.</p><?php endif ?>
  <div><?= nl2br(e($content)) ?></div>
</article>
<?php render_footer(); ?>
