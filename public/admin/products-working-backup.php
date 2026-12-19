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

    /*
    |--------------------------------------------------------------------------
    | Archive product
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | Restore archived product
    |--------------------------------------------------------------------------
    */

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

    /*
    |--------------------------------------------------------------------------
    | Save product
    |--------------------------------------------------------------------------
    */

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
        | Validate product fields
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

                /*
                |--------------------------------------------------------------------------
                | Validate image count
                |--------------------------------------------------------------------------
                */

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

                /*
                |--------------------------------------------------------------------------
                | Validate inventory reason
                |--------------------------------------------------------------------------
                */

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

                /*
                |--------------------------------------------------------------------------
                | Upload product images
                |--------------------------------------------------------------------------
                */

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

                /*
                |--------------------------------------------------------------------------
                | Audit and commit
                |--------------------------------------------------------------------------
                */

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

$where = '';

if ($status === 'active') {
    $where = 'WHERE p.is_active=1';
} elseif ($status === 'archived') {
    $where = 'WHERE p.is_active=0';
}

/*
|--------------------------------------------------------------------------
| Load products
|--------------------------------------------------------------------------
*/

$products = $pdo->query(
    'SELECT
        p.id,
        p.sku,
        p.name,
        p.price_paise,
        p.stock,
        p.is_active,
        p.is_demo,
        c.name category_name
     FROM products p
     LEFT JOIN categories c ON c.id=p.category_id
     ' . $where . '
     ORDER BY p.id DESC
     LIMIT 200'
)->fetchAll();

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

/*
|--------------------------------------------------------------------------
| Render page
|--------------------------------------------------------------------------
*/

render_header('Products admin', 'Manage PixiLeaf products.', false);

?>

<div class="wrap page-intro">

    <span class="eyebrow">Admin</span>

    <h1>Products</h1>

    <a href="<?= e(url('admin/index.php')) ?>">
        Back to dashboard
    </a>

</div>

<div class="wrap">

<?php if ($error): ?>

    <p class="alert" role="alert">
        <?= e($error) ?>
    </p>

<?php endif; ?>

<!-- =========================================================
     CREATE / EDIT PRODUCT
========================================================= -->

<section class="panel">

    <h2>
        <?= !empty($edit['id']) ? 'Edit product' : 'Create product' ?>
    </h2>

    <form method="post" enctype="multipart/form-data" class="form-grid">

        <?= csrf_field() ?>

        <input type="hidden" name="action" value="save">

        <input
            type="hidden"
            name="id"
            value="<?= (int)($edit['id'] ?? 0) ?>"
        >

        <?php

        $vals = [
            'name' => 'Name',
            'sku' => 'SKU',
            'slug' => 'Slug (lowercase with dashes)',
            'botanical_name' => 'Botanical name',
            'price' => 'Price in INR',
            'compare_at' => 'Compare-at price INR',
            'stock' => 'Stock',
            'weight_grams' => 'Weight in grams',
            'height_cm' => 'Height',
            'pot_size' => 'Pot size',
            'variant' => 'Variant',
            'care_sunlight' => 'Sunlight guidance',
            'care_watering' => 'Watering guidance'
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

        <div class="field">

            <label for="<?= e($key) ?>">
                <?= e($label) ?>
            </label>

            <input
                id="<?= e($key) ?>"
                name="<?= e($key) ?>"
                value="<?= e($value) ?>"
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

        </div>

        <?php endforeach; ?>

        <!-- Category -->

        <div class="field">

            <label for="category_id">Category</label>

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

        <!-- Description -->

        <div class="field field-wide">

            <label for="description">Description</label>

            <textarea
                id="description"
                name="description"
                rows="4"
                maxlength="60000"
            ><?= e($_POST['description'] ?? $edit['description'] ?? '') ?></textarea>

        </div>

        <!-- Images -->

        <div class="field">

            <label for="images">
                Product images (JPEG, PNG, WebP; maximum 5 MB each; maximum 5 images total)
            </label>

            <input
                id="images"
                name="images[]"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
            >

        </div>

        <!-- Image alt text -->

        <div class="field">

            <label for="image_alt">Image alt text</label>

            <input
                id="image_alt"
                name="image_alt"
                maxlength="220"
                value="<?= e($_POST['image_alt'] ?? '') ?>"
            >

        </div>

        <!-- Primary image -->

        <div class="field">

            <label>

                <input
                    type="checkbox"
                    name="primary_first"
                    value="1"
                    <?= isset($_POST['primary_first']) ? 'checked' : '' ?>
                >

                Make first uploaded image primary

            </label>

        </div>

        <!-- Inventory reason -->

        <div class="field">

            <label for="stock_reason">Inventory reason</label>

            <input
                id="stock_reason"
                name="stock_reason"
                maxlength="220"
                value="<?= e($_POST['stock_reason'] ?? 'Admin stock adjustment') ?>"
            >

        </div>

        <!-- Active status -->

        <div class="field">

            <label>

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

        </div>

        <!-- Product approval -->

        <div class="field">

            <label>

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

        </div>

        <!-- Featured -->

        <div class="field">

            <label>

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

        </div>

        <div class="field field-wide">

            <button type="submit">
                Save product
            </button>

        </div>

    </form>

</section>

<!-- =========================================================
     PRODUCT LIST AND FILTERS
========================================================= -->

<section class="panel">

    <h2>Product management</h2>

    <!-- Product filters -->

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin:15px 0;">

        <a
            href="<?= e(url('admin/products.php?status=all')) ?>"
            class="button-secondary button-small"
            <?= $status === 'all' ? 'aria-current="page"' : '' ?>
        >
            All Products
        </a>

        <a
            href="<?= e(url('admin/products.php?status=active')) ?>"
            class="button-secondary button-small"
            <?= $status === 'active' ? 'aria-current="page"' : '' ?>
        >
            Active Products
        </a>

        <a
            href="<?= e(url('admin/products.php?status=archived')) ?>"
            class="button-secondary button-small"
            <?= $status === 'archived' ? 'aria-current="page"' : '' ?>
        >
            Archived Products
        </a>

    </div>

    <div class="table-scroll">

        <table class="cart-table">

            <thead>

                <tr>
                    <th>SKU</th>
                    <th>Name</th>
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
                        <td colspan="7">
                            No products found in this category.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($products as $p): ?>

                    <tr>

                        <td>
                            <?= e($p['sku']) ?>
                        </td>

                        <td>
                            <?= e($p['name']) ?>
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

                            <?= $p['is_active'] ? 'Active' : 'Archived' ?>

                            <?= $p['is_demo']
                                ? ' · Demo/not purchasable'
                                : ' · Verified for sale' ?>

                        </td>

                        <td>

                            <a href="?edit=<?= (int)$p['id'] ?>">
                                Edit
                            </a>

                            ·

                            <a href="<?= e(url('admin/variants.php?product_id=' . (int)$p['id'])) ?>">
                                Variants
                            </a>

                            <?php if ($p['is_active']): ?>

                                <!-- Archive button -->

                                <form
                                    method="post"
                                    style="display:inline"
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
                                        class="button-secondary button-small"
                                    >
                                        Archive
                                    </button>

                                </form>

                            <?php else: ?>

                                <!-- Restore button -->

                                <form
                                    method="post"
                                    style="display:inline"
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
                                        class="button-secondary button-small"
                                    >
                                        Restore
                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</section>

</div>

<?php render_footer(); ?>