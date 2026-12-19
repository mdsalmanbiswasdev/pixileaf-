<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();$pdo=db();$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$userId=(int)($_POST['user_id']??0);
 try{
  if(($_POST['action']??'')==='grant'){
   $pdo->prepare("INSERT IGNORE INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name='admin'")->execute([$userId]);
   audit_admin('grant_admin_role','user',(string)$userId);
  }elseif(($_POST['action']??'')==='revoke'){
   if($userId===(int)current_user()['id'])throw new RuntimeException('You cannot remove your own admin role.');
   $pdo->beginTransaction();$admins=$pdo->query("SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE r.name='admin' FOR UPDATE")->fetchAll();$count=count($admins);
   if($count<=1)throw new RuntimeException('At least one administrator must remain.');
   $pdo->prepare("DELETE ur FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='admin'")->execute([$userId]);$pdo->commit();audit_admin('revoke_admin_role','user',(string)$userId);
  }
  redirect('admin/roles.php');
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}
$users=$pdo->query('SELECT u.id,u.name,u.email,GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \', \') roles FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id GROUP BY u.id ORDER BY u.id')->fetchAll();
render_header('Admin roles','Manage administrator access.',false);
?>
<div class="wrap page-intro"><h1>Admin roles</h1><p>Grant admin access only to trusted staff.</p><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap"><?php if($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?><div class="panel table-scroll"><table class="cart-table"><thead><tr><th>User</th><th>Email</th><th>Roles</th><th>Action</th></tr></thead><tbody><?php foreach($users as $user): ?><tr><td><?= e($user['name']) ?></td><td><?= e($user['email']) ?></td><td><?= e($user['roles']??'customer') ?></td><td><?php if(str_contains((string)$user['roles'],'admin')): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>"><button class="button-secondary button-small">Revoke admin</button></form><?php else: ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="grant"><input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>"><button class="button-small">Grant admin</button></form><?php endif ?></td></tr><?php endforeach ?></tbody></table></div></div><?php render_footer(); ?>
