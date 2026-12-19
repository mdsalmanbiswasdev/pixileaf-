</main>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div><a class="footer-brand" href="<?= e(url('index.php')) ?>">PixiLeaf</a><p>Helping Indian homes grow greener, one plant at a time.</p></div>
    <div><h2>Explore</h2><a href="<?= e(url('shop.php')) ?>">Shop plants</a><a href="<?= e(url('blog/article.php')) ?>">Plant care journal</a><a href="<?= e(url('about.php')) ?>">About us</a><a href="<?= e(url('contact.php')) ?>">Contact</a></div>
    <div><h2>Need a hand?</h2><a href="<?= e(url('faq.php')) ?>">FAQs</a><a href="<?= e(url('shipping.php')) ?>">Shipping</a><a href="<?= e(url('returns.php')) ?>">Returns &amp; refunds</a></div>
    <div><h2>Stay in the know</h2><p>Care tips and seasonal inspiration, from our garden to yours.</p><a href="<?= e(url('privacy.php')) ?>">Privacy</a> · <a href="<?= e(url('terms.php')) ?>">Terms</a></div>
  </div>
  <div class="wrap footer-bottom">© <?= date('Y') ?> PixiLeaf · India <span>Prices shown in INR</span></div>
</footer>
<aside class="consent-box" id="consent-box" aria-label="Privacy preferences" hidden>
  <div><strong>Your privacy matters.</strong><p>Choose whether PixiLeaf may use analytics and advertising cookies. No personal or payment details are sent to analytics.</p></div>
  <div class="consent-actions"><button type="button" class="button-small" data-consent="all">Accept optional cookies</button><button type="button" class="button-secondary button-small" data-consent="necessary">Necessary only</button><a href="<?= e(url('privacy.php')) ?>">Privacy</a></div>
</aside>
<script src="<?= e(asset('js/consent.js')) ?>" defer></script>
</body>
</html>
