<?php
require_once dirname(__DIR__,2) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_login();
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$name=trim((string)($_POST['name']??''));$phone=trim((string)($_POST['phone']??''));
 if($name===''||mb_strlen($name)>160||($phone!==''&&!preg_match('/^[0-9+() -]{7,20}$/',$phone)))flash('notice','Enter a valid name and phone number.');
 else{db()->prepare('UPDATE users SET name=?,phone=? WHERE id=?')->execute([$name,$phone?:null,current_user()['id']]);$_SESSION['user']['name']=$name;flash('success','Profile updated.');}
 redirect('account/index.php');
}
$stmt=db()->prepare('SELECT id,order_number,status,payment_status,total_paise,created_at FROM orders WHERE user_id=? ORDER BY created_at DESC LIMIT 20');$stmt->execute([current_user()['id']]);$orders=$stmt->fetchAll();
$profile=db()->prepare('SELECT name,email,phone FROM users WHERE id=?');$profile->execute([current_user()['id']]);$profile=$profile->fetch();
render_header('Your account','Your PixiLeaf profile and orders.',false);
?>
<div class="wrap page-intro"><span class="eyebrow">Good to see you</span><h1>Hello, <?= e(current_user()['name']) ?></h1></div>
<div class="wrap"><div class="panel"><h2>Recent orders</h2><?php if(!$orders): ?><p>No orders yet. <a href="<?= e(url('shop.php')) ?>">Find a new plant</a>.</p><?php else: ?><div class="table-scroll"><table class="cart-table"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Total</th><th></th></tr></thead><tbody><?php foreach($orders as $order): ?><tr><td><?= e($order['order_number']) ?></td><td><?= e($order['created_at']) ?></td><td><?= e($order['status']) ?> / <?= e($order['payment_status']) ?></td><td><?= e(money((int)$order['total_paise'])) ?></td><td><a href="<?= e(url('track-order.php?order='.rawurlencode($order['order_number']))) ?>">View</a></td></tr><?php endforeach ?></tbody></table></div><?php endif ?></div>
<div class="panel"><h2>Your account</h2><form method="post" class="form-grid"><?= csrf_field() ?><div class="field"><label for="profile-name">Name</label><input id="profile-name" name="name" required maxlength="160" value="<?= e($profile['name']) ?>"></div><div class="field"><label for="profile-phone">Phone</label><input id="profile-phone" name="phone" value="<?= e($profile['phone']??'') ?>"></div><div class="field"><button>Update profile</button></div></form><p><?= e($profile['email']) ?></p><a href="<?= e(url('wishlist.php')) ?>">Wishlist</a> · <a href="<?= e(url('addresses.php')) ?>">Addresses</a>
<form method="post" action="<?= e(url('logout.php')) ?>" style="margin-top:1rem"><?= csrf_field() ?><button class="button-secondary">Sign out</button></form></div></div>
<?php render_footer(); ?>
