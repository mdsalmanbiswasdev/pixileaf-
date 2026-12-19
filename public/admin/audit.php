<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();
$rows=db()->query('SELECT a.*,u.name admin_name FROM audit_logs a LEFT JOIN users u ON u.id=a.admin_user_id ORDER BY a.id DESC LIMIT 200')->fetchAll();
render_header('Audit log','Recent administrative activity.',false);
?>
<div class="wrap page-intro"><h1>Audit log</h1><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap panel table-scroll"><table class="cart-table"><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Entity</th><th>ID</th><th>Details</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['admin_name']??'System') ?></td><td><?= e($r['action']) ?></td><td><?= e($r['entity_type']) ?></td><td><?= e($r['entity_id']??'') ?></td><td><?= e($r['details']??'') ?></td></tr><?php endforeach ?></tbody></table></div><?php render_footer(); ?>
