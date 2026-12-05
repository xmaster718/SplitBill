// Форма расхода: перетаскивание аватаров (мышь) + «коснись и поставь» (тач/клавиатура)
(function () {
  const form = document.getElementById('expense-form');
  const members = JSON.parse(form.dataset.members);
  const byId = Object.fromEntries(members.map(m => [m.id, m]));
  let payer = parseInt(form.dataset.payer, 10);
  let items = [];
  try { items = JSON.parse(form.dataset.items || '[]'); } catch (e) { items = []; }
  if (!Array.isArray(items)) items = [];
  let picked = null;

  const $ = id => document.getElementById(id);
  const tray = $('tray'), payerZone = $('payer-zone'), lines = $('lines');

  function avatar(m, size) {
    const s = document.createElement('span');
    s.className = 'av tone' + m.tone + (size ? ' ' + size : '');
    s.textContent = m.emoji;
    s.setAttribute('aria-hidden', 'true');
    return s;
  }
  function chip(m, removable) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'chip' + (removable ? ' removable' : '');
    b.appendChild(avatar(m, 'sm'));
    b.appendChild(document.createTextNode(m.name));
    return b;
  }
  function makeZone(el, onAssign) {
    el.addEventListener('dragover', e => { e.preventDefault(); el.classList.add('over'); });
    el.addEventListener('dragleave', () => el.classList.remove('over'));
    el.addEventListener('drop', e => {
      e.preventDefault(); el.classList.remove('over');
      const id = parseInt(e.dataTransfer.getData('text/plain'), 10);
      if (byId[id]) onAssign(id);
    });
    el.addEventListener('click', e => {
      if (e.target.closest('.removable')) return;
      if (picked !== null) { onAssign(picked); setPicked(null); }
    });
  }
  function setPicked(id) {
    picked = id;
    tray.querySelectorAll('.chip').forEach(c => c.classList.toggle('picked', parseInt(c.dataset.uid, 10) === id));
  }

  // трей аватаров
  members.forEach(m => {
    const c = chip(m, false);
    c.dataset.uid = m.id;
    c.draggable = true;
    c.addEventListener('dragstart', e => { e.dataTransfer.setData('text/plain', String(m.id)); e.dataTransfer.effectAllowed = 'copy'; });
    c.addEventListener('click', () => setPicked(picked === m.id ? null : m.id));
    tray.appendChild(c);
  });

  // плательщик
  function renderPayer() {
    payerZone.innerHTML = '';
    if (byId[payer]) payerZone.appendChild(chip(byId[payer], false));
    else { const p = document.createElement('span'); p.className = 'ph'; p.textContent = 'Перетащите сюда плательщика'; payerZone.appendChild(p); }
    $('payer_id').value = byId[payer] ? payer : '';
  }
  makeZone(payerZone, id => { payer = id; renderPayer(); });
  renderPayer();

  // чек
  const money = s => { const n = parseFloat(String(s).replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; };
  function updateTotal() {
    const t = items.reduce((a, it) => a + money(it.price), 0);
    $('items-total').textContent = t.toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function renderLines() {
    lines.innerHTML = '';
    items.forEach((it, i) => {
      const box = document.createElement('div'); box.className = 'receipt-line';
      const row = document.createElement('div'); row.className = 'row';
      const n = document.createElement('input'); n.type = 'text'; n.placeholder = 'Что заказали'; n.value = it.name || '';
      n.setAttribute('aria-label', 'Название позиции'); n.addEventListener('input', () => { it.name = n.value; });
      const p = document.createElement('input'); p.type = 'text'; p.inputMode = 'decimal'; p.placeholder = 'Цена'; p.value = it.price || '';
      p.setAttribute('aria-label', 'Цена позиции'); p.style.maxWidth = '140px';
      p.addEventListener('input', () => { it.price = p.value; updateTotal(); });
      const all = document.createElement('button'); all.type = 'button'; all.className = 'soft small fit'; all.textContent = 'На всех';
      all.addEventListener('click', () => { it.users = members.map(m => m.id); renderLines(); });
      const del = document.createElement('button'); del.type = 'button'; del.className = 'warn small fit'; del.textContent = 'Убрать';
      del.addEventListener('click', () => { items.splice(i, 1); renderLines(); });
      row.append(n, p, all, del);
      const zone = document.createElement('div'); zone.className = 'dropzone';
      if (!it.users || !it.users.length) {
        const ph = document.createElement('span'); ph.className = 'ph'; ph.textContent = 'Перетащите сюда тех, кто это ел или пил'; zone.appendChild(ph);
      } else {
        it.users.forEach(id => {
          if (!byId[id]) return;
          const c = chip(byId[id], true); c.title = 'Убрать';
          c.addEventListener('click', e => { e.stopPropagation(); it.users = it.users.filter(x => x !== id); renderLines(); });
          zone.appendChild(c);
        });
      }
      makeZone(zone, id => { it.users = it.users || []; if (!it.users.includes(id)) it.users.push(id); renderLines(); });
      box.append(row, zone);
      lines.appendChild(box);
    });
    updateTotal();
  }
  $('add-line').addEventListener('click', () => { items.push({ name: '', price: '', users: [] }); renderLines(); });
  if (!items.length) items.push({ name: '', price: '', users: [] });
  renderLines();

  // режимы
  function applyMode() {
    const mode = form.querySelector('input[name=split_type]:checked').value;
    $('panel-items').hidden = mode !== 'items';
    $('panel-people').hidden = mode === 'items';
    $('panel-amount').hidden = mode === 'items';
    $('amount').required = mode !== 'items';
    form.querySelectorAll('.share').forEach(i => i.hidden = mode !== 'exact');
    $('people-hint').textContent = mode === 'exact'
      ? 'Укажите часть каждого — вместе должно получиться ровно столько, сколько в чеке.'
      : 'Сумма делится поровну, копейки раздаются без потерь.';
  }
  form.querySelectorAll('input[name=split_type]').forEach(r => r.addEventListener('change', applyMode));
  applyMode();

  form.addEventListener('submit', () => {
    $('items_json').value = JSON.stringify(items.map(it => ({ name: it.name || '', price: it.price || '', users: it.users || [] })));
  });
})();
