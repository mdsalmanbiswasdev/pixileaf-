<?php
declare(strict_types=1);

function auth_identifier(string $email): string
{
    return hash('sha256', strtolower(trim($email)) . '|' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function auth_is_limited(string $email): bool
{
    $stmt = db()->prepare('SELECT locked_until FROM auth_attempts WHERE identifier_hash=?');
    $stmt->execute([auth_identifier($email)]);
    $lockedUntil = $stmt->fetchColumn();
    return $lockedUntil !== false && $lockedUntil !== null && strtotime((string)$lockedUntil) > time();
}

function auth_failed(string $email): void
{
    $hash = auth_identifier($email);
    db()->prepare(
        "INSERT INTO auth_attempts(identifier_hash,attempts,window_started_at) VALUES(?,1,NOW())
         ON DUPLICATE KEY UPDATE
         attempts=IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,attempts+1),
         window_started_at=IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),NOW(),window_started_at),
         locked_until=IF(IF(window_started_at < DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,attempts+1)>=5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),locked_until)"
    )->execute([$hash]);
}

function auth_succeeded(string $email): void
{
    db()->prepare('DELETE FROM auth_attempts WHERE identifier_hash=?')->execute([auth_identifier($email)]);
}

function sign_in_user(array $user): void
{
    session_regenerate_id(true);
    $roles = db()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');
    $roles->execute([$user['id']]);
    $_SESSION['user'] = ['id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email'],'roles'=>array_column($roles->fetchAll(),'name')];
    if (!empty($_SESSION['cart'])) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO carts(user_id) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$user['id']]);
            $cartId = (int)$pdo->lastInsertId();
            $add = $pdo->prepare('INSERT INTO cart_items(cart_id,product_id,variant_id,quantity) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE quantity=LEAST(quantity+VALUES(quantity),99)');
            foreach ($_SESSION['cart'] as $key=>$quantity) {
                $parts=explode(':',(string)$key,2);
                if (ctype_digit($parts[0])) $add->execute([$cartId,(int)$parts[0],isset($parts[1])&&ctype_digit($parts[1])?(int)$parts[1]:null,min(99,max(1,(int)$quantity))]);
            }
            $pdo->commit();
            unset($_SESSION['cart']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
