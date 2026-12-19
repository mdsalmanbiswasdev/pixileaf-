<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';

require_admin();

$pdo = db();
$productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);

$stmt = $pdo->prepare('SELECT id, name, sku FROM products WHERE id = ?');
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'archive') {
            $id = (int)($_POST['id'] ?? 0);

            $stmt = $pdo->prepare(
                'UPDATE product_variants
                 SET is_active = 0
                 WHERE id = ? AND product_id = ?'
            );
            $stmt->execute([$id, $productId]);

            audit_admin('archive', 'product_variant', (string)$id);

            redirect('admin/variants.php?product_id=' . $productId);
        }

        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
            $priceRaw = trim((string)($_POST['price'] ?? ''));

            $price = $priceRaw === '' ? null : price_to_paise($priceRaw);

            $stock = filter_var(
                $_POST['stock'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0, 'max_range' => 1000000]]
            );

            if (
                $name === '' ||
                mb_strlen($name) > 120 ||
                !preg_match('/^[A-Z0-9_-]{2,80}$/', $sku) ||
                ($priceRaw !== '' && $price === null) ||
                $stock === false
            ) {
                throw new RuntimeException(
                    'Please check the variant name, SKU, price and stock.'
                );
            }

            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'SELECT stock FROM product_variants
                     WHERE id = ? AND product_id = ?'
                );
                $stmt->execute([$id, $productId]);
                $old = $stmt->fetch();

                if (!$old) {
                    throw new RuntimeException('Variant not found.');
                }

                $pdo->prepare(
                    'UPDATE product_variants
                     SET sku = ?, name = ?, price_paise = ?,
                         stock = ?, is_active = ?
                     WHERE id = ? AND product_id = ?'
                )->execute([
                    $sku,
                    $name,
                    $price,
                    $stock,
                    isset($_POST['is_active']) ? 1 : 0,
                    $id,
                    $productId
                ]);

                $variantId = $id;
                $change = (int)$stock - (int)$old['stock'];
                $auditAction = 'update';

            } else {
                $pdo->prepare(
                    'INSERT INTO product_variants
                     (product_id, sku, name, price_paise, stock, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([
                    $productId,
                    $sku,
                    $name,
                    $price,
                    $stock,
                    isset($_POST['is_active']) ? 1 : 0
                ]);

                $variantId = (int)$pdo->lastInsertId();
                $change = (int)$stock;
                $auditAction = 'create';
            }

            if ($change !== 0) {
                $reason = trim((string)($_POST['reason'] ?? ''));

                $pdo->prepare(
                    'INSERT INTO inventory_movements
                     (product_id, variant_id, admin_user_id,
                      quantity_change, reason)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([
                    $productId,
                    $variantId,
                    current_user()['id'],
                    $change,
                    $reason ?: 'Variant stock adjustment'
                ]);
            }

            audit_admin(
                $auditAction,
                'product_variant',
                (string)$variantId
            );

            redirect('admin/variants.php?product_id=' . $productId);
        }

    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $error = 'This variant SKU already exists. Please use another SKU.';
        } else {
            throw $e;
        }

    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$stmt = $pdo->prepare(
    'SELECT * FROM product_variants
     WHERE product_id = ?
     ORDER BY id DESC'
);
$stmt->execute([$productId]);
$variants = $stmt->fetchAll();

render_header('Product variants', 'Manage product options and inventory.', false);
?>

<div class="wrap page-intro">
    <span class="eyebrow">Product management</span>
    <h1>Product variants</h1>

    <p>
        <?= e($product['name']) ?>
        <span class="muted"> · SKU: <?= e($product['sku']) ?></span>
    </p>

    <a href="<?= e(url('admin/products.php')) ?>">Back to products</a>
</div>

<div class="wrap section">

    <?php if ($error): ?>
        <div class="panel" role="alert">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <h2>Add a new variety</h2>

        <p class="muted">
            Create different sizes, types or varieties for this plant.
        </p>

        <form method="post">
            <?= csrf_field() ?>

            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <input type="hidden" name="action" value="save">

            <div class="field">
                <label for="new-name">Variety name</label>
                <input id="new-name" name="name" maxlength="120"
                       placeholder="Example: Grafted Mango Plant" required>
            </div>

            <div class="field">
                <label for="new-sku">Unique SKU</label>
                <input id="new-sku" name="sku" maxlength="80"
                       placeholder="Example: MANGO-GRAFT-01" required>
            </div>

            <div class="field">
                <label for="new-price">Price in INR (optional)</label>
                <input id="new-price" name="price" type="number"
                       min="0.01" step="0.01" placeholder="Leave blank for product price">
            </div>

            <div class="field">
                <label for="new-stock">Stock quantity</label>
                <input id="new-stock" name="stock" type="number"
                       min="0" max="1000000" value="0" required>
            </div>

            <div class="field">
                <label for="new-reason">Stock adjustment reason</label>
                <input id="new-reason" name="reason"
                       maxlength="220" placeholder="New stock">
            </div>

            <label>
                <input type="checkbox" name="is_active" value="1" checked>
                Active and available for selection
            </label>

            <p>
                <button type="submit">Add variety</button>
            </p>
        </form>
    </section>

    <section class="section">
        <h2>Existing varieties (<?= count($variants) ?>)</h2>

        <?php if (!$variants): ?>
            <div class="panel">
                <p>No varieties have been added yet.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($variants as $variant): ?>

            <article class="panel" style="margin-bottom:1rem">

                <div class="section-heading">
                    <div>
                        <h3><?= e($variant['name']) ?></h3>
                        <p class="muted">
                            SKU: <?= e($variant['sku']) ?>
                        </p>
                    </div>

                    <span class="badge">
                        <?= $variant['is_active'] ? 'Active' : 'Archived' ?>
                    </span>
                </div>

                <form method="post">
                    <?= csrf_field() ?>

                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                    <input type="hidden" name="id" value="<?= (int)$variant['id'] ?>">
                    <input type="hidden" name="action" value="save">

                    <div class="field">
                        <label>Variety name</label>
                        <input name="name" maxlength="120"
                               value="<?= e($variant['name']) ?>" required>
                    </div>

                    <div class="field">
                        <label>SKU</label>
                        <input name="sku" maxlength="80"
                               value="<?= e($variant['sku']) ?>" required>
                    </div>

                    <div class="field">
                        <label>Price in INR (optional)</label>
                        <input name="price" type="number" min="0.01"
                               step="0.01"
                               value="<?= $variant['price_paise'] !== null
                                   ? e(paise_decimal((int)$variant['price_paise']))
                                   : '' ?>">
                    </div>

                    <div class="field">
                        <label>Stock quantity</label>
                        <input name="stock" type="number"
                               min="0" max="1000000"
                               value="<?= (int)$variant['stock'] ?>" required>
                    </div>

                    <div class="field">
                        <label>Stock adjustment reason</label>
                        <input name="reason" maxlength="220"
                               placeholder="Stock adjustment">
                    </div>

                    <label>
                        <input type="checkbox" name="is_active" value="1"
                            <?= $variant['is_active'] ? 'checked' : '' ?>>
                        Active
                    </label>

                    <p>
                        <button type="submit">Save changes</button>
                    </p>
                </form>

                <?php if ($variant['is_active']): ?>
                    <form method="post"
                          onsubmit="return confirm('Archive this variety?')">
                        <?= csrf_field() ?>

                        <input type="hidden" name="product_id" value="<?= $productId ?>">
                        <input type="hidden" name="id" value="<?= (int)$variant['id'] ?>">
                        <input type="hidden" name="action" value="archive">

                        <button type="submit" class="button-secondary">
                            Archive variety
                        </button>
                    </form>
                <?php endif; ?>

            </article>

        <?php endforeach; ?>
    </section>

</div>

<?php render_footer(); ?>