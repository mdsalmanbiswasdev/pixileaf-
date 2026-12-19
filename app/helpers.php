<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim(getenv('APP_URL') ?: '', '/') . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function product_url(string $slug): string
{
    return url('products/' . rawurlencode($slug));
}

function category_url(string $slug): string
{
    return url('categories/' . rawurlencode($slug));
}

function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string)($_POST['_csrf'] ?? '');
    if ($token === '' || !hash_equals((string)($_SESSION['_csrf'] ?? ''), $token)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh, and try again.');
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    $user = current_user();
    if (!$user) {
        flash('notice', 'Please sign in to continue.');
        redirect('login.php');
    }
    $active = db()->prepare('SELECT is_active FROM users WHERE id=?');
    $active->execute([$user['id']]);
    if (!(bool)$active->fetchColumn()) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('notice', 'Your account is unavailable. Please contact support.');
        redirect('login.php');
    }
}

function require_admin(): void
{
    require_login();
    $stmt = db()->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.name='admin'");
    $stmt->execute([current_user()['id']]);
    if (!$stmt->fetchColumn()) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

function money(int $paise): string
{
    $rupees = intdiv($paise, 100);
    $fraction = $paise % 100;
    $digits=(string)$rupees;
    if(strlen($digits)>3){
        $lastThree=substr($digits,-3);
        $head=substr($digits,0,-3);
        $groups=[];
        while(strlen($head)>2){array_unshift($groups,substr($head,-2));$head=substr($head,0,-2);}
        if($head!=='')array_unshift($groups,$head);
        $digits=implode(',',$groups).','.$lastThree;
    }
    return '₹' . $digits . '.' . str_pad((string)$fraction, 2, '0', STR_PAD_LEFT);
}

function paise_decimal(int $paise): string
{
    return intdiv($paise, 100) . '.' . str_pad((string)($paise % 100), 2, '0', STR_PAD_LEFT);
}

function price_to_paise(string $price): ?int
{
    $price = trim($price);
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $price)) return null;
    [$whole,$fraction] = array_pad(explode('.', $price, 2), 2, '0');
    $fraction = str_pad($fraction, 2, '0');
    if (strlen($whole) > 10 || (int)$whole > intdiv(PHP_INT_MAX - (int)$fraction, 100)) return null;
    return (int)$whole * 100 + (int)$fraction;
}

function basis_point_discount(int $amountPaise, int $basisPoints): int
{
    $basisPoints = min(10000, max(0, $basisPoints));
    return intdiv($amountPaise, 10000) * $basisPoints
        + intdiv(($amountPaise % 10000) * $basisPoints, 10000);
}

function audit_admin(string $action, string $entityType, ?string $entityId = null, array $details = []): void
{
    db()->prepare('INSERT INTO audit_logs(admin_user_id,action,entity_type,entity_id,details,ip_address) VALUES(?,?,?,?,?,?)')
        ->execute([current_user()['id'] ?? null,$action,$entityType,$entityId,json_encode($details,JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR'] ?? null]);
}

function product_image(?string $path): string
{
    if ($path && preg_match('~^/assets/images/[a-zA-Z0-9._/-]+$~', $path)) {
        return url(ltrim($path, '/'));
    }
    return asset('images/plant-placeholder.svg');
}

function cart_items(): array
{
    if (current_user()) {
        $stmt = db()->prepare(
            'SELECT ci.product_id,ci.variant_id,ci.quantity,p.name,p.slug,
                    COALESCE(v.price_paise,p.price_paise) price_paise,
                    IF(v.id IS NULL,p.stock,v.stock) stock,v.name variant_name,
                    (SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC, id LIMIT 1) image_path
             FROM cart_items ci JOIN carts c ON c.id=ci.cart_id JOIN products p ON p.id=ci.product_id
             LEFT JOIN product_variants v ON v.id=ci.variant_id AND v.is_active=1
             WHERE c.user_id=? AND p.is_active=1 AND (ci.variant_id IS NULL OR v.id IS NOT NULL)'
        );
        $stmt->execute([current_user()['id']]);
        return $stmt->fetchAll();
    }
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        return [];
    }
    $keys = array_keys($cart);
    $conditions = [];
    $params = [];
    foreach ($keys as $key) {
        $parts = explode(':', (string)$key, 2);
        $productId = filter_var($parts[0], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $variantId = isset($parts[1]) ? filter_var($parts[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : null;
        if ($productId === false || (isset($parts[1]) && $variantId === false)) continue;
        $conditions[] = '(p.id=? AND ' . (isset($parts[1]) ? 'v.id=?' : 'v.id IS NULL') . ')';
        $params[] = $productId;
        if (isset($parts[1])) $params[] = $variantId;
    }
    if (!$conditions) {
        return [];
    }
    $sql = "SELECT p.id product_id,v.id variant_id,p.name,p.slug,
                COALESCE(v.price_paise,p.price_paise) price_paise,
                IF(v.id IS NULL,p.stock,v.stock) stock,v.name variant_name,
                (SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC, id LIMIT 1) image_path
         FROM products p LEFT JOIN product_variants v ON v.product_id=p.id AND v.is_active=1
         WHERE p.is_active=1 AND (" . implode(' OR ', $conditions) . ')';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as &$item) {
        $key = (int)$item['product_id'] . ($item['variant_id'] ? ':' . (int)$item['variant_id'] : '');
        $item['quantity'] = min((int)($cart[$key] ?? 1), max(1, (int)$item['stock']));
    }
    return $items;
}

function cart_count(): int
{
    return array_sum(array_map(static fn($item) => (int)$item['quantity'], cart_items()));
}

function render_header(string $title, string $description = '', bool $indexable = true): void
{
    $pageTitle = $title === 'PixiLeaf' ? $title : $title . ' | PixiLeaf';
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $canonicalPath = $script;
    if ($script === 'index.php') {
        $canonicalPath = '';
    } elseif ($script === 'product.php' && isset($_GET['slug'])) {
        $canonicalPath = 'products/' . rawurlencode((string)$_GET['slug']);
    } elseif ($script === 'category.php' && isset($_GET['slug'])) {
        $canonicalPath = 'categories/' . rawurlencode((string)$_GET['slug']);
    }
    $canonicalUrl = url($canonicalPath);
    require APP_PATH . '/views/layouts/header.php';
}

function render_footer(): void
{
    require APP_PATH . '/views/layouts/footer.php';
}
