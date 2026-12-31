(() => {
  const key = 'lhorloger_cart_v1';
  const read = () => {
    try { return JSON.parse(localStorage.getItem(key) || '[]'); }
    catch { return []; }
  };
  const update = () => document.querySelectorAll('[data-cart-count]').forEach((element) => {
    element.textContent = read().reduce((count, line) => count + Number(line.quantity || 0), 0);
  });
  const write = (lines) => { localStorage.setItem(key, JSON.stringify(lines)); update(); };

  window.LHorlogerCart = {
    read,
    write,
    add: (line) => {
      const lines = read();
      const existing = lines.find((item) => item.slug === line.slug && item.variant === line.variant);
      if (existing) existing.quantity += Number(line.quantity || 1);
      else lines.push({ ...line, quantity: Number(line.quantity || 1) });
      write(lines);
    },
    remove: (index) => { const lines = read(); lines.splice(index, 1); write(lines); },
  };

  const setGalleryMain = (source, alt = '') => {
    const main = document.querySelector('[data-gallery-main]');
    if (!main || !source) return;
    main.src = source;
    main.alt = alt;
  };

  const bindGalleryThumb = (button) => button.addEventListener('click', () => {
    setGalleryMain(button.dataset.galleryThumb, button.dataset.galleryAlt);
  });

  const setGallery = (sources, previews, alt = '') => {
    const gallery = document.querySelector('[data-gallery-thumbs]');
    const uniqueSources = [...new Set(sources.filter((source) => typeof source === 'string' && source))];
    if (!uniqueSources.length) return;

    setGalleryMain(uniqueSources[0], alt);
    if (!gallery) return;

    const fragment = document.createDocumentFragment();
    uniqueSources.forEach((source, index) => {
      const button = document.createElement('button');
      const image = document.createElement('img');
      button.type = 'button';
      button.dataset.galleryThumb = source;
      button.dataset.galleryAlt = `${alt}, vue ${index + 1}`;
      button.setAttribute('aria-label', `Afficher la vue ${index + 1}`);
      image.alt = '';
      image.loading = 'lazy';
      image.decoding = 'async';
      image.fetchPriority = 'low';
      image.src = previews[index] || source;
      button.append(image);
      bindGalleryThumb(button);
      fragment.append(button);
    });
    gallery.replaceChildren(fragment);
    gallery.scrollTop = 0;
  };

  update();
  document.querySelectorAll('[data-gallery-thumb]').forEach(bindGalleryThumb);
  const variantInputs = [...document.querySelectorAll('[data-variant-image]')];
  // The initial gallery is already rendered by PHP, even for a direct colour link.
  let displayedVariant = variantInputs.find(input => input.defaultChecked);
  const applyVariant = (input, updateUrl = false) => {
    if (!input) return;
    input.checked = true;
    if (input === displayedVariant && !updateUrl) return;
    displayedVariant = input;
    const details = JSON.parse(input.dataset.details);
    document.querySelectorAll('[data-detail]').forEach(el => el.textContent = details[el.dataset.detail]);
    document.querySelectorAll('[data-spec]').forEach(el => el.textContent = details.specs[el.dataset.spec]);
    document.querySelector('[data-selected-variant-label]').textContent = input.value;
    setGallery(JSON.parse(input.dataset.variantGallery), JSON.parse(input.dataset.variantPreviews || '[]'), input.dataset.variantAlt);
    if (updateUrl) {
      const url = new URL(location.href);
      url.searchParams.set('variant', input.value);
      history.replaceState(history.state, '', url);
    }
  };
  if (variantInputs.length) {
    const restore = (event) => {
      const url = new URL(location.href);
      let name = url.searchParams.get('variant');
      try {
        const key = 'checkout-colour:' + url.searchParams.get('watch');
        const edited = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
        if (edited && (event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'back_forward')) {
          name = edited;
        }
      } catch { /* Storage is optional. */ }
      const input = variantInputs.find(item => item.value === name) || variantInputs[0];
      applyVariant(input, input.value === name && name !== url.searchParams.get('variant'));
      const rail = input.closest('.colour-options');
      rail.scrollLeft = input.parentElement.offsetLeft - rail.offsetLeft;
    };
    variantInputs.forEach(input => input.addEventListener('change', () => applyVariant(input, true)));
    window.addEventListener('pageshow', restore);
    const reminder = document.querySelector('.buy-reminder');
    const button = document.querySelector('.buy-primary');
    const updateReminder = () => { reminder.hidden = button.getBoundingClientRect().bottom > 0; };
    window.addEventListener('scroll', updateReminder, {passive:true});
    window.addEventListener('resize', updateReminder);
    window.addEventListener('pageshow', updateReminder);
  }

  document.querySelectorAll('.delivery-item select').forEach(select => {
    const sync = () => {
      const item = select.closest('.delivery-item');
      item.querySelector('img').src = select.selectedOptions[0].dataset.image;
      item.querySelector('[data-summary-colour]').textContent = select.value;
    };
    select.addEventListener('change', () => {
      sync();
      const product = new URL(location.href).searchParams.get('product');
      if (product) {
        try { sessionStorage.setItem('checkout-colour:' + product, select.value); } catch {}
      }
    });
    window.addEventListener('pageshow', sync);
  });
  const form = document.querySelector('[data-store-form]');
  if (form) {
    const phone = form.elements.phone;
    const error = document.getElementById('phone-error');
    const validate = (show = false) => {
      const number = phone.value.replace(/[\s.()-]/g, '');
      const valid = /^(?:(?:\+|00)?223)?[0-9]{8}$/.test(number);
      const message = valid ? '' : 'Vérifiez les 8 chiffres de votre numéro.';
      phone.setCustomValidity(message);
      error.textContent = show || valid ? message : error.textContent;
      phone.setAttribute('aria-invalid', String(!valid && !!error.textContent));
    };
    phone.addEventListener('input', () => validate());
    phone.addEventListener('blur', () => validate(true));
    phone.addEventListener('invalid', () => validate(true));
    form.addEventListener('submit', event => {
      validate(true);
      if (!phone.validity.valid) { event.preventDefault(); phone.focus(); return; }
      if (submit.disabled) { event.preventDefault(); return; }
      submit.disabled = true;
      submit.textContent = 'Envoi en cours…';
    });
    const submit = form.querySelector('button[type=submit]');
    const label = submit.textContent;
    window.addEventListener('pageshow', () => { submit.disabled = false; submit.textContent = label; validate(); });
  }
})();
