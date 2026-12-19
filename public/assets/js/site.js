document.addEventListener('DOMContentLoaded', () => {

  /* =========================================
     LIVE SEARCH SUGGESTIONS
  ========================================= */

  const search = document.getElementById('site-search');
  const suggestions = document.getElementById('search-suggestions');

  let searchTimer;
  let requestController;

  if (search && suggestions) {

    const closeSuggestions = () => {
      suggestions.hidden = true;
      suggestions.replaceChildren();
      search.setAttribute('aria-expanded', 'false');
    };

    search.addEventListener('input', () => {

      window.clearTimeout(searchTimer);

      if (requestController) requestController.abort();

      if (search.value.trim().length < 2) {
        closeSuggestions();
        return;
      }

      searchTimer = window.setTimeout(async () => {

        requestController = new AbortController();

        try {

          const response = await fetch(
            `${search.dataset.suggestUrl}?q=${encodeURIComponent(search.value.trim())}`,
            {
              signal: requestController.signal,
              headers: {'Accept': 'application/json'}
            }
          );

          if (!response.ok) {
            closeSuggestions();
            return;
          }

          const results = await response.json();

          suggestions.replaceChildren();

          results.forEach((result, index) => {

            const option = document.createElement('li');
            option.id = `search-option-${index}`;

            const link = document.createElement('a');

            link.href = `${search.dataset.productPrefix}${encodeURIComponent(result.slug)}`;
            link.textContent = result.name;

            option.appendChild(link);
            suggestions.appendChild(option);

          });

          suggestions.hidden = results.length === 0;

          search.setAttribute(
            'aria-expanded',
            String(results.length > 0)
          );

        } catch (error) {

          if (error.name !== 'AbortError') {
            closeSuggestions();
          }

        }

      }, 160);

    });

    search.addEventListener('keydown', (event) => {

      const links = [...suggestions.querySelectorAll('a')];

      if (event.key === 'Escape') closeSuggestions();

      if (event.key === 'ArrowDown' && links.length) {
        event.preventDefault();
        links[0].focus();
      }

    });

    suggestions.addEventListener('keydown', (event) => {

      if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;

      const links = [...suggestions.querySelectorAll('a')];
      const index = links.indexOf(document.activeElement);

      if (event.key === 'ArrowUp' && index === 0) {
        event.preventDefault();
        search.focus();
        return;
      }

      const next = event.key === 'ArrowDown'
        ? Math.min(index + 1, links.length - 1)
        : Math.max(index - 1, 0);

      event.preventDefault();

      if (links[next]) {
        links[next].focus();
      } else {
        search.focus();
      }

    });

    document.addEventListener('click', (event) => {

      if (!event.target.closest('.search-form')) {
        closeSuggestions();
      }

    });

  }


  /* =========================================
     CART QUANTITY AUTO UPDATE
  ========================================= */

  document.querySelectorAll('[data-quantity]').forEach((input) => {

    input.addEventListener('change', () => {

      const form = input.closest('form');

      if (form && form.dataset.autoSubmit === 'true') {
        form.requestSubmit();
      }

    });

  });


  /* =========================================
     CONFIRMATION DIALOGS
  ========================================= */

  document.querySelectorAll('[data-confirm]').forEach((form) => {

    form.addEventListener('submit', (event) => {

      if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
      }

    });

  });


  /* =========================================
     CART NOTIFICATION
  ========================================= */

  let toastTimer;

  const showCartToast = (message, success = true) => {

    let toast = document.getElementById('cart-toast');

    if (!toast) {

      toast = document.createElement('div');

      toast.id = 'cart-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');

      Object.assign(toast.style, {
        position: 'fixed',
        bottom: '24px',
        left: '50%',
        transform: 'translateX(-50%)',
        zIndex: '99999',
        padding: '14px 22px',
        borderRadius: '8px',
        background: '#233d32',
        color: '#ffffff',
        fontSize: '14px',
        fontWeight: '500',
        boxShadow: '0 8px 28px rgba(0,0,0,.18)',
        maxWidth: '90%',
        textAlign: 'center',
        opacity: '0',
        transition: 'opacity .2s ease'
      });

      document.body.appendChild(toast);

    }

    toast.textContent = message;

    toast.style.background = success ? '#233d32' : '#9f3030';

    toast.style.opacity = '1';

    window.clearTimeout(toastTimer);

    toastTimer = window.setTimeout(() => {
      toast.style.opacity = '0';
    }, 3000);

  };


  /* =========================================
     AJAX ADD TO CART
  ========================================= */

  document.querySelectorAll('form[data-ajax-cart]').forEach((form) => {

    form.addEventListener('submit', async (event) => {

      const submitter = event.submitter;

      // Buy Now must continue as a normal form submission.
      if (!submitter || submitter.value !== 'add') {
        return;
      }

      event.preventDefault();

      if (submitter.disabled || form.dataset.cartSubmitting === 'true') {
        return;
      }

      form.dataset.cartSubmitting = 'true';

      const originalText = submitter.textContent;

      submitter.disabled = true;
      submitter.textContent = 'Adding...';

      try {

        const formData = new FormData(form);

        formData.set('action', 'add');

        const response = await fetch(form.getAttribute('action'), {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
          }
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
          throw new Error(
            result.message || 'Unable to add this plant to your cart.'
          );
        }

        // Update cart count in the header.
        document.querySelectorAll('[data-cart-count]').forEach((element) => {

          const currentText = element.textContent.trim();

          if (/^Cart\s*\(/i.test(currentText)) {
            element.textContent = `Cart (${result.cartCount})`;
          } else {
            element.textContent = result.cartCount;
          }

        });

        showCartToast(
          result.message || 'Plant added to your cart successfully.',
          true
        );

      } catch (error) {

        showCartToast(
          error.message || 'Something went wrong. Please try again.',
          false
        );

      } finally {

        form.dataset.cartSubmitting = 'false';

        submitter.textContent = originalText;

        // Preserve the disabled state of unavailable products.
        if (submitter.id === 'add-to-cart') {

          const variantSelect = form.querySelector('#variant');

          if (variantSelect) {
            submitter.disabled = !variantSelect.value ||
              Number(variantSelect.selectedOptions[0]?.dataset.stock || 0) < 1;
          } else {
            submitter.disabled = false;
          }

        } else {
          submitter.disabled = false;
        }

      }

    });

  });

});