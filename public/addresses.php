<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
require_login();
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=$_POST['action']??'';$id=(int)($_POST['id']??0);
 if($action==='delete') db()->prepare('DELETE FROM addresses WHERE id=? AND user_id=?')->execute([$id,current_user()['id']]);
 if($action==='save'){
  $fields=['recipient_name'=>trim((string)($_POST['recipient_name']??'')),'phone'=>trim((string)($_POST['phone']??'')),'line1'=>trim((string)($_POST['line1']??'')),'line2'=>trim((string)($_POST['line2']??'')),'city'=>trim((string)($_POST['city']??'')),'state'=>trim((string)($_POST['state']??'')),'postal_code'=>trim((string)($_POST['postal_code']??'')),'label'=>trim((string)($_POST['label']??''))];
  if($fields['recipient_name']===''||!preg_match('/^[0-9+() -]{7,20}$/',$fields['phone'])||$fields['line1']===''||$fields['city']===''||$fields['state']===''||!preg_match('/^\d{6}$/',$fields['postal_code'])) $error='Please complete all required fields and enter a valid Indian PIN code and phone.';
  else {db()->prepare('INSERT INTO addresses(user_id,recipient_name,phone,line1,line2,city,state,postal_code,label) VALUES(?,?,?,?,?,?,?,?,?)')->execute([current_user()['id'],$fields['recipient_name'],$fields['phone'],$fields['line1'],$fields['line2']?:null,$fields['city'],$fields['state'],$fields['postal_code'],$fields['label']?:null]);redirect('addresses.php');}
 }
}
$stmt=db()->prepare('SELECT * FROM addresses WHERE user_id=? ORDER BY id DESC');$stmt->execute([current_user()['id']]);$addresses=$stmt->fetchAll();
render_header('Your addresses','Manage your saved delivery addresses.',false);
?>
<div class="wrap page-intro"><h1>Your addresses</h1><p>Saved delivery details are visible only to you.</p></div><div class="wrap">
<?php if(!empty($error)): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
<?php foreach($addresses as $address): ?><article class="panel"><strong><?= e($address['recipient_name']) ?></strong> · <?= e($address['phone']) ?><p><?= e($address['line1']) ?> <?= e($address['line2']) ?><br><?= e($address['city']) ?>, <?= e($address['state']) ?> <?= e($address['postal_code']) ?></p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$address['id'] ?>"><button class="button-secondary button-small">Remove address</button></form></article><?php endforeach ?>
<section class="panel"><h2>Add address</h2><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php foreach(['recipient_name'=>'Recipient name','phone'=>'Phone','line1'=>'Address line 1','line2'=>'Address line 2 (optional)','city'=>'City','state'=>'State','postal_code'=>'6-digit PIN code','label'=>'Label (Home/Work)'] as $name=>$label): ?><div class="field"><label for="<?= e($name) ?>"><?= e($label) ?></label><input id="<?= e($name) ?>" name="<?= e($name) ?>" <?= $name==='postal_code'?'inputmode="numeric" pattern="[0-9]{6}" maxlength="6"':'' ?> <?= !in_array($name,['line2','label'])?'required':'' ?>></div><?php endforeach ?>
<div class="field field-wide"><button>Save address</button></div></form></section></div><?php render_footer(); ?>
