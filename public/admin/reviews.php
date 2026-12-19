<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();$pdo=db();
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$id=(int)($_POST['id']??0);$approved=($_POST['action']??'')==='approve'?1:0;$pdo->prepare('UPDATE reviews SET is_approved=? WHERE id=?')->execute([$approved,$id]);audit_admin($approved?'approve':'hide','review',(string)$id);redirect('admin/reviews.php');}
$reviews=$pdo->query('SELECT r.*,p.name product_name,u.name customer_name FROM reviews r JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.user_id ORDER BY r.created_at DESC LIMIT 200')->fetchAll();
render_header('Review moderation','Moderate customer reviews.',false);
?>
<div class="wrap page-intro"><h1>Review moderation</h1><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap"><?php foreach($reviews as $r): ?><article class="panel"><strong><?= e($r['product_name']) ?></strong> · <?= e($r['customer_name']) ?> · <?= (int)$r['rating'] ?>/5 <span class="badge"><?= $r['is_approved']?'Approved':'Pending' ?></span><h2><?= e($r['title']??'') ?></h2><p><?= e($r['body']) ?></p><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><?php if($r['is_approved']): ?><button class="button-secondary" name="action" value="hide">Hide</button><?php else: ?><button name="action" value="approve">Approve</button><?php endif ?></form></article><?php endforeach ?></div><?php render_footer(); ?>
