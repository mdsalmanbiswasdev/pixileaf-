(() => {
  const box = document.getElementById('consent-box');
  if (!box) return;
  const consentKey = 'pixileaf-consent-v1';
  const existing = localStorage.getItem(consentKey);
  if (!existing) box.hidden = false;
  const loadGoogle = (consent) => {
    if (consent.analytics === true) {
      const measurementId = document.documentElement.dataset.ga4;
      const adsId = document.documentElement.dataset.googleAds;
      if ((measurementId || adsId) && !window.gtag) {
        const script = document.createElement('script');
        script.async = true;
        script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(measurementId || adsId)}`;
        document.head.appendChild(script);
        window.dataLayer = window.dataLayer || [];
        window.gtag = function(){ window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        if (measurementId) window.gtag('config', measurementId);
        if (adsId) window.gtag('config', adsId);
      }
      const purchase = document.getElementById('purchase-data');
      if (purchase && window.gtag && !purchase.dataset.requested) {
        purchase.dataset.requested = 'true';
        const formData = new FormData();
        formData.append('_csrf', purchase.dataset.csrf);
        formData.append('order_id', purchase.dataset.orderId);
        fetch(purchase.dataset.endpoint, {method:'POST', body:formData, credentials:'same-origin'})
          .then((response) => response.ok ? response.json() : null)
          .then((event) => {
            if (!event || !event.transaction_id) return;
            if (measurementId) window.gtag('event', 'purchase', event);
            if (adsId && document.documentElement.dataset.conversionLabel) {
              window.gtag('event', 'conversion', {
                send_to: `${adsId}/${document.documentElement.dataset.conversionLabel}`,
                value: event.value, currency: 'INR', transaction_id: event.transaction_id
              });
            }
          })
          .catch(() => {});
      }
    }
    if (consent.ads === true) {
      const slots = document.querySelectorAll('.ad-slot');
      if (slots.length && !window.adsbygoogle) {
        const first = slots[0];
        const script = document.createElement('script');
        script.async = true;
        script.crossOrigin = 'anonymous';
        script.src = `https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=${encodeURIComponent(first.dataset.adClient)}`;
        document.head.appendChild(script);
      }
      slots.forEach(() => { (window.adsbygoogle = window.adsbygoogle || []).push({}); });
    }
  };
  if (existing) {
    try { loadGoogle(JSON.parse(existing)); } catch (_) { localStorage.removeItem(consentKey); }
  }
  box.querySelectorAll('[data-consent]').forEach((button) => {
    button.addEventListener('click', () => {
      const consent = button.dataset.consent === 'all' ? {analytics:true,ads:true} : {analytics:false,ads:false};
      localStorage.setItem(consentKey, JSON.stringify(consent));
      box.hidden = true;
      loadGoogle(consent);
    });
  });
})();
