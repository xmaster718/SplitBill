// Конфетти, когда все долги в группе закрыты (body[data-confetti])
(function () {
  if (!document.body.dataset.confetti) return;
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const c = document.createElement('canvas');
  c.id = 'confetti';
  document.body.appendChild(c);
  const ctx = c.getContext('2d');
  const resize = () => { c.width = innerWidth; c.height = innerHeight; };
  resize(); addEventListener('resize', resize);
  const colors = ['#8f7df0', '#f2a58a', '#7fd1ae', '#ffd36b', '#8cc6f2', '#f5a3c7'];
  const bits = Array.from({ length: 140 }, () => ({
    x: Math.random() * c.width, y: -20 - Math.random() * c.height * 0.5,
    w: 6 + Math.random() * 8, h: 8 + Math.random() * 10,
    vx: -1.5 + Math.random() * 3, vy: 2 + Math.random() * 4,
    rot: Math.random() * 6, vr: -0.2 + Math.random() * 0.4,
    color: colors[Math.floor(Math.random() * colors.length)]
  }));
  const start = performance.now();
  (function frame(t) {
    ctx.clearRect(0, 0, c.width, c.height);
    bits.forEach(b => {
      b.x += b.vx; b.y += b.vy; b.rot += b.vr;
      ctx.save(); ctx.translate(b.x, b.y); ctx.rotate(b.rot);
      ctx.fillStyle = b.color; ctx.fillRect(-b.w / 2, -b.h / 2, b.w, b.h); ctx.restore();
    });
    if (t - start < 3500) requestAnimationFrame(frame); else c.remove();
  })(start);
})();

// Smoothly rearrange dashboard group cards when a layout preset is selected.
(function () {
  const grid = document.querySelector('.group-layout');
  const choices = [...document.querySelectorAll('[data-layout-choice]')];
  if (!grid || !choices.length) return;

  const setLayout = value => {
    const update = () => {
      grid.dataset.layout = value;
      choices.forEach(button => {
        const active = button.dataset.layoutChoice === value;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
      });
      try { localStorage.setItem('splitbill-group-layout', value); } catch (_) { /* Storage may be disabled. */ }
    };
    const cards = [...grid.querySelectorAll('.card')];
    const animate = !matchMedia('(prefers-reduced-motion: reduce)').matches &&
      cards.every(card => typeof card.animate === 'function');
    if (!animate || grid.dataset.layout === value) { update(); return; }

    // Measure visible cards before cancelling any in-progress rearrangement.
    const before = cards.map(card => card.getBoundingClientRect());
    cards.forEach(card => card.getAnimations().forEach(animation => animation.cancel()));
    update();
    const after = cards.map(card => card.getBoundingClientRect());
    cards.forEach((card, i) => {
      const from = before[i], to = after[i];
      if (!to.width || !to.height) return;
      card.animate([
        { transformOrigin: 'top left',
          transform: 'translate(' + (from.x - to.x) + 'px,' + (from.y - to.y) +
            'px) scale(' + (from.width / to.width) + ',' + (from.height / to.height) + ')' },
        { transformOrigin: 'top left', transform: 'none' }
      ], { duration: 420, easing: 'cubic-bezier(.2,.8,.2,1)' });
    });
  };

  let saved = '';
  try { saved = localStorage.getItem('splitbill-group-layout') || ''; } catch (_) { /* Storage may be disabled. */ }
  if (/^[1-4]$/.test(saved)) setLayout(saved);
  choices.forEach(button => button.addEventListener('click', () => setLayout(button.dataset.layoutChoice)));
})();

// Lightweight press feedback and navigation state.
(function () {
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  document.querySelectorAll('.top nav a[href]').forEach(link => {
    const target = new URL(link.href, location.href);
    if (target.origin === location.origin && target.pathname === location.pathname) {
      link.setAttribute('aria-current', 'page');
    }
  });
  document.addEventListener('click', event => {
    const control = event.target.closest('.btn, button');
    if (!control || control.disabled || reducedMotion.matches) return;
    const bounds = control.getBoundingClientRect();
    const size = Math.max(bounds.width, bounds.height) * 2;
    const wave = document.createElement('span');
    wave.className = 'press-wave';
    wave.setAttribute('aria-hidden', 'true');
    const x = event.detail ? event.clientX - bounds.left : bounds.width / 2;
    const y = event.detail ? event.clientY - bounds.top : bounds.height / 2;
    Object.assign(wave.style, {
      width: size + 'px', height: size + 'px',
      left: (x - size / 2) + 'px', top: (y - size / 2) + 'px'
    });
    control.querySelectorAll('.press-wave').forEach(old => old.remove());
    control.appendChild(wave);
    wave.addEventListener('animationend', () => wave.remove(), { once: true });
    setTimeout(() => wave.remove(), 700);
  });
  // Browsers without cross-document view transitions still animate page entry.
  if (!window.CSS || !CSS.supports('view-transition-name', 'page-content')) {
    document.documentElement.classList.add('motion-fallback');
  }
})();
