<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_login();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();$id=(int)($_POST['product_id']??0);
    if ($_POST['action']==='remove') db()->prepare('DELETE FROM wishlists WHERE user_id=? AND product_id=?')->execute([current_user()['id'],$id]);
    if ($_POST['action']==='add') db()->prepare('INSERT IGNORE INTO wishlists(user_id,product_id) SELECT ?,id FROM products WHERE id=? AND is_active=1')->execute([current_user()['id'],$id]);
    redirect('wishlist.php');
}
$stmt=db()->prepare('SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM wishlists w JOIN products p ON p.id=w.product_id WHERE w.user_id=?');$stmt->execute([current_user()['id']]);$products=$stmt->fetchAll();
render_header('Your wishlist','Your saved PixiLeaf plants.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Saved for later</span><h1>Your wishlist</h1></div><div class="wrap section">
<?php if($products): ?><div class="product-grid"><?php foreach($products as $product): ?><article class="product-card"><a href="<?= e(product_url($product['slug'])) ?>"><img src="<?= e(product_image($product['image_path'])) ?>" alt="<?= e($product['name']) ?>"></a><div class="product-card-body"><h2><a href="<?= e(product_url($product['slug'])) ?>"><?= e($product['name']) ?></a></h2><p><?= e(money((int)$product['price_paise'])) ?></p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><button class="button-secondary button-small">Remove</button></form></div></article><?php endforeach ?></div><?php else: ?><div class="empty-state"><p>Your wishlist is empty.</p><a href="<?= e(url('shop.php')) ?>">Browse plants</a></div><?php endif ?>
</div><?php render_footer(); ?>
