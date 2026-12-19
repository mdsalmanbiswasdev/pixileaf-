<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();
$customers=db()->query('SELECT u.id,u.name,u.email,u.phone,u.created_at,COUNT(o.id) order_count FROM users u LEFT JOIN orders o ON o.user_id=u.id GROUP BY u.id ORDER BY u.id DESC LIMIT 200')->fetchAll();
render_header('Customers admin','View customer contact details needed for order support.',false);
?>
<div class="wrap page-intro"><h1>Customers</h1><p>Limited contact information for customer support. Avoid exporting or sharing unnecessarily.</p><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap panel table-scroll"><table class="cart-table"><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Orders</th><th>Account created</th></tr></thead><tbody><?php foreach($customers as $customer): ?><tr><td><?= e($customer['name']) ?></td><td><?= e($customer['email']) ?></td><td><?= e($customer['phone']??'') ?></td><td><?= (int)$customer['order_count'] ?></td><td><?= e($customer['created_at']) ?></td></tr><?php endforeach ?></tbody></table></div><?php render_footer(); ?>
