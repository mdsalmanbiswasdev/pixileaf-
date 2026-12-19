<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$pdo = db();
$where = ['p.is_active=1'];
$params = [];
if (isset($_GET['category']) && ctype_digit((string)$_GET['category'])) {
    $where[] = 'p.category_id=?'; $params[] = (int)$_GET['category'];
}
if (isset($_GET['max']) && ctype_digit((string)$_GET['max']) && (int)$_GET['max'] <= 10000000) {
    $where[] = 'p.price_paise<=?'; $params[] = (int)$_GET['max'] * 100;
}
if (isset($_GET['availability']) && $_GET['availability'] === 'in-stock') $where[] = 'p.stock>0';
$sorts = ['newest'=>'p.id DESC','price-asc'=>'p.price_paise ASC','price-desc'=>'p.price_paise DESC','name'=>'p.name ASC'];
$sort = $_GET['sort'] ?? 'newest';
$sortSql = $sorts[$sort] ?? $sorts['newest'];
$page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$perPage = 12;
$count = $pdo->prepare('SELECT COUNT(*) FROM products p WHERE ' . implode(' AND ', $where));
$count->execute($params); $total = (int)$count->fetchColumn();
$page = min($page,max(1,(int)ceil($total/$perPage)));
$query = $pdo->prepare('SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p WHERE ' . implode(' AND ', $where) . " ORDER BY $sortSql LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$query->execute($params); $products = $query->fetchAll();
render_header('Shop plants', 'Browse live plants, fruit plants, seeds and garden accessories.');
?>
<div class="wrap page-intro"><span class="eyebrow">The PixiLeaf nursery</span><h1>Shop all plants</h1><p>Find a new favourite for your home, balcony or garden.</p></div>
<div class="wrap shop-layout">
  <aside class="filter-panel"><h2>Refine your search</h2><form method="get">
    <label>Category<select name="category"><option value="">All categories</option><?php foreach ($pdo->query('SELECT id,name FROM categories WHERE is_active=1 ORDER BY name') as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= (($_GET['category'] ?? '') == $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option><?php endforeach ?></select></label>
    <label>Maximum price (₹)<input type="number" name="max" min="0" value="<?= e($_GET['max'] ?? '') ?>"></label>
    <label>Availability<select name="availability"><option value="">Any</option><option value="in-stock" <?= (($_GET['availability'] ?? '') === 'in-stock') ? 'selected' : '' ?>>In stock</option></select></label>
    <label>Sort by<select name="sort"><?php foreach (['newest'=>'Newest','price-asc'=>'Price: low to high','price-desc'=>'Price: high to low','name'=>'Name'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $sort===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <button type="submit">Apply filters</button> <a href="<?= e(url('shop.php')) ?>">Clear</a>
  </form></aside>
  <section><p class="muted"><?= $total ?> products · demo stock is zero until verified</p>
  <?php if ($products): $adAfterIndex=4;require APP_PATH . '/views/partials/product-grid.php'; else: ?><div class="empty-state"><h2>No plants found</h2><p>Try adjusting your filters.</p></div><?php endif ?>
  <?php if ($total > $perPage): ?><nav aria-label="Pagination"><?php for($i=1;$i<=ceil($total/$perPage);$i++): ?><a class="button button-secondary button-small" href="?<?= e(http_build_query(array_merge($_GET,['page'=>$i]))) ?>" <?= $i===$page?'aria-current="page"':'' ?>><?= $i ?></a> <?php endfor ?></nav><?php endif ?>
  </section>
</div><?php render_footer(); ?>
