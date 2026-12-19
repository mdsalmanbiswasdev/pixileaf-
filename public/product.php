<?php
require_once dirname(__DIR__) . '/app/config/bootstrap.php';
require_once APP_PATH . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review') {
    require_login();
    verify_csrf();

    $reviewProduct = (int)($_POST['product_id'] ?? 0);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    $body = trim((string)($_POST['body'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));

    if (!$rating || $body === '' || mb_strlen($body) > 3000 || mb_strlen($title) > 160) {
        flash('notice', 'Please enter a review and choose a rating from 1 to 5.');
    } else {
        db()->prepare('INSERT INTO reviews(product_id,user_id,rating,title,body) SELECT id,?,?,?,? FROM products WHERE id=? AND is_active=1')
            ->execute([current_user()['id'], $rating, $title ?: null, $body, $reviewProduct]);
        flash('success', 'Thanks! Your review will appear after moderation.');
    }

    redirect('products/' . rawurlencode((string)($_POST['slug'] ?? '')));
}

$stmt = db()->prepare('SELECT p.*,c.name category_name,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.slug=? AND p.is_active=1');
$stmt->execute([trim((string)($_GET['slug'] ?? ''))]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    render_header('Plant not found');
    echo '<div class="wrap page-intro"><h1>We couldn’t find that plant</h1><a href="' . e(url('shop.php')) . '">Back to shop</a></div>';
    render_footer();
    exit;
}

$images = db()->prepare('SELECT image_path,alt_text FROM product_images WHERE product_id=? ORDER BY is_primary DESC,sort_order,id');
$images->execute([$product['id']]);
$images = $images->fetchAll();

$hasRealImage = false;
foreach ($images as $image) {
    if (!str_ends_with($image['image_path'], '/plant-placeholder.svg')) {
        $hasRealImage = true;
        break;
    }
}

$variantsQuery = db()->prepare('SELECT * FROM product_variants WHERE product_id=? AND is_active=1 ORDER BY id');
$variantsQuery->execute([$product['id']]);
$variants = $variantsQuery->fetchAll();

$canSell = !(bool)$product['is_demo'] && (int)$product['stock'] > 0;

$reviewsQuery = db()->prepare('SELECT r.rating,r.title,r.body,u.name,r.created_at FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? AND r.is_approved=1 ORDER BY r.created_at DESC');
$reviewsQuery->execute([$product['id']]);
$reviews = $reviewsQuery->fetchAll();

$relatedQuery = db()->prepare('SELECT p.*,(SELECT image_path FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC,id LIMIT 1) image_path FROM products p WHERE p.category_id=? AND p.is_active=1 AND p.id<>? ORDER BY p.is_featured DESC,p.id DESC LIMIT 4');
$relatedQuery->execute([$product['category_id'], $product['id']]);
$related = $relatedQuery->fetchAll();

$reviewSummary = $reviews
    ? number_format(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) . ' from ' . count($reviews) . ' customer review(s)'
    : null;

render_header($product['name'], mb_substr(strip_tags($product['description'] ?? ''), 0, 155));
?>

