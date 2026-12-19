<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$term=trim((string)($_GET['q']??''));$products=[];
if ($term!=='') {
    $stmt=db()->prepare("SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p WHERE p.is_active=1 AND (p.name LIKE ? OR p.botanical_name LIKE ? OR p.description LIKE ?) ORDER BY p.name LIMIT 48");
    $like='%'.$term.'%';$stmt->execute([$like,$like,$like]);$products=$stmt->fetchAll();
}
render_header('Search plants', 'Search the PixiLeaf plant and garden collection.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Find your next green friend</span><h1>Search</h1>
<form class="search-form" action="<?= e(url('search.php')) ?>" method="get"><label class="sr-only" for="q">Search plants</label><input id="q" name="q" type="search" value="<?= e($term) ?>" placeholder="Try mango, lily, rose..."><button>Search</button></form></div>
<div class="wrap section"><?php if($term===''): ?><p>Enter a plant name or gardening term to begin.</p><?php elseif($products): ?><p><?= count($products) ?> result(s) for “<?= e($term) ?>”</p><?php require APP_PATH . '/views/partials/product-grid.php'; else: ?><div class="empty-state"><h2>No results for “<?= e($term) ?>”</h2><p>Try a shorter search or browse categories.</p><a href="<?= e(url('shop.php')) ?>">Browse all plants</a></div><?php endif ?></div>
<?php render_footer(); ?>
