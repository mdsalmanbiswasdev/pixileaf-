<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/auth.php';
$message=null;$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$email=strtolower(trim((string)($_POST['email']??'')));
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)) $error='Enter a valid email address.';
 elseif(auth_is_limited($email)) $message='If that account exists, password reset instructions will be sent.';
 else{
  auth_failed($email);
  $stmt=db()->prepare('SELECT id,name,email FROM users WHERE email=? AND is_active=1');$stmt->execute([$email]);$user=$stmt->fetch();
  if($user){
   $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
   db()->prepare('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))')->execute([$user['id'],$hash]);
   $link=url('reset-password.php?token='.rawurlencode($token));
   $sent=mail($user['email'],'Reset your PixiLeaf password',"Hello {$user['name']},\n\nUse this single-use link within 30 minutes:\n{$link}\n\nIf you did not request this, ignore this email.");
   if(!$sent) error_log('Password reset email could not be sent for user ID ' . (int)$user['id']);
  }
  $message='If that account exists, password reset instructions will be sent.';
 }
}
render_header('Reset your password','Request a secure password reset link.',false);
?>
<section class="auth-card"><h1>Forgot password?</h1><p>Enter the email address linked to your account. If it exists, we’ll send a reset link.</p>
<?php if($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?><?php if($message): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif ?>
<form method="post"><?= csrf_field() ?><div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required></div><p><button>Send reset link</button></p></form></section>
<?php render_footer(); ?>
