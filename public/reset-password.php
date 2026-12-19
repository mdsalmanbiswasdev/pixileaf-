<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$token=(string)($_GET['token']??$_POST['token']??'');$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$password=(string)($_POST['password']??'');
 if(strlen($password)<12)$errors[]='Use a password with at least 12 characters.';
 if(!preg_match('/^[a-f0-9]{64}$/',$token))$errors[]='This reset link is invalid or expired.';
 if(!$errors){
  $pdo=db();$pdo->beginTransaction();
  try{
   $stmt=$pdo->prepare('SELECT id,user_id FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');$stmt->execute([hash('sha256',$token)]);$row=$stmt->fetch();
   if(!$row)throw new RuntimeException('This reset link is invalid or expired.');
   $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);
   $pdo->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$row['user_id']]);
   $pdo->commit();flash('success','Your password has been updated. Sign in with your new password.');redirect('login.php');
  }catch(RuntimeException $e){if($pdo->inTransaction())$pdo->rollBack();$errors[]=$e->getMessage();}
 }
}
$valid=false;if(preg_match('/^[a-f0-9]{64}$/',$token)){$stmt=db()->prepare('SELECT id FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()');$stmt->execute([hash('sha256',$token)]);$valid=(bool)$stmt->fetchColumn();}
render_header('Choose a new password','Set a new password for your PixiLeaf account.',false);
?>
<section class="auth-card"><h1>Choose a new password</h1><?php foreach($errors as $error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endforeach ?>
<?php if($valid): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><div class="field"><label for="password">New password (12+ characters)</label><input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required></div><p><button>Update password</button></p></form><?php else: ?><p>This reset link is invalid or expired. Request a new one.</p><a href="<?= e(url('forgot-password.php')) ?>">Request reset link</a><?php endif ?></section>
<?php render_footer(); ?>
