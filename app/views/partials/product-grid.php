<div class="product-grid product-grid-minimal">

<?php foreach ($products as $productIndex => $product): ?>

    <?php
    if (isset($adAfterIndex) && $productIndex === $adAfterIndex) {
        $placementKey = 'shop_between_products';
        $currentPage = 'shop';
        require APP_PATH . '/views/partials/ad-slot.php';
    }

    $pricePaise = (int)$product['price_paise'];
    $mrpPaise = max(
        $pricePaise,
        (int)($product['compare_at_paise'] ?? $pricePaise)
    );

    $discount = $mrpPaise > 0
        ? (int)round((($mrpPaise - $pricePaise) / $mrpPaise) * 100)
        : 0;
    ?>

    <article class="product-card product-card-minimal">

        <a class="product-image-link"
           href="<?= e(product_url($product['slug'])) ?>">

            <img
                src="<?= e(product_image($product['image_path'] ?? null)) ?>"
                alt="<?= e($product['name']) ?>"
                loading="lazy"
            >

            <?php if ($discount > 0): ?>
                <span class="product-discount">
                    <?= $discount ?>% OFF
                </span>
            <?php endif; ?>

        </a>

        <div class="product-card-body">

            <h3 class="product-title-minimal">
                <a href="<?= e(product_url($product['slug'])) ?>">
                    <?= e($product['name']) ?>
                </a>
            </h3>

            <?php if (!empty($product['botanical_name'])): ?>
                <p class="product-botanical">
                    <?= e($product['botanical_name']) ?>
                </p>
            <?php endif; ?>

            <div class="product-pricing-minimal">

                <div class="product-price-line">
                    <span class="price-label">MRP</span>
                    <span class="product-mrp">
                        <?= e(money($mrpPaise)) ?>
                    </span>
                </div>

                <div class="product-price-line">
                    <span class="price-label">Price</span>
                    <span class="product-selling-price">
                        <?= e(money($pricePaise)) ?>
                    </span>
                </div>

                <div class="product-price-line">
                    <span class="price-label">Discount</span>
                    <span class="product-saving">
                        <?= $discount ?>%
                    </span>
                </div>

            </div>

        </div>

    </article>

<?php endforeach; ?>

</div>
