<?php
$notice = flash('notice');
$success = flash('success');
?>
<!doctype html>
<html lang="en-IN" data-ga4="<?= e(getenv('GOOGLE_TAG_ID') ?: '') ?>" data-google-ads="<?= e(getenv('GOOGLE_ADS_CONVERSION_ID') ?: '') ?>" data-conversion-label="<?= e(getenv('GOOGLE_ADS_CONVERSION_LABEL') ?: '') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#ffffff">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($description ?: 'Discover thoughtfully grown plants and gardening essentials at PixiLeaf.') ?>">
  <link rel="canonical" href="<?= e($canonicalUrl) ?>">
  <?php if (!$indexable): ?>
    <meta name="robots" content="noindex,nofollow">
  <?php endif ?>
  <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
  <script defer src="<?= e(asset('js/site.js')) ?>"></script>
</head>

<body>

<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">

  <div class="topline">
    A little more green, delivered with care
    <span aria-hidden="true">🌿</span>
  </div>

  <div class="header-inner wrap">

    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="PixiLeaf home">
      <img
        src="<?= e(asset('images/logo-placeholder.svg')) ?>"
        alt=""
        width="42"
        height="42"
      >
      <span>
        Pixi<span>Leaf</span>
        <small>GROW A LITTLE JOY</small>
      </span>
    </a>

    <form class="search-form"
          action="<?= e(url('search.php')) ?>"
          method="get"
          role="search">

      <label class="sr-only" for="site-search">
        Search plants and gardening
      </label>

      <input
        id="site-search"
        name="q"
        type="search"
        placeholder="Search plants, seeds, pots..."
        value="<?= e($_GET['q'] ?? '') ?>"
        autocomplete="off"
        aria-controls="search-suggestions"
        aria-expanded="false"
        data-suggest-url="<?= e(url('search-suggest.php')) ?>"
        data-product-prefix="<?= e(url('products/')) ?>"
      >

      <button type="submit" aria-label="Search">
        Search
      </button>

      <ul
        class="search-suggestions"
        id="search-suggestions"
        aria-label="Search suggestions"
        aria-live="polite"
        hidden
      ></ul>

    </form>

    <div class="header-actions">

      <a href="<?= e(url('wishlist.php')) ?>" aria-label="Wishlist">
        ♡ <span class="action-label">Wishlist</span>
      </a>

      <a href="<?= e(url('cart.php')) ?>" aria-label="Cart">
        ♧ <span class="action-label" data-cart-count>Cart (<?= cart_count() ?>)</span>
      </a>

      <a href="<?= e(url(current_user() ? 'account/index.php' : 'login.php')) ?>">
        <?= current_user() ? 'Account' : 'Sign in' ?>
      </a>

      <?php if (current_user() && in_array('admin', current_user()['roles'] ?? [], true)): ?>
        <a href="<?= e(url('admin/index.php')) ?>">Admin</a>
      <?php endif ?>

    </div>

  </div>

  <nav class="main-nav" aria-label="Main navigation">
    <div class="wrap nav-inner">

      <a href="<?= e(url('shop.php')) ?>">Shop all</a>
      <a href="<?= e(category_url('fruit-plants')) ?>">Fruit plants</a>
      <a href="<?= e(category_url('indoor-plants')) ?>">Indoor plants</a>
      <a href="<?= e(category_url('flowering-plants')) ?>">Flowering</a>
      <a href="<?= e(category_url('seeds')) ?>">Seeds &amp; more</a>
      <a href="<?= e(url('about.php')) ?>">Our story</a>

    </div>
  </nav>

</header>

<main id="main">

<?php if ($notice): ?>
  <div class="wrap alert" role="status">
    <?= e($notice) ?>
  </div>
<?php endif ?>

<?php if ($success): ?>
  <div class="wrap alert alert-success" role="status">
    <?= e($success) ?>
  </div>
<?php endif ?>