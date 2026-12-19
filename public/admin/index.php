<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();
$pdo=db();
$sales=(int)$pdo->query("SELECT COALESCE(SUM(total_paise),0) FROM orders WHERE payment_status='paid'")->fetchColumn();
$orders=(int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$pending=(int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('confirmed','processing')")->fetchColumn();
$low=(int)$pdo->query('SELECT COUNT(DISTINCT p.id) FROM products p WHERE p.is_active=1 AND (p.stock<=3 OR EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1 AND v.stock<=3))')->fetchColumn();
$latest=$pdo->query('SELECT id,order_number,status,payment_status,total_paise,created_at FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
render_header('Admin dashboard','PixiLeaf administration.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Admin</span><h1>Dashboard</h1><p>Operational overview. Sales include verified paid orders only.</p></div>
<div class="wrap">
<nav class="panel"><a href="<?= e(url('admin/products.php')) ?>">Products</a> · <a href="<?= e(url('admin/categories.php')) ?>">Categories</a> · <a href="<?= e(url('admin/orders.php')) ?>">Orders</a> · <a href="<?= e(url('admin/customers.php')) ?>">Customers</a> · <a href="<?= e(url('admin/settings.php')) ?>">Settings</a> · <a href="<?= e(url('admin/reviews.php')) ?>">Reviews</a> · <a href="<?= e(url('admin/roles.php')) ?>">Admin roles</a> · <a href="<?= e(url('admin/audit.php')) ?>">Audit log</a> · <a href="<?= e(url('admin/export.php')) ?>">CSV export</a></nav>
<div class="category-grid"><div class="panel"><span class="muted">Verified sales</span><h2><?= e(money($sales)) ?></h2></div><div class="panel"><span class="muted">All orders</span><h2><?= $orders ?></h2></div><div class="panel"><span class="muted">Pending fulfillment</span><h2><?= $pending ?></h2></div><div class="panel"><span class="muted">Stock at 3 or fewer</span><h2><?= $low ?></h2></div></div>
<section class="panel"><h2>Recent orders</h2><div class="table-scroll"><table class="cart-table"><thead><tr><th>Order</th><th>Status</th><th>Payment</th><th>Total</th><th>Created</th></tr></thead><tbody><?php foreach($latest as $row): ?><tr><td><a href="<?= e(url('admin/orders.php?id='.(int)$row['id'])) ?>"><?= e($row['order_number']) ?></a></td><td><?= e($row['status']) ?></td><td><?= e($row['payment_status']) ?></td><td><?= e(money((int)$row['total_paise'])) ?></td><td><?= e($row['created_at']) ?></td></tr><?php endforeach ?></tbody></table></div></section>
</div><?php render_footer(); ?>
