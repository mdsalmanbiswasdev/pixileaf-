<?php
require_once dirname(__DIR__,2).'/app/config/bootstrap.php';
require_once APP_PATH.'/config/database.php';
render_header('A gentler start to plant care','Simple habits to help you learn what your plant needs.');
?>
<article class="wrap page-intro">
  <span class="eyebrow">The plant care journal</span>
  <h1>A gentler start to plant care</h1>
  <p class="muted">A general beginner guide. Follow the specific care information for each plant and adapt to your local conditions.</p>
  <section class="panel"><h2>Start with light</h2><p>Notice how daylight moves through your room over the day. Place a new plant where its listed light needs are likely to be met, and watch how it responds before making frequent changes.</p>
  <h2>Check the soil before watering</h2><p>Plant watering needs vary with species, pot, season, humidity and drainage. Check the soil and use the product’s care guidance rather than following a fixed calendar.</p>
  <h2>Give it time</h2><p>New plants can take time to settle into a different environment. Avoid changing several conditions at once; make careful adjustments and observe.</p>
  <h2>Choose a pot with drainage</h2><p>Use a suitable pot and growing medium for the plant. Empty standing water when appropriate and follow plant-specific guidance.</p></section>
  <?php $placementKey='blog_article_bottom';$currentPage='blog';require APP_PATH.'/views/partials/ad-slot.php'; ?>
</article>
<?php render_footer(); ?>
