<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$pdo = db();
$categories = $pdo->query('SELECT name,slug FROM categories WHERE is_active=1 ORDER BY name LIMIT 8')->fetchAll();
$products = $pdo->query(
    'SELECT p.*, (SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path
     FROM products p WHERE p.is_active=1 AND p.is_featured=1 ORDER BY p.id DESC LIMIT 8'
)->fetchAll();
$fruitQuery=$pdo->prepare("SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p JOIN categories c ON c.id=p.category_id WHERE c.slug='fruit-plants' AND p.is_active=1 ORDER BY p.id DESC LIMIT 4");$fruitQuery->execute();$fruitPlants=$fruitQuery->fetchAll();
$bestsellers=$pdo->query("SELECT p.*,SUM(oi.quantity) sold,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id WHERE o.payment_status='paid' AND p.is_active=1 GROUP BY p.id ORDER BY sold DESC,p.id DESC LIMIT 4")->fetchAll();
$offers=$pdo->query('SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p WHERE p.is_active=1 AND p.compare_at_paise>p.price_paise ORDER BY p.id DESC LIMIT 4')->fetchAll();
$banners=$pdo->query('SELECT title,image_path,target_url FROM banners WHERE is_active=1 AND image_path IS NOT NULL ORDER BY sort_order,id DESC LIMIT 3')->fetchAll();
render_header('PixiLeaf', 'Shop live plants, fruit plants and gardening essentials in India.');
?>
<section class="hero"><div class="wrap hero-inner">
  <div><span class="eyebrow">Make room for green</span><h1>A greener home starts with one little leaf.</h1>
    <p>Find a plant that feels like you, and bring a little more joy into every corner.</p>
    <a class="button" href="<?= e(url('shop.php')) ?>">Explore the nursery <span aria-hidden="true">→</span></a>
  </div>
  <div class="hero-art"><img src="<?= e(asset('images/plant-placeholder.svg')) ?>" alt="Illustrative plant placeholder; replace with a licensed garden photo"></div>
</div></section>
<?php foreach($banners as $banner): ?><section class="wrap panel home-banner"><img src="<?= e(product_image($banner['image_path'])) ?>" alt="<?= e($banner['title']) ?>"><div><h2><?= e($banner['title']) ?></h2><?php if($banner['target_url']): ?><a href="<?= e($banner['target_url']) ?>" rel="noopener noreferrer">Explore →</a><?php endif ?></div></section><?php endforeach ?>
<?php $placementKey='home_after_hero';$currentPage='home';require APP_PATH.'/views/partials/ad-slot.php'; ?>
<section class="section wrap">
  <div class="section-heading"><div><span class="eyebrow">Find your kind of green</span><h2>Shop by category</h2></div><a href="<?= e(url('shop.php')) ?>">View all →</a></div>
  <div class="category-grid"><?php foreach ($categories as $category): ?><a class="category-tile" href="<?= e(category_url($category['slug'])) ?>"><?= e($category['name']) ?> <span aria-hidden="true"> ↗</span></a><?php endforeach ?></div>
</section>
<?php $placementKey='home_between_sections';$currentPage='home';require APP_PATH.'/views/partials/ad-slot.php'; ?>
<section class="section wrap">
  <div class="section-heading"><div><span class="eyebrow">A few leafy favourites</span><h2>Featured plants</h2><p>Demo listings are clearly marked; stock is unavailable until verified.</p></div><a href="<?= e(url('shop.php')) ?>">Shop all plants →</a></div>
  <?php if($products): require APP_PATH . '/views/partials/product-grid.php'; else: ?><p>Featured plants are being selected by the nursery.</p><?php endif ?>
</section>
<?php if($fruitPlants): ?><section class="section wrap"><div class="section-heading"><div><span class="eyebrow">Grow your own</span><h2>Fruit plants</h2></div><a href="<?= e(category_url('fruit-plants')) ?>">Explore fruit plants →</a></div><?php $products=$fruitPlants;require APP_PATH.'/views/partials/product-grid.php'; ?></section><?php endif ?>
<?php if($bestsellers): ?><section class="section wrap"><div class="section-heading"><div><span class="eyebrow">Customer favourites</span><h2>Best sellers</h2></div></div><?php $products=$bestsellers;require APP_PATH.'/views/partials/product-grid.php'; ?></section><?php endif ?>
<?php if($offers): ?><section class="section wrap"><div class="section-heading"><div><span class="eyebrow">A little something special</span><h2>Current offers</h2></div></div><?php $products=$offers;require APP_PATH.'/views/partials/product-grid.php'; ?></section><?php endif ?>
<section class="section wrap"><div class="panel"><div class="section-heading"><div><span class="eyebrow">Thoughtful growing</span><h2>Plants, picked with care</h2></div></div><p>We believe a plant should be a joy to bring home. Explore our nursery and find the right companion for your space.</p><a class="button button-secondary" href="<?= e(url('about.php')) ?>">Our story</a></div></section>
<?php render_footer(); ?>