<div class="wrap">
  <nav class="muted" aria-label="Breadcrumb"><a href="<?= e(url('index.php')) ?>">Home</a> / <a href="<?= e(url('shop.php')) ?>">Shop</a> / <?= e($product['name']) ?></nav>

  <section class="product-detail">
    <div class="product-gallery">
      <?php if (count($images) > 1): ?>
        <div class="thumbnail-list" aria-label="Product images">
          <?php foreach ($images as $image): ?>
            <button class="thumbnail-button" type="button" data-image="<?= e(product_image($image['image_path'])) ?>" aria-label="View <?= e($image['alt_text']) ?>">
              <img src="<?= e(product_image($image['image_path'])) ?>" alt="">
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <button class="image-zoom" type="button" aria-label="Zoom product image" data-zoom>
        <img class="product-main-image" src="<?= e(product_image($product['image_path'])) ?>" alt="<?= e($product['name']) ?> — <?= e($product['botanical_name'] ?? 'plant') ?>" id="product-image">
      </button>
    </div>

    <div>
      <?php if ($product['is_demo']): ?>
        <span class="badge">Demo product · verify before sale</span>
      <?php endif; ?>

      <h1><?= e($product['name']) ?></h1>
      <?php if ($product['botanical_name']): ?>
        <p><em><?= e($product['botanical_name']) ?></em></p>
      <?php endif; ?>

      <p class="price" id="product-price">
        <?= e(money((int)$product['price_paise'])) ?>
        <?php if ($product['compare_at_paise']): ?>
          <span class="old-price"><?= e(money((int)$product['compare_at_paise'])) ?></span>
        <?php endif; ?>
      </p>

      <?php if ($reviewSummary): ?>
        <p class="muted"><?= e($reviewSummary) ?></p>
      <?php endif; ?>

      <p><?= e($product['description']) ?></p>

      <p class="muted" id="stock-message"><?= $product['is_demo'] ? 'Demo product is not purchasable.' : ($variants ? 'Choose an option to check availability.' : ((int)$product['stock'] ? 'In stock' : 'Currently unavailable.')) ?></p>

      <ul class="care-list">
        <?php if ($product['height_cm']): ?><li>Plant height: <?= e($product['height_cm']) ?></li><?php endif; ?>
        <?php if ($product['pot_size']): ?><li>Pot size: <?= e($product['pot_size']) ?></li><?php endif; ?>
        <?php if ($product['care_sunlight']): ?><li>Sunlight: <?= e($product['care_sunlight']) ?></li><?php endif; ?>
        <?php if ($product['care_watering']): ?><li>Watering: <?= e($product['care_watering']) ?></li><?php endif; ?>
      </ul>

      <form method="post" action="<?= e(url('cart.php')) ?>" data-ajax-cart>
        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
        <?= csrf_field() ?>

        <?php if ($variants): ?>
          <div class="field">
            <label for="variant">Choose an option</label>
            <select id="variant" name="variant_id" required <?= $product['is_demo'] ? 'disabled' : '' ?>>
              <option value="">Select an option</option>
              <?php foreach ($variants as $variant): $variantPrice = $variant['price_paise'] === null ? (int)$product['price_paise'] : (int)$variant['price_paise']; ?>
                <option value="<?= (int)$variant['id'] ?>" data-price="<?= e(money($variantPrice)) ?>" data-stock="<?= (int)$variant['stock'] ?>" <?= (int)$variant['stock'] < 1 || $product['is_demo'] ? 'disabled' : '' ?>>
                  <?= e($variant['name']) ?> · <?= e(money($variantPrice)) ?><?= (int)$variant['stock'] < 1 ? ' — unavailable' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php else: ?>
          <input type="hidden" name="variant_id" value="0">
        <?php endif; ?>

        <div class="quantity-row">
          <label for="quantity">Quantity</label>
          <input id="quantity" type="number" name="quantity" value="1" min="1" max="<?= max(1, (int)$product['stock']) ?>" <?= !$canSell || $variants ? 'disabled' : '' ?>>
        </div>

        <button id="add-to-cart" name="action" value="add" type="submit" <?= !$canSell || $variants ? 'disabled' : '' ?>>Add to cart</button>

        <?php if (current_user()): ?>
          <button id="buy-now" name="action" value="buy-now" type="submit" <?= !$canSell || $variants ? 'disabled' : '' ?>>Buy now</button>
        <?php endif; ?>
      </form>

      <?php if (current_user()): ?>
        <form method="post" action="<?= e(url('wishlist.php')) ?>" style="margin-top:.7rem">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
          <button class="button-secondary" type="submit">♡ Save to wishlist</button>
        </form>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>">Sign in to save to wishlist</a>
      <?php endif; ?>

      <form class="panel" method="get" action="<?= e(url('track-order.php')) ?>">
        <label for="pin-check">Check delivery coverage (6-digit PIN)</label>
        <input id="pin-check" name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="e.g. 110001">
        <button class="button-small" type="submit">Check</button>
        <small>Serviceability is shown only after shipping zones are configured.</small>
      </form>
    </div>
  </section>

  <?php if ($related): ?>
    <section class="section">
      <div class="section-heading"><div><h2>More from <?= e($product['category_name'] ?? 'the nursery') ?></h2></div></div>
      <?php $products = $related; require APP_PATH . '/views/partials/product-grid.php'; ?>
    </section>
  <?php endif; ?>

  <section class="panel">
    <h2>Customer reviews</h2>

    <?php if ($reviews): ?>
      <?php foreach ($reviews as $review): ?>
        <article class="review">
          <p><strong><?= e($review['rating']) ?>/5 · <?= e($review['title'] ?? 'Review') ?></strong> <span class="muted">by <?= e($review['name']) ?></span></p>
          <p><?= nl2br(e($review['body'])) ?></p>
          <small><?= e($review['created_at']) ?></small>
        </article>
      <?php endforeach; ?>
    <?php else: ?>
      <p>No approved reviews yet.</p>
    <?php endif; ?>

    <?php if (current_user()): ?>
      <form method="post" class="panel">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="review">
        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
        <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">
        <h3>Write a review</h3>

        <div class="field">
          <label for="rating">Rating</label>
          <select name="rating" id="rating" required>
            <option value="">Choose rating</option>
            <?php for ($rating = 5; $rating >= 1; $rating--): ?>
              <option value="<?= $rating ?>"><?= $rating ?> / 5</option>
            <?php endfor; ?>
          </select>
        </div>

        <div class="field">
          <label for="review-title">Title (optional)</label>
          <input id="review-title" name="title" maxlength="160">
        </div>

        <div class="field">
          <label for="review-body">Review</label>
          <textarea id="review-body" name="body" maxlength="3000" required></textarea>
        </div>

        <button>Submit for moderation</button>
      </form>
    <?php else: ?>
      <p><a href="<?= e(url('login.php')) ?>">Sign in to leave a review</a></p>
    <?php endif; ?>
  </section>
