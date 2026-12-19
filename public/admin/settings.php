<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();$pdo=db();$error=null;$notice=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=(string)($_POST['action']??'');
 try{
  if($action==='ads'){
   $pdo->prepare("INSERT INTO settings(`key`,value) VALUES('ads_enabled',?) ON DUPLICATE KEY UPDATE value=VALUES(value)")->execute([isset($_POST['ads_enabled'])?'1':'0']);
   $placements=$pdo->query('SELECT id,placement_key FROM ad_placements')->fetchAll();
   foreach($placements as $placement){
    $enabled=isset($_POST['enabled'][$placement['placement_key']])?1:0;
    $slot=trim((string)($_POST['slot'][$placement['placement_key']]??''));
    if($slot!==''&&!preg_match('/^[0-9]{6,20}$/',$slot))throw new RuntimeException('AdSense slot IDs must be numeric approved slot IDs.');
    $pdo->prepare('UPDATE ad_placements SET provider=\'adsense\',approved_slot_id=?,enabled=? WHERE id=?')->execute([$slot?:null,$enabled,$placement['id']]);
   }
   audit_admin('update','ad_placements');$notice='Ad settings saved. Slots render only on configured eligible pages.';
  }elseif($action==='shipping'){
   $pin=trim((string)($_POST['postal_prefix']??''));$name=trim((string)($_POST['zone_name']??''));$rate=price_to_paise((string)($_POST['rate']??''));
   if(!preg_match('/^\d{6}$/',$pin)||$name===''||$rate===null)throw new RuntimeException('Enter a zone name, six-digit PIN and valid shipping rate.');
   $pdo->prepare('INSERT INTO shipping_zones(name,postal_prefix,rate_paise,is_active) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),rate_paise=VALUES(rate_paise),is_active=VALUES(is_active)')->execute([$name,$pin,$rate,isset($_POST['is_active'])?1:0]);
   audit_admin('upsert','shipping_zone',$pin);$notice='Shipping zone saved.';
  }elseif($action==='coupon'){
   $code=strtoupper(trim((string)($_POST['code']??'')));$type=(string)($_POST['discount_type']??'');$valueRaw=(string)($_POST['discount_value']??'');$min=price_to_paise((string)($_POST['minimum']??'0'));
   if(!preg_match('/^[A-Z0-9_-]{3,40}$/',$code)||!in_array($type,['fixed','percent'],true)||$min===null)throw new RuntimeException('Enter a valid coupon code and discount.');
   if($type==='fixed')$value=price_to_paise($valueRaw);
   else{$percent=filter_var($valueRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);$value=$percent===false?null:(int)$percent*100;}
   if($value===null||$value<1)throw new RuntimeException('Fixed discounts must be valid INR; percentage discounts must be 1–100.');
   $limit=trim((string)($_POST['usage_limit']??''));$limitValue=$limit===''?null:filter_var($limit,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if($limit!==''&&$limitValue===false)throw new RuntimeException('Usage limit must be a positive number.');
   $parseDate=static function(string $value): ?string {
    if($value==='')return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);
    $dateErrors=DateTimeImmutable::getLastErrors();
    if(!$date||($dateErrors!==false&&($dateErrors['warning_count']||$dateErrors['error_count'])))throw new RuntimeException('Enter valid coupon start and expiry dates.');
    return $date->format('Y-m-d H:i:s');
   };
   $starts=$parseDate(trim((string)($_POST['starts_at']??'')));$expires=$parseDate(trim((string)($_POST['expires_at']??'')));
   if($starts&&$expires&&$starts>=$expires)throw new RuntimeException('Coupon expiry must be after its start date.');
   $pdo->prepare('INSERT INTO coupons(code,discount_type,discount_value,minimum_paise,starts_at,expires_at,usage_limit,is_active) VALUES(?,?,?,?,?,?,?,?)')->execute([$code,$type,$value,$min,$starts,$expires,$limitValue,isset($_POST['is_active'])?1:0]);
   audit_admin('create','coupon',$code);$notice='Coupon created.';
  }elseif($action==='coupon-disable'){
   $id=(int)($_POST['id']??0);$pdo->prepare('UPDATE coupons SET is_active=0 WHERE id=?')->execute([$id]);audit_admin('disable','coupon',(string)$id);$notice='Coupon disabled.';
  }elseif($action==='policy'){
   $allowed=['shipping','returns','privacy','terms','about','faq','contact'];
   foreach($allowed as $slug){$value=trim((string)($_POST['page'][$slug]??''));if($value!=='')$pdo->prepare('INSERT INTO settings(`key`,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)')->execute(['page_'.$slug,$value]);}
   audit_admin('update','policy_content');$notice='Policy and content drafts saved. Policy text still requires owner review.';
  }elseif($action==='banner'){
   $title=trim((string)($_POST['title']??''));$target=trim((string)($_POST['target_url']??''));if($title==='')throw new RuntimeException('Banner title is required.');
   if($target!==''&&(!filter_var($target,FILTER_VALIDATE_URL)||!str_starts_with($target,'https://')))throw new RuntimeException('Banner link must be a valid HTTPS URL.');
   $upload=$_FILES['banner_image']??null;if(!$upload||$upload['error']!==UPLOAD_ERR_OK||$upload['size']>5*1024*1024||!is_uploaded_file($upload['tmp_name']))throw new RuntimeException('Choose a banner image under 5 MB.');
   $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
   if(!isset($types[$mime])||!getimagesize($upload['tmp_name']))throw new RuntimeException('Banner must be a real JPEG, PNG or WebP image.');
   $dir=dirname(__DIR__).'/assets/images/uploads';if(!is_dir($dir)&&!mkdir($dir,0750,true)&&!is_dir($dir))throw new RuntimeException('Could not create image storage directory.');
   $filename=bin2hex(random_bytes(16)).'.'.$types[$mime];if(!move_uploaded_file($upload['tmp_name'],$dir.'/'.$filename))throw new RuntimeException('Could not store banner image.');
   $pdo->prepare('INSERT INTO banners(title,image_path,target_url,is_active,sort_order) VALUES(?,?,?,?,?)')->execute([$title,'/assets/images/uploads/'.$filename,$target?:null,isset($_POST['banner_active'])?1:0,(int)($_POST['sort_order']??0)]);
   audit_admin('create','banner',(string)$pdo->lastInsertId());$notice='Homepage banner saved.';
  }
 }catch(PDOException $e){if($e->getCode()==='23000')$error='That coupon or shipping PIN already exists.';else throw $e;}catch(RuntimeException $e){$error=$e->getMessage();}
}
$placements=$pdo->query('SELECT * FROM ad_placements ORDER BY id')->fetchAll();$zones=$pdo->query('SELECT * FROM shipping_zones ORDER BY name')->fetchAll();$coupons=$pdo->query('SELECT id,code,discount_type,discount_value,minimum_paise,expires_at,used_count,usage_limit,is_active FROM coupons ORDER BY id DESC')->fetchAll();
$pages=['shipping','returns','privacy','terms','about','faq','contact'];$pageValues=[];
foreach($pages as $slug){$q=$pdo->prepare('SELECT value FROM settings WHERE `key`=?');$q->execute(['page_'.$slug]);$pageValues[$slug]=$q->fetchColumn()?:'';}
render_header('Site settings','Configure advertising, shipping and content.',false);
?>
<div class="wrap page-intro"><h1>Settings</h1><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap">
<?php if($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?><?php if($notice): ?><p class="alert alert-success" role="status"><?= e($notice) ?></p><?php endif ?>
<section class="panel"><h2>Advertising placements</h2><p>All ads default off. Use only approved AdSense IDs. Six slots are configuration options, not a recommendation to show six ads on one page. AdSense approval and consent requirements apply. Ads are never shown on checkout, cart, payment, account, admin or confirmation pages.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ads"><label><input type="checkbox" name="ads_enabled" value="1" <?= $pdo->query("SELECT value FROM settings WHERE `key`='ads_enabled'")->fetchColumn()==='1'?'checked':'' ?>> Enable configured ads site-wide</label>
<div class="table-scroll"><table class="cart-table"><thead><tr><th>Placement</th><th>Eligible page</th><th>Approved slot ID</th><th>Enabled</th></tr></thead><tbody><?php foreach($placements as $p): ?><tr><td><?= e($p['placement_key']) ?></td><td><?= e($p['eligible_page']) ?></td><td><input name="slot[<?= e($p['placement_key']) ?>]" value="<?= e($p['approved_slot_id']??'') ?>" inputmode="numeric" pattern="[0-9]{6,20}"></td><td><input type="checkbox" name="enabled[<?= e($p['placement_key']) ?>]" value="1" <?= $p['enabled']?'checked':'' ?> aria-label="Enable <?= e($p['placement_key']) ?>"></td></tr><?php endforeach ?></tbody></table></div><button>Save ad settings</button></form></section>
<section class="panel"><h2>Shipping zones / PIN serviceability</h2><p>No delivery estimates or rates are invented; only enabled exact PIN matches are serviceable.</p><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="shipping"><div class="field"><label>Zone name</label><input name="zone_name" required></div><div class="field"><label>Six-digit PIN</label><input name="postal_prefix" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div><div class="field"><label>Rate in INR</label><input name="rate" inputmode="decimal" required></div><div class="field"><label><input type="checkbox" name="is_active" checked> Active</label></div><div class="field"><button>Save zone</button></div></form>
<?php foreach($zones as $z): ?><div class="summary-row"><span><?= e($z['name']) ?> · <?= e($z['postal_prefix']) ?> · <?= e(money((int)$z['rate_paise'])) ?></span><span><?= $z['is_active']?'Active':'Disabled' ?></span></div><?php endforeach ?></section>
<section class="panel"><h2>Coupons</h2><p>Percent discounts use whole percentages; fixed discounts and minimums use INR.</p><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="coupon"><div class="field"><label>Code</label><input name="code" required></div><div class="field"><label>Discount type</label><select name="discount_type"><option value="fixed">Fixed INR</option><option value="percent">Percent (1–100)</option></select></div><div class="field"><label>Discount value</label><input name="discount_value" required></div><div class="field"><label>Minimum order INR</label><input name="minimum" value="0" required></div><div class="field"><label>Usage limit (optional)</label><input name="usage_limit" type="number" min="1"></div><div class="field"><label>Starts at (optional)</label><input name="starts_at" type="datetime-local"></div><div class="field"><label>Expires at (optional)</label><input name="expires_at" type="datetime-local"></div><div class="field"><label><input type="checkbox" name="is_active" checked> Active</label></div><div class="field"><button>Create coupon</button></div></form>
<?php foreach($coupons as $c): ?><div class="summary-row"><span><?= e($c['code']) ?> · <?= e($c['discount_type']) ?> · <?= $c['discount_type']==='fixed'?e(money((int)$c['discount_value'])):e(intdiv((int)$c['discount_value'],100).'%') ?> off · min <?= e(money((int)$c['minimum_paise'])) ?></span><span><?= (int)$c['used_count'] ?><?= $c['usage_limit']!==null?'/'.(int)$c['usage_limit']:'' ?> used · <?= $c['is_active']?'Active':'Inactive' ?> <?php if($c['is_active']): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="coupon-disable"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="button-secondary button-small">Disable</button></form><?php endif ?></span></div><?php endforeach ?></section>
<section class="panel"><h2>Editable page content (draft)</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="policy"><?php foreach($pages as $slug): ?><div class="field"><label for="page-<?= e($slug) ?>"><?= e(ucfirst($slug)) ?></label><textarea id="page-<?= e($slug) ?>" name="page[<?= e($slug) ?>]" rows="3"><?= e($pageValues[$slug]) ?></textarea></div><?php endforeach ?><p class="alert">Policy text is owner-editable draft content and must be reviewed before launch.</p><button>Save page content</button></form></section>
<section class="panel"><h2>Homepage banners</h2><p>Only owner-approved images and HTTPS links should be used.</p><form method="post" enctype="multipart/form-data" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="banner"><div class="field"><label>Title</label><input name="title" required></div><div class="field"><label>Target HTTPS URL</label><input name="target_url" type="url"></div><div class="field"><label>Banner image (JPEG, PNG or WebP; up to 5 MB)</label><input name="banner_image" type="file" accept="image/jpeg,image/png,image/webp" required></div><div class="field"><label>Sort order</label><input name="sort_order" type="number" value="0"></div><div class="field"><label><input type="checkbox" name="banner_active"> Publish</label></div><div class="field"><button>Save banner</button></div></form></section>
</div><?php render_footer(); ?>
