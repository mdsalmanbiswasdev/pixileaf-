<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$slug = trim((string)($_GET['slug'] ?? ''));
$stmt = db()->prepare('SELECT * FROM categories WHERE slug=? AND is_active=1'); $stmt->execute([$slug]); $category=$stmt->fetch();
if (!$category) { http_response_code(404); render_header('Category not found'); echo '<div class="wrap page-intro"><h1>Category not found</h1><a href="'.e(url('shop.php')).'">Browse all plants</a></div>'; render_footer(); exit; }
$stmt=db()->prepare('SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p WHERE p.category_id=? AND p.is_active=1 ORDER BY p.name'); $stmt->execute([$category['id']]); $products=$stmt->fetchAll();
render_header($category['name'], $category['description'] ?: 'Browse ' . $category['name'] . ' at PixiLeaf.');
?>
<div class="wrap page-intro"><span class="eyebrow">Explore the nursery</span><h1><?= e($category['name']) ?></h1><p><?= e($category['description'] ?? '') ?></p></div>
<?php $placementKey='category_below_intro';$currentPage='category';require APP_PATH.'/views/partials/ad-slot.php'; ?>
<?php $children=db()->prepare('SELECT name,slug FROM categories WHERE parent_id=? AND is_active=1 ORDER BY name');$children->execute([$category['id']]);$children=$children->fetchAll();if($children): ?><div class="wrap category-grid"><?php foreach($children as $child): ?><a class="category-tile" href="<?= e(category_url($child['slug'])) ?>"><?= e($child['name']) ?> →</a><?php endforeach ?></div><?php endif ?>
<div class="wrap section"><?php if ($products): require APP_PATH . '/views/partials/product-grid.php'; else: ?><div class="empty-state"><p>We’re preparing this collection. Visit again soon.</p><a class="button" href="<?= e(url('shop.php')) ?>">Browse all plants</a></div><?php endif ?></div>
<?php render_footer(); ?>
