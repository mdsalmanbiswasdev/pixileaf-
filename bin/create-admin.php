<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';
$email=strtolower(trim((string)readline('Admin email: ')));
$name=trim((string)readline('Admin name: '));
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$name===''){fwrite(STDERR,"A valid email and name are required.\n");exit(1);}
fwrite(STDOUT,"Admin password (12+ characters): ");
$password=trim((string)fgets(STDIN));
if(strlen($password)<12){fwrite(STDERR,"Password must have at least 12 characters.\n");exit(1);}
$pdo=db();$pdo->beginTransaction();
try{
 $pdo->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
 $userId=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO user_roles(user_id,role_id) SELECT ?,id FROM roles WHERE name='admin'")->execute([$userId]);
 $pdo->commit();
 fwrite(STDOUT,"Admin account created for {$email}.\n");
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,"Could not create admin: ".$e->getMessage()."\n");exit(1);}
