<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_once APP_PATH . '/services/auth.php';
$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$phone=trim((string)($_POST['phone']??''));$password=(string)($_POST['password']??'');
    if ($name==='' || mb_strlen($name)>160) $errors[]='Enter your name.';
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]='Enter a valid email address.';
    if ($phone!=='' && !preg_match('/^[0-9+() -]{7,20}$/',$phone)) $errors[]='Enter a valid phone number.';
    if (strlen($password)<12) $errors[]='Use a password with at least 12 characters.';
    if (!$errors) {
        try {
            $pdo=db();$pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO users(name,email,phone,password_hash) VALUES(?,?,?,?)');
            $stmt->execute([$name,$email,$phone?:null,password_hash($password,PASSWORD_DEFAULT)]);
            $id=(int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name='customer'")->execute([$id]);
            $pdo->commit();
            sign_in_user(['id'=>$id,'name'=>$name,'email'=>$email]);
            redirect('account/index.php');
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode()==='23000') $errors[]='An account already uses that email address.';
            else throw $e;
        }
    }
}
render_header('Create your account','Create a PixiLeaf account to manage orders and your wishlist.',false);
?>
<section class="auth-card"><span class="eyebrow">Welcome to PixiLeaf</span><h1>Create an account</h1>
<?php foreach($errors as $error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endforeach ?>
<form method="post" class="form-grid"><?= csrf_field() ?>
<div class="field field-wide"><label for="name">Name</label><input id="name" name="name" autocomplete="name" required maxlength="160" value="<?= e($_POST['name']??'') ?>"></div>
<div class="field field-wide"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= e($_POST['email']??'') ?>"></div>
<div class="field field-wide"><label for="phone">Phone (optional)</label><input id="phone" name="phone" autocomplete="tel" value="<?= e($_POST['phone']??'') ?>"></div>
<div class="field field-wide"><label for="password">Password (12+ characters)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required></div>
<div class="field field-wide"><button type="submit">Create account</button></div>
</form><p>Already have an account? <a href="<?= e(url('login.php')) ?>">Sign in</a></p></section>
<?php render_footer(); ?>
