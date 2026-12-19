<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';

require_admin();

$pdo = db();
$error = null;
$edit = null;

/*
|--------------------------------------------------------------------------
| Product management actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = (string)($_POST['action'] ?? '');

    // Archive product
    if ($action === 'archive') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE products SET is_active=0 WHERE id=?'
            )->execute([$id]);

            audit_admin('archive', 'product', (string)$id);
        }

        redirect('admin/products.php?status=all');
    }

    // Restore product
    if ($action === 'restore') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE products SET is_active=1 WHERE id=?'
            )->execute([$id]);

            audit_admin('restore', 'product', (string)$id);
        }

        redirect('admin/products.php?status=all');
    }

    // Save product
    if ($action === 'save') {

        $id = (int)($_POST['id'] ?? 0);

        $name = trim((string)($_POST['name'] ?? ''));
        $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
        $slug = strtolower(trim((string)($_POST['slug'] ?? '')));

        if ($slug === '') {
            $slug = trim(
                preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '',
                '-'
            );
        }

        $price = price_to_paise((string)($_POST['price'] ?? ''));

        $compareRaw = trim((string)($_POST['compare_at'] ?? ''));

        $compare = $compareRaw === ''
            ? null
            : price_to_paise($compareRaw);

        $stock = filter_var(
            $_POST['stock'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                    'max_range' => 1000000
                ]
            ]
        );

        $weightRaw = trim((string)($_POST['weight_grams'] ?? ''));

        $weight = $weightRaw === ''
            ? null
            : filter_var(
                $weightRaw,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 0,
                        'max_range' => 2147483647
                    ]
                ]
            );

        $category = (int)($_POST['category_id'] ?? 0);

        $active = isset($_POST['is_active']) ? 1 : 0;

        // Preserve existing purchasing approval logic.
        $isDemo = isset($_POST['verified_for_sale']) ? 0 : 1;

        $featured = isset($_POST['is_featured']) ? 1 : 0;

        $botanical = trim((string)($_POST['botanical_name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        $height = trim((string)($_POST['height_cm'] ?? ''));
        $potSize = trim((string)($_POST['pot_size'] ?? ''));
        $variant = trim((string)($_POST['variant'] ?? ''));

        $sunlight = trim((string)($_POST['care_sunlight'] ?? ''));
        $watering = trim((string)($_POST['care_watering'] ?? ''));

        $imageAlt = trim((string)($_POST['image_alt'] ?? ''));
        $stockReason = trim((string)($_POST['stock_reason'] ?? ''));

        /*
        |--------------------------------------------------------------------------
        | Validate fields
        |--------------------------------------------------------------------------
        */

        if (
            $name === ''
            || mb_strlen($name) > 180
            || !preg_match('/^[A-Z0-9_-]{2,80}$/', $sku)
            || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || $price === null
            || $price <= 0
            || (
                $compareRaw !== ''
                && ($compare === null || $compare <= $price)
            )
            || $stock === false
            || (
                $weightRaw !== ''
                && $weight === false
            )
            || mb_strlen($botanical) > 180
            || mb_strlen($description) > 60000
            || mb_strlen($height) > 80
            || mb_strlen($potSize) > 80
            || mb_strlen($variant) > 120
            || mb_strlen($sunlight) > 180
            || mb_strlen($watering) > 180
            || mb_strlen($imageAlt) > 220
            || mb_strlen($stockReason) > 220
        ) {
            $error = 'Check the product name, SKU, slug, prices, stock and field lengths.';
        }

        /*
        |--------------------------------------------------------------------------
        | Validate category
        |--------------------------------------------------------------------------
        */

        if ($error === null && $category > 0) {

            $categoryCheck = $pdo->prepare(
                'SELECT id FROM categories WHERE id=? AND is_active=1'
            );

            $categoryCheck->execute([$category]);

            if (!$categoryCheck->fetch()) {
                $error = 'Please select a valid active category.';
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Validate image uploads
        |--------------------------------------------------------------------------
        */

        $uploads = [];

        if ($error === null && isset($_FILES['images'])) {

            $files = $_FILES['images'];

            if (is_array($files['name'])) {

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                foreach ($files['name'] as $index => $originalName) {

                    $uploadError = $files['error'][$index] ?? UPLOAD_ERR_NO_FILE;

                    if ($uploadError === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($uploadError !== UPLOAD_ERR_OK) {
                        $error = 'A product image could not be uploaded.';
                        break;
                    }

                    $tmp = $files['tmp_name'][$index];

                    $size = (int)($files['size'][$index] ?? 0);

                    if (
                        !is_uploaded_file($tmp)
                        || $size <= 0
                        || $size > 5 * 1024 * 1024
                    ) {
                        $error = 'Each product image must be under 5 MB.';
                        break;
                    }

                    $mime = $finfo->file($tmp);

                    if (
                        !isset($allowed[$mime])
                        || !getimagesize($tmp)
                    ) {
                        $error = 'Only valid JPEG, PNG and WebP images are accepted.';
                        break;
                    }

                    $uploads[] = [
                        'tmp' => $tmp,
                        'extension' => $allowed[$mime],
                        'index' => $index
                    ];
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Save product
        |--------------------------------------------------------------------------
        */

        if ($error === null) {

            $pdo->beginTransaction();

            $savedFiles = [];

            try {

                if ($id > 0) {

                    $old = $pdo->prepare(
                        'SELECT stock FROM products WHERE id=? FOR UPDATE'
                    );

                    $old->execute([$id]);

                    $existing = $old->fetch();

                    if (!$existing) {
                        throw new RuntimeException('Product not found.');
                    }

                    $pdo->prepare(
                        'UPDATE products SET
                            category_id=?,
                            sku=?,
                            name=?,
                            slug=?,
                            botanical_name=?,
                            description=?,
                            price_paise=?,
                            compare_at_paise=?,
                            stock=?,
                            weight_grams=?,
                            height_cm=?,
                            pot_size=?,
                            variant=?,
                            care_sunlight=?,
                            care_watering=?,
                            is_active=?,
                            is_demo=?,
                            is_featured=?
                        WHERE id=?'
                    )->execute([
                        $category ?: null,
                        $sku,
                        $name,
                        $slug,
                        $botanical ?: null,
                        $description ?: null,
                        $price,
                        $compare,
                        $stock,
                        $weight,
                        $height ?: null,
                        $potSize ?: null,
                        $variant ?: null,
                        $sunlight ?: null,
                        $watering ?: null,
                        $active,
                        $isDemo,
                        $featured,
                        $id
                    ]);

                    $productId = $id;

                    $change = (int)$stock - (int)$existing['stock'];

                } else {

                    $pdo->prepare(
                        'INSERT INTO products (
                            category_id,sku,name,slug,botanical_name,
                            description,price_paise,compare_at_paise,
                            stock,weight_grams,height_cm,pot_size,
                            variant,care_sunlight,care_watering,
                            is_active,is_demo,is_featured
                        ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        $category ?: null,
                        $sku,
                        $name,
                        $slug,
                        $botanical ?: null,
                        $description ?: null,
                        $price,
                        $compare,
                        $stock,
                        $weight,
                        $height ?: null,
                        $potSize ?: null,
                        $variant ?: null,
                        $sunlight ?: null,
                        $watering ?: null,
                        $active,
                        $isDemo,
                        $featured
                    ]);

                    $productId = (int)$pdo->lastInsertId();

                    $change = (int)$stock;
                }

                // Check image count.
                $imageCountQuery = $pdo->prepare(
                    'SELECT COUNT(*) FROM product_images WHERE product_id=?'
                );

                $imageCountQuery->execute([$productId]);

                $existingImageCount = (int)$imageCountQuery->fetchColumn();

                if ($existingImageCount + count($uploads) > 5) {
                    throw new RuntimeException(
                        'A product can have a maximum of 5 images in total.'
                    );
                }

                // Record stock changes.
                if ($change !== 0) {

                    if ($stockReason === '') {
                        throw new RuntimeException(
                            'Please provide an inventory reason when stock changes.'
                        );
                    }

                    $pdo->prepare(
                        'INSERT INTO inventory_movements (
                            product_id,admin_user_id,quantity_change,reason
                        ) VALUES (?,?,?,?)'
                    )->execute([
                        $productId,
                        current_user()['id'],
                        $change,
                        $stockReason
                    ]);
                }

                // Upload images.
                if ($uploads) {

                    $dir = dirname(__DIR__) . '/assets/images/uploads';

                    if (
                        !is_dir($dir)
                        && !mkdir($dir, 0750, true)
                        && !is_dir($dir)
                    ) {
                        throw new RuntimeException(
                            'Could not create image storage directory.'
                        );
                    }

                    foreach ($uploads as $upload) {

                        $filename = bin2hex(random_bytes(16))
                            . '.'
                            . $upload['extension'];

                        $destination = $dir . '/' . $filename;

                        if (!move_uploaded_file(
                            $upload['tmp'],
                            $destination
                        )) {
                            throw new RuntimeException(
                                'Could not store product image.'
                            );
                        }

                        $savedFiles[] = $destination;

                        $primary = isset($_POST['primary_first'])
                            && (int)$upload['index'] === 0;

                        if ($primary) {
                            $pdo->prepare(
                                'UPDATE product_images
                                 SET is_primary=0
                                 WHERE product_id=?'
                            )->execute([$productId]);
                        }

                        $pdo->prepare(
                            'INSERT INTO product_images (
                                product_id,image_path,alt_text,is_primary,sort_order
                            ) VALUES (?,?,?,?,?)'
                        )->execute([
                            $productId,
                            '/assets/images/uploads/' . $filename,
                            $imageAlt ?: $name,
                            $primary ? 1 : 0,
                            $existingImageCount + (int)$upload['index']
                        ]);
                    }
                }

                audit_admin(
                    $id ? 'update' : 'create',
                    'product',
                    (string)$productId,
                    ['sku' => $sku]
                );

                $pdo->commit();

                redirect('admin/products.php?status=all');

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                foreach ($savedFiles as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }

                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Could not save product. Check SKU and slug uniqueness.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load product for editing
|--------------------------------------------------------------------------
*/

if ($error !== null && ($_POST['action'] ?? '') === 'save') {

    $edit = ['id' => (int)($_POST['id'] ?? 0)];

} elseif (
    isset($_GET['edit'])
    && ctype_digit((string)$_GET['edit'])
) {

    $q = $pdo->prepare('SELECT * FROM products WHERE id=?');

    $q->execute([(int)$_GET['edit']]);

    $edit = $q->fetch();
}

/*
|--------------------------------------------------------------------------
| Product filters
|--------------------------------------------------------------------------
*/

$status = (string)($_GET['status'] ?? 'all');

if (!in_array($status, ['all', 'active', 'archived'], true)) {
    $status = 'all';
}

$search = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];

if ($status === 'active') {
    $where[] = 'p.is_active=1';
} elseif ($status === 'archived') {
    $where[] = 'p.is_active=0';
}

if ($search !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/*
|--------------------------------------------------------------------------
| Dashboard statistics
|--------------------------------------------------------------------------
*/

$stats = $pdo->query(
    'SELECT
        COUNT(*) AS total,
        SUM(is_active=1) AS active,
        SUM(is_active=0) AS archived,
        SUM(is_demo=0) AS verified
     FROM products'
)->fetch();

$totalProducts = (int)($stats['total'] ?? 0);
$activeProducts = (int)($stats['active'] ?? 0);
$archivedProducts = (int)($stats['archived'] ?? 0);
$verifiedProducts = (int)($stats['verified'] ?? 0);

/*
|--------------------------------------------------------------------------
| Load products
|--------------------------------------------------------------------------
*/

$productQuery = $pdo->prepare(
    'SELECT
        p.id,
        p.sku,
        p.name,
        p.price_paise,
        p.stock,
        p.is_active,
        p.is_demo,
        p.is_featured,
        c.name category_name
     FROM products p
     LEFT JOIN categories c ON c.id=p.category_id
     ' . $whereSql . '
     ORDER BY p.id DESC
     LIMIT 200'
);

$productQuery->execute($params);

$products = $productQuery->fetchAll();

/*
|--------------------------------------------------------------------------
| Load categories
|--------------------------------------------------------------------------
*/

$categories = $pdo->query(
    'SELECT id,name FROM categories
     WHERE is_active=1
     ORDER BY name'
)->fetchAll();

render_header('Products admin', 'Manage PixiLeaf products.', false);

?>

<style>

/* =========================================================
   PIXILEAF PRODUCT ADMIN
========================================================= */

.pl-admin {
    --pl-green: #236b45;
    --pl-dark: #17452e;
    --pl-light: #edf7ef;
    --pl-border: #e2ebe3;
    --pl-muted: #718078;
    --pl-bg: #f5f8f5;

    padding: 30px 0 65px;
    background: var(--pl-bg);
    min-height: 80vh;
}

.pl-admin * {
    box-sizing: border-box;
}

.pl-container {
    width: min(1240px, calc(100% - 36px));
    margin: 0 auto;
}

.pl-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}

.pl-eyebrow {
    display: inline-block;
    color: var(--pl-green);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.pl-heading h1 {
    margin: 0;
    color: #183e2b;
    font-size: clamp(28px, 4vw, 38px);
    font-weight: 850;
    letter-spacing: -1.5px;
}

.pl-heading p {
    color: var(--pl-muted);
    margin: 8px 0 0;
    font-size: 14px;
}

.pl-back {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 18px;
    border: 1px solid var(--pl-border);
    border-radius: 12px;
    color: var(--pl-dark);
    background: #fff;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
}

.pl-back:hover {
    background: var(--pl-light);
}

/* Statistics */

.pl-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 25px;
}

.pl-stat {
    background: #fff;
    border: 1px solid var(--pl-border);
    border-radius: 18px;
    padding: 22px;
    box-shadow: 0 5px 20px rgba(29, 76, 48, .035);
}

.pl-stat-label {
    color: var(--pl-muted);
    font-size: 13px;
    font-weight: 650;
}

.pl-stat-number {
    color: var(--pl-dark);
    font-size: 31px;
    font-weight: 850;
    margin-top: 9px;
    letter-spacing: -1px;
}

.pl-stat-note {
    margin-top: 5px;
    color: #8b9890;
    font-size: 12px;
}

.pl-stat-icon {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: var(--pl-light);
    color: var(--pl-green);
    font-size: 18px;
    margin-bottom: 15px;
}

/* Cards */

.pl-card {
    background: #fff;
    border: 1px solid var(--pl-border);
    border-radius: 20px;
    padding: 26px;
    margin-bottom: 24px;
    box-shadow: 0 6px 25px rgba(29, 76, 48, .035);
}

.pl-card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.pl-card-heading h2 {
    margin: 0;
    color: var(--pl-dark);
    font-size: 20px;
    font-weight: 800;
}

.pl-card-heading p {
    margin: 6px 0 0;
    color: var(--pl-muted);
    font-size: 13px;
}

/* Form */

.pl-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.pl-field {
    min-width: 0;
}

.pl-wide {
    grid-column: 1 / -1;
}

.pl-field label {
    display: block;
    margin-bottom: 8px;
    color: #345541;
    font-size: 13px;
    font-weight: 750;
}

.pl-field input:not([type="checkbox"]):not([type="file"]),
.pl-field select,
.pl-field textarea {
    width: 100%;
    min-height: 46px;
    padding: 12px 14px;
    border: 1px solid #dce7de;
    border-radius: 11px;
    background: #fbfdfb;
    color: #234631;
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: .2s ease;
}

.pl-field textarea {
    min-height: 120px;
    resize: vertical;
}

.pl-field input:focus,
.pl-field select:focus,
.pl-field textarea:focus {
    border-color: #4b9869;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(75, 152, 105, .12);
}

.pl-field input[type="file"] {
    width: 100%;
    padding: 12px;
    border: 1px dashed #a9cbb3;
    border-radius: 11px;
    background: #f7fbf7;
}

.pl-hint {
    display: block;
    color: #829187;
    font-size: 11px;
    margin-top: 6px;
}

.pl-checks {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding: 18px;
    border: 1px solid var(--pl-border);
    background: #f9fcf9;
    border-radius: 14px;
}

.pl-check {
    display: flex !important;
    align-items: center;
    gap: 9px;
    margin: 0 !important;
    padding: 9px 12px;
    background: #fff;
    border: 1px solid var(--pl-border);
    border-radius: 10px;
    cursor: pointer;
}

.pl-check input {
    accent-color: var(--pl-green);
    width: 16px;
    height: 16px;
}

.pl-submit {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    min-height: 48px;
    padding: 13px 24px;
    border: none;
    border-radius: 12px;
    background: var(--pl-green);
    color: #fff;
    font-family: inherit;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s ease;
}

.pl-submit:hover {
    background: var(--pl-dark);
    transform: translateY(-1px);
}

.pl-cancel {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 18px;
    border: 1px solid var(--pl-border);
    border-radius: 12px;
    background: #fff;
    color: #52665a;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
}

.pl-form-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

/* Alerts */

.pl-alert {
    padding: 15px 18px;
    margin-bottom: 22px;
    border: 1px solid #f0caca;
    border-radius: 12px;
    background: #fff3f3;
    color: #a42e2e;
    font-size: 14px;
    font-weight: 650;
}

/* Filters */

.pl-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.pl-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.pl-tab {
    display: inline-flex;
    align-items: center;
    padding: 10px 15px;
    border: 1px solid var(--pl-border);
    border-radius: 10px;
    background: #fff;
    color: #5c7163;
    text-decoration: none;
    font-size: 12px;
    font-weight: 750;
    transition: .2s;
}

.pl-tab:hover,
.pl-tab.active {
    background: var(--pl-green);
    border-color: var(--pl-green);
    color: #fff;
}

.pl-search {
    display: flex;
    gap: 8px;
}

.pl-search input {
    width: 220px;
    min-height: 40px;
    padding: 10px 12px;
    border: 1px solid var(--pl-border);
    border-radius: 10px;
    font-family: inherit;
}

.pl-search button {
    padding: 10px 15px;
    border: none;
    border-radius: 10px;
    background: #e9f4eb;
    color: var(--pl-dark);
    font-weight: 750;
    cursor: pointer;
}

/* Table */

.pl-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--pl-border);
    border-radius: 14px;
}

.pl-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
    background: #fff;
}

.pl-table th {
    padding: 15px 14px;
    background: #f5faf5;
    color: #627568;
    text-align: left;
    font-size: 11px;
    font-weight: 850;
    letter-spacing: .6px;
    text-transform: uppercase;
    white-space: nowrap;
}

.pl-table td {
    padding: 16px 14px;
    border-top: 1px solid #edf2ed;
    color: #365341;
    font-size: 13px;
    vertical-align: middle;
}

.pl-table tr:hover td {
    background: #fbfdfb;
}

.pl-product-name {
    color: #1f4931;
    font-weight: 800;
}

.pl-product-sku {
    color: #849188;
    font-size: 11px;
    margin-top: 4px;
}

.pl-badge {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.pl-badge-active {
    background: #e5f5e9;
    color: #267342;
}

.pl-badge-archived {
    background: #f0eeee;
    color: #746b6b;
}

.pl-badge-demo {
    background: #fff3df;
    color: #9c6a1d;
}

.pl-badge-verified {
    background: #e8f1ff;
    color: #3266a5;
}

.pl-badge-featured {
    background: #fff5d9;
    color: #946d19;
}

.pl-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}

.pl-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 10px;
    border: 1px solid var(--pl-border);
    border-radius: 8px;
    background: #fff;
    color: #386148;
    text-decoration: none;
    font-size: 11px;
    font-weight: 750;
    cursor: pointer;
}

