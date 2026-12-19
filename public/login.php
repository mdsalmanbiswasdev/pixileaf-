<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/auth.php';
$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $email=strtolower(trim((string)($_POST['email']??'')));$password=(string)($_POST['password']??'');
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]='Enter a valid email and password.';
    elseif (auth_is_limited($email)) $errors[]='Too many attempts. Please wait 15 minutes before trying again.';
    else {
        $stmt=db()->prepare('SELECT id,name,email,password_hash,is_active FROM users WHERE email=?');$stmt->execute([$email]);$user=$stmt->fetch();
        if ($user && $user['is_active'] && password_verify($password,$user['password_hash'])) {
            auth_succeeded($email);sign_in_user($user);redirect('account/index.php');
        }
        auth_failed($email);$errors[]='Email or password is incorrect.';
    }
}
render_header('Sign in','Sign in to your PixiLeaf account.',false);
?>
<section class="auth-card"><span class="eyebrow">Your garden is waiting</span><h1>Sign in</h1>
<?php if($notice=flash('notice')): ?><p class="alert"><?= e($notice) ?></p><?php endif ?>
<?php foreach($errors as $error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endforeach ?>
<form method="post"><?= csrf_field() ?><div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= e($_POST['email']??'') ?>"></div>
<div class="field" style="margin-top:1rem"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
<p><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></p><button type="submit">Sign in</button></form>
<p>New to PixiLeaf? <a href="<?= e(url('register.php')) ?>">Create an account</a></p></section>
<?php render_footer(); ?>
