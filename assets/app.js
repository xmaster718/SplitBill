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
    if (document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      document.startViewTransition(update);
    } else update();
  };

  let saved = '';
  try { saved = localStorage.getItem('splitbill-group-layout') || ''; } catch (_) { /* Storage may be disabled. */ }
  if (/^[1-4]$/.test(saved)) setLayout(saved);
  choices.forEach(button => button.addEventListener('click', () => setLayout(button.dataset.layoutChoice)));
})();