</div>

<?php
$placementKey = 'product_below_details';
$currentPage = 'product';
require APP_PATH . '/views/partials/ad-slot.php';
?>

<dialog id="image-dialog">
  <button type="button" data-close-dialog>Close</button>
  <img alt="" id="zoomed-image">
</dialog>

<script>
document.querySelectorAll('[data-image]').forEach((button) => {
    button.addEventListener('click', () => {
        document.getElementById('product-image').src = button.dataset.image;
    });
});

const variantSelect = document.getElementById('variant');

if (variantSelect) {
    variantSelect.addEventListener('change', () => {
        const option = variantSelect.selectedOptions[0];
        const stock = Number(option.dataset.stock || 0);

        document.getElementById('product-price').textContent = option.dataset.price || 'Select an option';
        document.getElementById('stock-message').textContent = stock > 0 ? 'In stock' : 'Currently unavailable';

        const quantity = document.getElementById('quantity');
        quantity.max = Math.max(1, stock);
        quantity.disabled = stock < 1 || !option.value;

        document.getElementById('add-to-cart').disabled = stock < 1 || !option.value;

        const buyNow = document.getElementById('buy-now');
        if (buyNow) buyNow.disabled = stock < 1 || !option.value;
    });

    document.getElementById('add-to-cart').disabled = true;

    const buyNow = document.getElementById('buy-now');
    if (buyNow) buyNow.disabled = true;
}

const dialog = document.getElementById('image-dialog');

document.querySelector('[data-zoom]').addEventListener('click', () => {
    document.getElementById('zoomed-image').src = document.getElementById('product-image').src;
    dialog.showModal();
});

document.querySelector('[data-close-dialog]').addEventListener('click', () => {
    dialog.close();
});
</script>

<?php if (!(bool)$product['is_demo'] && $hasRealImage): ?>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $product['name'],
    'description' => strip_tags((string)$product['description']),
    'sku' => $product['sku'],
    'image' => array_map(static fn($image) => product_image($image['image_path']), $images),
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'INR',
        'price' => paise_decimal((int)$product['price_paise']),
        'availability' => (int)$product['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => product_url($product['slug'])
    ]
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>

<?php render_footer(); ?>