<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
require_admin();$pdo=db();$error=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=$_POST['action']??'';
 if($action==='archive'){$id=(int)($_POST['id']??0);$pdo->prepare('UPDATE categories SET is_active=0 WHERE id=?')->execute([$id]);audit_admin('archive','category',(string)$id);redirect('admin/categories.php');}
 if($action==='save'){
  $id=(int)($_POST['id']??0);$name=trim((string)($_POST['name']??''));$slug=strtolower(trim((string)($_POST['slug']??'')));if($slug==='')$slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($name))??'','-');
  $parent=(int)($_POST['parent_id']??0);$description=trim((string)($_POST['description']??''));
  $cycle=false;
  if($id&&$parent){
   $descendants=$pdo->prepare('WITH RECURSIVE tree(id) AS (SELECT id FROM categories WHERE parent_id=? UNION ALL SELECT c.id FROM categories c JOIN tree t ON c.parent_id=t.id) SELECT id FROM tree');
   $descendants->execute([$id]);$cycle=in_array($parent,array_map('intval',array_column($descendants->fetchAll(),'id')),true);
  }
  if($name===''||mb_strlen($name)>120||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/',$slug)||$parent===$id||$cycle)$error='Enter a valid category name and slug. Category nesting cannot contain a cycle.';
  else{try{if($id)$pdo->prepare('UPDATE categories SET parent_id=?,name=?,slug=?,description=?,is_active=? WHERE id=?')->execute([$parent?:null,$name,$slug,$description?:null,isset($_POST['is_active'])?1:0,$id]);else $pdo->prepare('INSERT INTO categories(parent_id,name,slug,description) VALUES(?,?,?,?)')->execute([$parent?:null,$name,$slug,$description?:null]);$categoryId=$id?: (int)$pdo->lastInsertId();audit_admin($id?'update':'create','category',(string)$categoryId);redirect('admin/categories.php');}catch(PDOException $e){if($e->getCode()==='23000')$error='That category slug already exists.';else throw $e;}}
 }
}
$edit=null;if(isset($_GET['edit'])&&ctype_digit((string)$_GET['edit'])){$q=$pdo->prepare('SELECT * FROM categories WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch();}
$categories=$pdo->query('SELECT c.*,p.name parent_name FROM categories c LEFT JOIN categories p ON p.id=c.parent_id ORDER BY COALESCE(p.name,c.name),c.name')->fetchAll();
render_header('Categories admin','Manage plant categories.',false);
?>
<div class="wrap page-intro"><h1>Categories</h1><a href="<?= e(url('admin/index.php')) ?>">← Dashboard</a></div><div class="wrap"><?php if($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif ?>
<section class="panel"><h2><?= $edit?'Edit category':'Add category' ?></h2><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id']??0) ?>"><div class="field"><label for="name">Name</label><input id="name" name="name" required value="<?= e($edit['name']??'') ?>"></div><div class="field"><label for="slug">Slug</label><input id="slug" name="slug" required value="<?= e($edit['slug']??'') ?>"></div><div class="field"><label for="parent">Parent category</label><select id="parent" name="parent_id"><option value="">Top-level</option><?php foreach($categories as $c): if((int)$c['id']===(int)($edit['id']??0))continue; ?><option value="<?= (int)$c['id'] ?>" <?= (int)($edit['parent_id']??0)===(int)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach ?></select></div><div class="field"><label for="description">Description</label><input id="description" name="description" value="<?= e($edit['description']??'') ?>"></div><?php if($edit): ?><div class="field"><label><input type="checkbox" name="is_active" value="1" <?= $edit['is_active']?'checked':'' ?>> Active</label></div><?php endif ?><div class="field field-wide"><button>Save category</button></div></form></section>
<section class="panel"><h2>Category list</h2><?php foreach($categories as $c): ?><div class="summary-row"><span><?= $c['parent_name']?e($c['parent_name']).' → ':'' ?><strong><?= e($c['name']) ?></strong> <span class="muted">(<?= e($c['slug']) ?>)</span></span><span><a href="?edit=<?= (int)$c['id'] ?>">Edit</a> · <?= $c['is_active']?'Active':'Archived' ?><?php if($c['is_active']): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="button-secondary button-small">Archive</button></form><?php endif ?></span></div><?php endforeach ?></section></div><?php render_footer(); ?>
