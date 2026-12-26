// Trang chi tiết sản phẩm: chọn bộ nhớ / màu sắc, cập nhật giá – tồn kho – số lượng tối đa
(function () {
  const dataEl = document.getElementById('pd-data');
  if (!dataEl) return;
  const D = JSON.parse(dataEl.textContent);
  const V = D.v;
  const $ = id => document.getElementById(id);
  const fmt = n => n.toLocaleString('vi-VN') + '₫';
  const memKey = v => v.ram + '/' + v.bn;
  let cur = V.find(v => v.id === D.sel) || V[0];

  const el = (tag, cls, html) => { const x = document.createElement(tag); if (cls) x.className = cls; if (html !== undefined) x.innerHTML = html; return x; };
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // Chọn (bộ nhớ, màu) độc lập. Nếu tổ hợp chưa có trong CSDL thì tạo phiên bản "ảo" (id 0, hết hàng):
  // vẫn chọn được và hiện giá theo bộ nhớ, nhưng không mua được.
  function pick(key, mau) {
    const found = V.find(v => memKey(v) === key && v.mau === mau);
    if (found) return found;
    const base = V.find(v => memKey(v) === key);
    const col = V.find(v => v.mau === mau);
    return { id: 0, mau: mau, ram: base.ram, bn: base.bn, gia: base.gia, goc: base.goc, ton: 0, css: col.css };
  }

  function render() {
    // Nhóm "Bộ nhớ": chọn bộ nhớ không đổi màu đang chọn
    const mems = [];
    V.forEach(v => { if (!mems.some(m => m.key === memKey(v))) mems.push({ key: memKey(v), ram: v.ram, bn: v.bn }); });
    const mc = $('memchips'); mc.innerHTML = '';
    mems.forEach(m => {
      const inStock = V.some(v => memKey(v) === m.key && v.ton > 0);
      const b = el('button', 'chip' + (m.key === memKey(cur) ? ' on' : '') + (inStock ? '' : ' off'), esc(m.ram + 'GB / ' + m.bn + 'GB'));
      b.type = 'button';
      b.addEventListener('click', () => { cur = pick(m.key, cur.mau); render(); });
      mc.appendChild(b);
    });
    // Nhóm "Màu sắc": chọn màu không đổi bộ nhớ đang chọn
    const colors = [];
    V.forEach(v => { if (!colors.includes(v.mau)) colors.push(v.mau); });
    const cc = $('colchips'); cc.innerHTML = '';
    colors.forEach(name => {
      const v = pick(memKey(cur), name);
      const out = v.ton < 1;
      const b = el('button', 'chip color' + (name === cur.mau ? ' on' : '') + (out ? ' off' : ''),
        '<i class="dot" style="background:' + v.css + '"></i><span>' + esc(name) + (out ? '<small>Hết hàng</small>' : '') + '</span>');
      b.type = 'button';
      b.addEventListener('click', () => { cur = v; render(); });
      cc.appendChild(b);
    });
    update();
  }

  function update() {
    $('bt').value = cur.id;
    setGallery(cur);
    $('pr').textContent = fmt(cur.gia);
    const hasOld = cur.goc > cur.gia;
    $('pg').textContent = hasOld ? fmt(cur.goc) : '';
    $('pp').textContent = hasOld ? '-' + Math.round((cur.goc - cur.gia) / cur.goc * 100) + '%' : '';
    $('stock').innerHTML = cur.ton < 1
      ? '<span class="bd x">Hết hàng</span>'
      : '<span class="stk">✔ Sẵn hàng</span>' + (cur.ton <= D.low ? '<span class="bd wait">Sắp cháy hàng</span>' : '');
    const max = Math.max(1, Math.min(D.max, cur.ton));
    const q = $('qty'); q.max = max;
    if (+q.value > max) q.value = max;
    if (+q.value < 1) q.value = 1;
    $('btnbuy').disabled = $('btncart').disabled = cur.ton < 1;
    if (cur.id) history.replaceState(null, '', '?id=' + D.pid + '&bt=' + cur.id);
  }

  // ---- Bộ ảnh theo phiên bản: ảnh riêng -> ảnh phiên bản cùng màu -> ảnh chung -> mọi ảnh ----
  const IMG = D.img || { gen: [], all: [], own: {} };
  const galFor = v => {
    if (v.id && IMG.own[v.id] && IMG.own[v.id].length) return IMG.own[v.id];
    const same = V.find(x => x.mau === v.mau && IMG.own[x.id] && IMG.own[x.id].length);
    if (same) return IMG.own[same.id];
    return IMG.gen.length ? IMG.gen : IMG.all;
  };
  let gal = [], gi = 0, galKey = null;
  function showImg(i) {
    if (!gal.length) return;
    gi = (i + gal.length) % gal.length;
    let main = $('mainimg');
    if (!main) {   // trước đó chưa có ảnh (đang hiện hình minh họa) -> tạo thẻ img
      const box = $('mainbox');
      box.querySelectorAll('.mock').forEach(m => m.remove());
      main = el('img'); main.id = 'mainimg'; main.alt = document.querySelector('.pd h1').textContent;
      box.prepend(main);
    }
    main.src = gal[gi];
    document.querySelectorAll('#thumbs button').forEach((b, k) => b.classList.toggle('on', k === gi));
  }
  function setGallery(v) {
    const list = galFor(v);
    const key = list.join('|');
    if (key === galKey) return;     // cùng bộ ảnh -> giữ nguyên ảnh đang xem
    galKey = key; gal = list; gi = 0;
    const th = $('thumbs');
    th.innerHTML = '';
    list.forEach((src, k) => {
      const b = el('button', k === 0 ? 'on' : '', '<img src="' + esc(src) + '" alt="">');
      b.type = 'button'; b.setAttribute('aria-label', 'Xem ảnh ' + (k + 1));
      b.addEventListener('click', () => showImg(k));
      th.appendChild(b);
    });
    th.hidden = list.length < 2;
    document.querySelectorAll('.gal-nav').forEach(b => { b.hidden = list.length < 2; });
    showImg(0);
  }
  document.querySelectorAll('.gal-nav').forEach(b => b.addEventListener('click', () => showImg(gi + +b.dataset.gal)));

  render();
})();
