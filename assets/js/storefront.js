/**
 * storefront.js — interactivity for Track A pages (Home, Cookies, Cookie Details, My Orders).
 * Everything here changes the page through the HTML DOM without reloading it.
 * Library: anime.js (animations). If anime.js fails to load, the site still works without animation.
 */
(function () {
  'use strict';

  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const canAnimate = () => typeof window.anime === 'function' && !reduceMotion;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
  const rm = (n) => 'RM' + Number(n).toFixed(2);

  /* ---------- 1. Slide-out sidebar ----------
   * Opening/closing the sidebar is handled by the team's includes/footer.php script.
   */

  /* ---------- 2. Toast pop-up ---------- */
  const toast = $('#toast');
  let toastTimer;
  function showToast(message, isError = false) {
    toast.textContent = message;
    toast.classList.toggle('is-error', isError);
    toast.hidden = false;
    if (canAnimate()) anime({ targets: toast, translateY: [24, 0], opacity: [0, 1], duration: 350, easing: 'easeOutBack' });
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 2600);
  }

  /* ---------- 3. Add to cart (fetch, no reload) ---------- */
  // The shared header only prints the badge when the cart is not empty, so create it if needed.
  let badge = $('.topbar-actions .cart-badge');
  if (!badge) {
    const cartLink = $('.topbar-actions a[href$="cart.php"]');
    badge = document.createElement('span');
    badge.className = 'cart-badge';
    badge.hidden = true;
    cartLink?.appendChild(badge);
  }
  async function addToCart(button) {
    const qty = parseInt(button.dataset.qty || '1', 10);
    const body = new FormData();
    body.append('cookie_id', button.dataset.cookieId);
    body.append('qty', String(qty));
    body.append('csrf_token', csrf);

    button.disabled = true;
    const original = button.innerHTML;
    button.textContent = 'Adding…';
    try {
      const res = await fetch('api/cart-add.php', { method: 'POST', body, credentials: 'same-origin' });
      const data = await res.json();
      badge.textContent = data.count;
      badge.hidden = data.count === 0;
      showToast(data.message, !data.ok);
      if (data.ok && canAnimate()) anime({ targets: badge, scale: [1.6, 1], duration: 500, easing: 'easeOutElastic(1, .5)' });
    } catch (err) {
      showToast('Could not reach the server. Please try again.', true);
    } finally {
      button.disabled = false;
      button.innerHTML = original;
    }
  }
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.add-to-cart');
    if (btn && !btn.disabled) addToCart(btn);
  });

  /* ---------- 4. Quantity stepper + live total (Cookie Details) ---------- */
  const detailBtn = $('#detail-add');
  if (detailBtn) {
    const out = $('#qty-value');
    const total = $('#detail-total');
    const price = parseFloat(detailBtn.dataset.price);
    const max = parseInt(detailBtn.dataset.max, 10);
    const setQty = (q) => {
      q = Math.min(Math.max(q, 1), max);
      out.textContent = q;
      detailBtn.dataset.qty = q;
      total.textContent = rm(q * price);
      $('#qty-minus').disabled = q <= 1;
      $('#qty-plus').disabled = q >= max;
    };
    $('#qty-minus').addEventListener('click', () => setQty(parseInt(detailBtn.dataset.qty, 10) - 1));
    $('#qty-plus').addEventListener('click', () => setQty(parseInt(detailBtn.dataset.qty, 10) + 1));
    setQty(1);
  }

  /* ---------- 5. Live search + category filter (Cookies menu) ---------- */
  const search = $('#cookie-search');
  const grid = $('#cookie-grid');
  if (search && grid) {
    const cards = $$('.cookie-card', grid);
    const chips = $$('#category-chips .chip');
    const count = $('#result-count');
    const empty = $('#no-results');
    let category = $('#category-chips .chip.is-active')?.dataset.category || 'All';

    function applyFilter() {
      // Lower-case and strip anything that is not a letter/number/space before matching.
      const term = search.value.toLowerCase().replace(/[^a-z0-9 ]/g, '').trim();
      const shown = [];
      cards.forEach((card) => {
        const match = (category === 'All' || card.dataset.category === category) &&
                      (term === '' || card.dataset.name.includes(term));
        card.hidden = !match;
        if (match) shown.push(card);
      });
      count.textContent = shown.length + (shown.length === 1 ? ' flavour' : ' flavours') +
                          (category !== 'All' ? ' in ' + category : '');
      empty.hidden = shown.length > 0;
      if (canAnimate() && shown.length) {
        anime({ targets: shown, opacity: [0, 1], translateY: [12, 0], delay: anime.stagger(50), duration: 350, easing: 'easeOutQuad' });
      }
      // Keep the chosen category in the address bar (shareable link) without reloading.
      const url = new URL(window.location);
      if (category === 'All') url.searchParams.delete('category'); else url.searchParams.set('category', category);
      history.replaceState(null, '', url);
    }

    search.addEventListener('input', applyFilter);
    chips.forEach((chip) => chip.addEventListener('click', () => {
      category = chip.dataset.category;
      chips.forEach((c) => { c.classList.toggle('is-active', c === chip); c.setAttribute('aria-pressed', c === chip); });
      applyFilter();
    }));
    $('#clear-search')?.addEventListener('click', () => {
      search.value = '';
      chips[0].click();
      search.focus();
    });
    if (category !== 'All') applyFilter();
  }

  /* ---------- 6. Promotions carousel (Home) ---------- */
  const carousel = $('#promo-carousel');
  if (carousel) {
    const slides = $$('.slide', carousel);
    const dots = $$('.dot', carousel);
    let current = 0;
    let timer;

    function show(index, dir = 1) {
      index = (index + slides.length) % slides.length;
      if (index === current) return;
      slides[current].hidden = true;
      slides[index].hidden = false;
      dots.forEach((d, i) => { d.classList.toggle('is-active', i === index); d.setAttribute('aria-selected', i === index); });
      if (canAnimate()) anime({ targets: slides[index], translateX: [40 * dir, 0], opacity: [0, 1], duration: 450, easing: 'easeOutCubic' });
      current = index;
    }
    const start = () => { if (slides.length > 1) timer = setInterval(() => show(current + 1), 5000); };
    const stop = () => clearInterval(timer);

    $$('.carousel-btn', carousel).forEach((b) => b.addEventListener('click', () => {
      stop(); show(current + parseInt(b.dataset.dir, 10), parseInt(b.dataset.dir, 10)); start();
    }));
    dots.forEach((d) => d.addEventListener('click', () => { stop(); show(parseInt(d.dataset.slide, 10)); start(); }));
    carousel.addEventListener('mouseenter', stop);
    carousel.addEventListener('mouseleave', start);
    start();
  }

  /* ---------- 7. Countdown to the next baking session (Home) ---------- */
  const countdown = $('#countdown');
  if (countdown) {
    const startAt = new Date(countdown.dataset.start);
    const tick = () => {
      const ms = startAt - new Date();
      if (ms <= 0) { countdown.textContent = 'Baking in progress right now!'; return; }
      const d = Math.floor(ms / 86400000);
      const h = Math.floor((ms % 86400000) / 3600000);
      const m = Math.floor((ms % 3600000) / 60000);
      countdown.textContent = `Starts in ${d}d ${h}h ${m}m`;
    };
    tick();
    setInterval(tick, 30000);
  }

    /* ---------- 8. Live order tracking (My Orders — supports multiple active orders) ---------- */
  $$('[data-track-card]').forEach((track) => {
    const steps = $$('[data-progress] .step', track);
    const payBadge = $('[data-pay-badge]', track);
    const note = $('[data-status-note] span', track);
    const ago = $('[data-updated-ago]', track);
    let lastUpdate = Date.now();
    let lastStage = steps.findIndex((s) => s.classList.contains('is-current'));

    function render(stage) {
      steps.forEach((s, i) => {
        s.classList.toggle('is-done', i < stage);
        s.classList.toggle('is-current', i === stage);
        if (i === stage) s.setAttribute('aria-current', 'step'); else s.removeAttribute('aria-current');
      });
      if (stage !== lastStage && canAnimate() && steps[stage]) {
        anime({ targets: steps[stage].querySelector('.step-dot'), scale: [0.6, 1], duration: 700, easing: 'easeOutElastic(1, .6)' });
        showToast('Your order is now: ' + steps[stage].textContent.trim());
      }
      lastStage = stage;
    }

    async function refresh() {
      try {
        const res = await fetch('api/order-status.php?order_id=' + encodeURIComponent(track.dataset.orderId), { credentials: 'same-origin' });
        const data = await res.json();
        if (!data.ok) return;
        if (data.stage < 0) {
          track.classList.add('is-cancelled');
        } else {
          render(data.stage);
        }
        if (note) note.textContent = data.message;
        if (payBadge) {
          payBadge.textContent = data.payment;
          payBadge.className = 'badge ' + data.payment_class;
        }
        lastUpdate = Date.now();
      } catch (err) { /* keep showing the last known status */ }
    }

    setInterval(refresh, 60000);
    setInterval(() => {
      const s = Math.round((Date.now() - lastUpdate) / 1000);
      if (ago) ago.textContent = s < 5 ? 'Updated just now' : `Updated ${s} s ago`;
    }, 1000);
  });

  /* ---------- 10. Best-sellers cookie wheel (Home) ----------
   * Data comes from the database as JSON (#bw-data). The ring turns so the chosen cookie sits
   * under the pointer, the big cookie spins onto the plate and the band takes that cookie's colours.
   * All text is inserted with textContent (never as HTML), so database text cannot run as code (XSS).
   */
  const bwBand = $('#bw-band');
  if (bwBand) {
    const items = JSON.parse($('#bw-data').textContent);
    const orbit = $('#bw-orbit');
    const plateImg = $('#bw-cookie');
    const tabsBox = $('#bw-tabs');
    const addBtn = $('#bw-add');
    const step = 360 / items.length;
    let current = 0;
    let spin = 0;
    let firstRun = true;

    // Build the orbiting cookies and the tabs (picture + colour dot + name) with DOM methods.
    const moons = items.map((c, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'bw-moon' + (c.stock ? '' : ' is-out');
      b.setAttribute('aria-label', 'Show ' + c.name);
      const img = document.createElement('img');
      img.src = c.img; img.alt = '';
      b.appendChild(img);
      b.addEventListener('click', () => show(i));
      orbit.appendChild(b);
      return b;
    });
    const tabs = items.map((c, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'bw-tab';
      b.setAttribute('role', 'tab');
      const img = document.createElement('img');
      img.src = c.img; img.alt = '';
      const dot = document.createElement('span');
      dot.className = 'bw-swatch'; dot.style.background = c.bg;
      b.append(img, dot, document.createTextNode(c.name));
      b.addEventListener('click', () => show(i));
      tabsBox.appendChild(b);
      return b;
    });

    // Place each cookie on the ring and keep it upright while the ring turns.
    function placeMoons() {
      moons.forEach((m, i) => {
        const a = i * step;
        m.style.transform = `rotate(${a}deg) translateY(-190%) rotate(${-a - spin}deg)`;
      });
      orbit.style.transform = `rotate(${spin}deg)`;
    }

    function show(i, dir = 0) {
      i = (i + items.length) % items.length;
      const c = items[i];

      // Turn the short way round (or in the arrow's direction).
      let delta = -i * step - spin;
      delta = ((delta % 360) + 540) % 360 - 180;
      if (dir === 1 && delta > 0) delta -= 360;
      if (dir === -1 && delta < 0) delta += 360;
      const from = spin;
      current = i;

      // Theme colours for the whole band.
      bwBand.style.setProperty('--bg', c.bg);
      bwBand.style.setProperty('--deep', c.deep);
      bwBand.style.setProperty('--ink', c.ink);
      bwBand.style.setProperty('--soft', c.dark ? 'rgba(255,255,255,.14)' : 'rgba(255,255,255,.55)');

      // Text (textContent = safe).
      $('#bw-rank').textContent = `#${i + 1} best-seller · ${c.sold} sold so far`;
      $('#bw-tag').textContent = c.tag;
      $('#bw-name').textContent = c.name;
      $('#bw-desc').textContent = c.desc;
      $('#bw-price').textContent = c.price;
      const chips = $('#bw-chips');
      chips.replaceChildren(...c.ing.map((t) => { const li = document.createElement('li'); li.textContent = t; return li; }));
      $('#bw-details').href = 'cookie-details.php?id=' + encodeURIComponent(c.id);
      $('#bw-out').hidden = c.stock;

      // The Add to Cart button reuses the shared handler (section 3) through its data attributes.
      addBtn.dataset.cookieId = c.id;
      addBtn.dataset.name = c.name;
      addBtn.disabled = !c.stock;
      addBtn.textContent = c.stock ? 'Add to Cart' : 'Out of Stock';

      moons.forEach((m, k) => m.classList.toggle('is-active', k === i));
      tabs.forEach((t, k) => t.setAttribute('aria-selected', k === i ? 'true' : 'false'));
      if (!firstRun) tabs[i].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: canAnimate() ? 'smooth' : 'auto' });

      if (canAnimate() && !firstRun) {
        const turn = { v: from };
        anime.remove(turn);
        anime({ targets: turn, v: from + delta, duration: 800, easing: 'easeOutCubic',
                update: () => { spin = turn.v; placeMoons(); } });
        anime.remove(plateImg);
        plateImg.src = c.img;
        plateImg.alt = c.name + ' cookie';
        anime({ targets: plateImg, rotate: [dir === -1 ? 220 : -220, 0], scale: [0.4, 1], opacity: [0, 1], duration: 900, easing: 'easeOutBack' });
        anime({ targets: '#bw-info > *', opacity: [0, 1], translateY: [14, 0], delay: anime.stagger(50), duration: 450, easing: 'easeOutQuad' });
      } else {
        spin = from + delta;
        placeMoons();
        plateImg.src = c.img;
        plateImg.alt = c.name + ' cookie';
      }
      firstRun = false;
    }

    $('#bw-next').addEventListener('click', () => show(current + 1, 1));
    $('#bw-prev').addEventListener('click', () => show(current - 1, -1));

    // Arrow keys (only when not typing in a form field).
    document.addEventListener('keydown', (e) => {
      if (e.target.closest('input, textarea, select')) return;
      if (e.key === 'ArrowRight') show(current + 1, 1);
      if (e.key === 'ArrowLeft') show(current - 1, -1);
    });

    // Swipe on the plate (phones).
    let x0 = null;
    const stage = $('#bw-stage');
    stage.addEventListener('pointerdown', (e) => { x0 = e.clientX; });
    stage.addEventListener('pointerup', (e) => {
      if (x0 !== null && Math.abs(e.clientX - x0) > 40) {
        const d = e.clientX < x0 ? 1 : -1;
        show(current + d, d);
      }
      x0 = null;
    });

    show(0);
  }

  /* ---------- 9. Entrance animation for cards ---------- */
  if (canAnimate()) {
    anime({ targets: '.cookie-card, .how-card, .history-card', opacity: [0, 1], translateY: [16, 0],
            delay: anime.stagger(60), duration: 500, easing: 'easeOutQuad' });
    anime({ targets: '.hero-cookie', rotate: [-8, 0], scale: [0.85, 1], opacity: [0, 1], delay: anime.stagger(120), duration: 900, easing: 'easeOutBack' });
  }
})();