.pl-action:hover {
    background: #edf7ef;
}

.pl-action-danger {
    border-color: #f1dada;
    color: #b34a4a;
}

.pl-action-danger:hover {
    background: #fff0f0;
}

.pl-empty {
    padding: 45px 20px !important;
    text-align: center;
    color: #89958d !important;
}

.pl-empty strong {
    display: block;
    color: #345541;
    font-size: 16px;
    margin-bottom: 7px;
}

/* Responsive */

@media (max-width: 850px) {

    .pl-stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media (max-width: 600px) {

    .pl-admin {
        padding-top: 20px;
    }

    .pl-container {
        width: calc(100% - 22px);
    }

    .pl-stats {
        gap: 10px;
    }

    .pl-stat {
        padding: 15px;
    }

    .pl-stat-number {
        font-size: 25px;
    }

    .pl-card {
        padding: 17px;
        border-radius: 15px;
    }

    .pl-form {
        grid-template-columns: 1fr;
    }

    .pl-wide {
        grid-column: auto;
    }

    .pl-search {
        width: 100%;
    }

    .pl-search input {
        width: 100%;
        min-width: 0;
    }

    .pl-heading {
        align-items: flex-start;
    }

}

</style>

<div class="pl-admin">

<div class="pl-container">

    <!-- PAGE HEADING -->

    <div class="pl-heading">

        <div>

            <span class="pl-eyebrow">PixiLeaf Administration</span>

            <h1>Product Management</h1>

            <p>Manage your plants, products, inventory and catalogue.</p>

        </div>

        <a class="pl-back" href="<?= e(url('admin/index.php')) ?>">
            ← Back to Dashboard
        </a>

    </div>

    <!-- STATISTICS -->

    <div class="pl-stats">

        <div class="pl-stat">

            <div class="pl-stat-icon">🌿</div>

            <div class="pl-stat-label">Total Products</div>

            <div class="pl-stat-number">
                <?= $totalProducts ?>
            </div>

            <div class="pl-stat-note">Products in your catalogue</div>

        </div>

        <div class="pl-stat">

            <div class="pl-stat-icon">✓</div>

            <div class="pl-stat-label">Active Products</div>

            <div class="pl-stat-number">
                <?= $activeProducts ?>
            </div>

            <div class="pl-stat-note">Currently active products</div>

        </div>

        <div class="pl-stat">

            <div class="pl-stat-icon">📦</div>

            <div class="pl-stat-label">Archived Products</div>

            <div class="pl-stat-number">
                <?= $archivedProducts ?>
            </div>

            <div class="pl-stat-note">Products moved to archive</div>

        </div>

        <div class="pl-stat">

            <div class="pl-stat-icon">★</div>

            <div class="pl-stat-label">Verified Products</div>

            <div class="pl-stat-number">
                <?= $verifiedProducts ?>
            </div>

            <div class="pl-stat-note">Approved for sale</div>

        </div>

    </div>

    <?php if ($error): ?>

        <div class="pl-alert" role="alert">
            ⚠ <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- CREATE / EDIT PRODUCT -->

    <section class="pl-card">

        <div class="pl-card-heading">

            <div>

                <h2>
                    <?= !empty($edit['id']) ? 'Edit Product' : 'Create New Product' ?>
                </h2>

                <p>
                    Add product details and manage your catalogue listing.
                </p>

            </div>

        </div>

        <form method="post" enctype="multipart/form-data" class="pl-form">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="save">

            <input
                type="hidden"
                name="id"
                value="<?= (int)($edit['id'] ?? 0) ?>"
            >

            <?php

            $vals = [
                'name' => 'Product Name',
                'sku' => 'SKU',
                'slug' => 'Product Slug',
                'botanical_name' => 'Botanical Name',
                'price' => 'Selling Price (INR)',
                'compare_at' => 'Compare-at Price (INR)',
                'stock' => 'Available Stock',
                'weight_grams' => 'Weight (grams)',
                'height_cm' => 'Plant Height',
                'pot_size' => 'Pot Size',
                'variant' => 'Variant',
                'care_sunlight' => 'Sunlight Guidance',
                'care_watering' => 'Watering Guidance'
            ];

            foreach ($vals as $key => $label):

                $value = isset($_POST[$key])
                    ? (string)$_POST[$key]
                    : match ($key) {

                        'price' => isset($edit['price_paise'])
                            ? paise_decimal((int)$edit['price_paise'])
                            : '',

                        'compare_at' => isset($edit['compare_at_paise'])
                            && $edit['compare_at_paise'] !== null
                                ? paise_decimal((int)$edit['compare_at_paise'])
                                : '',

                        default => $edit[$key] ?? ''
                    };

            ?>

                <div class="pl-field">

                    <label for="<?= e($key) ?>">
                        <?= e($label) ?>
                    </label>

                    <input
                        id="<?= e($key) ?>"
                        name="<?= e($key) ?>"
                        value="<?= e((string)$value) ?>"
                        <?= in_array($key, ['name','sku','price','stock'], true) ? 'required' : '' ?>
                        <?php if ($key === 'name'): ?>maxlength="180"<?php endif ?>
                        <?php if ($key === 'sku'): ?>maxlength="80"<?php endif ?>
                        <?php if ($key === 'slug'): ?>maxlength="200"<?php endif ?>
                        <?php if ($key === 'botanical_name'): ?>maxlength="180"<?php endif ?>
                        <?php if ($key === 'height_cm' || $key === 'pot_size'): ?>maxlength="80"<?php endif ?>
                        <?php if ($key === 'variant'): ?>maxlength="120"<?php endif ?>
                        <?php if ($key === 'care_sunlight' || $key === 'care_watering'): ?>maxlength="180"<?php endif ?>
                        <?php if ($key === 'price' || $key === 'compare_at'): ?>inputmode="decimal"<?php endif ?>
                        <?php if ($key === 'stock' || $key === 'weight_grams'): ?>type="number" min="0" step="1"<?php endif ?>
                    >

                    <?php if ($key === 'slug'): ?>
                        <span class="pl-hint">Example: mango-plant</span>
                    <?php endif ?>

                    <?php if ($key === 'sku'): ?>
                        <span class="pl-hint">Example: PL-MANGO-001</span>
                    <?php endif ?>

                </div>

            <?php endforeach; ?>

            <!-- CATEGORY -->

            <div class="pl-field">

                <label for="category_id">Product Category</label>

                <select id="category_id" name="category_id">

                    <option value="">Uncategorized</option>

                    <?php foreach ($categories as $cat): ?>

                        <option
                            value="<?= (int)$cat['id'] ?>"
                            <?= (int)($_POST['category_id'] ?? $edit['category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>
                        >
                            <?= e($cat['name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <!-- DESCRIPTION -->

            <div class="pl-field pl-wide">

                <label for="description">Product Description</label>

                <textarea
                    id="description"
                    name="description"
                    maxlength="60000"
                    rows="5"
                    placeholder="Describe the plant, its appearance and special features..."
                ><?= e($_POST['description'] ?? $edit['description'] ?? '') ?></textarea>

            </div>

            <!-- IMAGES -->

            <div class="pl-field">

                <label for="images">Product Images</label>

                <input
                    id="images"
                    name="images[]"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                >

                <span class="pl-hint">
                    JPEG, PNG or WebP. Maximum 5 MB per image and 5 images per product.
                </span>

            </div>

            <!-- IMAGE ALT -->

            <div class="pl-field">

                <label for="image_alt">Image Alt Text</label>

                <input
                    id="image_alt"
                    name="image_alt"
                    maxlength="220"
                    value="<?= e($_POST['image_alt'] ?? '') ?>"
                    placeholder="Example: Healthy mango plant"
                >

            </div>

            <!-- INVENTORY REASON -->

            <div class="pl-field">

                <label for="stock_reason">Inventory Adjustment Reason</label>

                <input
                    id="stock_reason"
                    name="stock_reason"
                    maxlength="220"
                    value="<?= e($_POST['stock_reason'] ?? 'Admin stock adjustment') ?>"
                    placeholder="Example: New stock received"
                >

                <span class="pl-hint">
                    Required whenever the stock quantity changes.
                </span>

            </div>

            <!-- CHECKBOXES -->

            <div class="pl-field pl-wide">

                <label>Product Settings</label>

                <div class="pl-checks">

                    <label class="pl-check">

                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            <?= isset($_POST['action'])
                                ? (isset($_POST['is_active']) ? 'checked' : '')
                                : (!isset($edit['is_active']) || (int)$edit['is_active'] === 1 ? 'checked' : '') ?>
                        >

                        Active and visible

                    </label>

                    <label class="pl-check">

                        <input
                            type="checkbox"
                            name="verified_for_sale"
                            value="1"
                            <?= isset($_POST['action'])
                                ? (isset($_POST['verified_for_sale']) ? 'checked' : '')
                                : (empty($edit['is_demo']) ? 'checked' : '') ?>
                        >

                        Verified and approved for sale

                    </label>

                    <label class="pl-check">

                        <input
                            type="checkbox"
                            name="is_featured"
                            value="1"
                            <?= isset($_POST['action'])
                                ? (isset($_POST['is_featured']) ? 'checked' : '')
                                : (!empty($edit['is_featured']) ? 'checked' : '') ?>
                        >

                        Feature on homepage

                    </label>

                    <label class="pl-check">

                        <input
                            type="checkbox"
                            name="primary_first"
                            value="1"
                            <?= isset($_POST['primary_first']) ? 'checked' : '' ?>
                        >

                        Make first uploaded image primary

                    </label>

                </div>

            </div>

            <!-- BUTTONS -->

            <div class="pl-field pl-wide">

                <div class="pl-form-actions">

                    <button type="submit" class="pl-submit">

                        <?= !empty($edit['id'])
                            ? '✓ Update Product'
                            : '+ Create Product' ?>

                    </button>

                    <?php if (!empty($edit['id'])): ?>

                        <a
                            class="pl-cancel"
                            href="<?= e(url('admin/products.php?status=all')) ?>"
                        >
                            Cancel Editing
                        </a>

                    <?php endif; ?>

                </div>

            </div>

        </form>

    </section>

    <!-- PRODUCT LIST -->

    <section class="pl-card">

        <div class="pl-card-heading">

            <div>

                <h2>Manage Products</h2>

                <p>View, search, edit, archive and restore your products.</p>

            </div>

        </div>

        <!-- FILTERS -->

        <div class="pl-toolbar">

            <div class="pl-tabs">

                <a
                    href="<?= e(url('admin/products.php?status=all')) ?>"
                    class="pl-tab <?= $status === 'all' ? 'active' : '' ?>"
                >
                    All Products
                </a>

                <a
                    href="<?= e(url('admin/products.php?status=active')) ?>"
                    class="pl-tab <?= $status === 'active' ? 'active' : '' ?>"
                >
                    Active
                </a>

                <a
                    href="<?= e(url('admin/products.php?status=archived')) ?>"
                    class="pl-tab <?= $status === 'archived' ? 'active' : '' ?>"
                >
                    Archived
                </a>

            </div>

            <form method="get" class="pl-search">

                <input
                    type="hidden"
                    name="status"
                    value="<?= e($status) ?>"
                >

                <input
                    type="search"
                    name="q"
                    value="<?= e($search) ?>"
                    placeholder="Search name or SKU..."
                >

                <button type="submit">Search</button>

            </form>

        </div>

        <!-- PRODUCT TABLE -->

        <div class="pl-table-wrap">

            <table class="pl-table">

                <thead>

                    <tr>

                        <th>Product</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (!$products): ?>

                        <tr>

                            <td colspan="6" class="pl-empty">

                                <strong>No products found</strong>

                                Try another search or select a different filter.

                            </td>

                        </tr>

                    <?php endif; ?>

                    <?php foreach ($products as $p): ?>

                        <tr>

                            <td>

                                <div class="pl-product-name">
                                    <?= e($p['name']) ?>
                                </div>

                                <div class="pl-product-sku">
                                    <?= e($p['sku']) ?>
                                </div>

                                <?php if (!empty($p['is_featured'])): ?>

                                    <span class="pl-badge pl-badge-featured">
                                        ★ Featured
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= e($p['category_name'] ?? 'Uncategorized') ?>
                            </td>

                            <td>
                                <?= e(money((int)$p['price_paise'])) ?>
                            </td>

                            <td>
                                <?= (int)$p['stock'] ?>
                            </td>

                            <td>

                                <?php if ($p['is_active']): ?>

                                    <span class="pl-badge pl-badge-active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="pl-badge pl-badge-archived">
                                        Archived
                                    </span>

                                <?php endif; ?>

                                <br><br>

                                <?php if ($p['is_demo']): ?>

                                    <span class="pl-badge pl-badge-demo">
                                        Not approved
                                    </span>

                                <?php else: ?>

                                    <span class="pl-badge pl-badge-verified">
                                        Verified
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="pl-actions">

                                    <a
                                        class="pl-action"
                                        href="<?= e(url('admin/products.php?edit=' . (int)$p['id'])) ?>"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        class="pl-action"
                                        href="<?= e(url('admin/variants.php?product_id=' . (int)$p['id'])) ?>"
                                    >
                                        Variants
                                    </a>

                                    <?php if ($p['is_active']): ?>

                                        <form
                                            method="post"
                                            data-confirm="Archive this product?"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="archive"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$p['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="pl-action pl-action-danger"
                                            >
                                                Archive
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <form
                                            method="post"
                                            data-confirm="Restore this archived product?"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="restore"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$p['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="pl-action"
                                            >
                                                ↻ Restore
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

</div>

<?php render_footer(); ?>