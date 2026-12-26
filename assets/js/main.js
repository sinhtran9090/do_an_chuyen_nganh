// Hiện/ẩn mật khẩu (đăng nhập, đăng ký, đặt lại mật khẩu)
const sw = document.getElementById('showpw');
if (sw) sw.addEventListener('change', () => {
  ['mk', 'mk2'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.type = sw.checked ? 'text' : 'password';
  });
});

// Nút +/- số lượng (trang sản phẩm, giỏ hàng). data-auto="1" => tự gửi form khi đổi số lượng
document.querySelectorAll('.stepper').forEach(st => {
  const inp = st.querySelector('input');
  if (!inp) return;
  const clamp = () => {
    const min = +inp.min || 1, max = +inp.max || 99;
    inp.value = Math.max(min, Math.min(max, parseInt(inp.value, 10) || min));
  };
  const done = () => { if (st.dataset.auto && inp.form) inp.form.submit(); };
  st.querySelectorAll('button[data-step]').forEach(b => b.addEventListener('click', () => {
    const before = inp.value;
    inp.value = (parseInt(inp.value, 10) || 1) + (+b.dataset.step);
    clamp();
    if (inp.value !== before) done();
  }));
  inp.addEventListener('change', () => { clamp(); done(); });
});

// Giỏ hàng: tích chọn sản phẩm để thanh toán / xóa, tính lại tổng tiền ngay
(function () {
  const gio = document.getElementById('gio');
  if (!gio) return;
  const $ = id => document.getElementById(id);
  const o = [...gio.querySelectorAll('.g-chk')], bat = o.filter(c => !c.disabled), het = $('chonHet'), phi = +gio.dataset.phi;
  const vnd = n => String(n).replace(/\B(?=(\d{3})+$)/g, '.') + '₫';
  const tinh = () => {
    const chon = o.filter(c => c.checked), tam = chon.reduce((t, c) => t + +c.dataset.tien, 0), p = chon.length ? phi : 0;
    o.forEach(c => c.closest('.gio-row').classList.toggle('on', c.checked));
    het.checked = bat.length > 0 && chon.length === bat.length;
    het.indeterminate = chon.length > 0 && chon.length < bat.length;
    het.disabled = !bat.length;
    $('gSo').textContent = chon.length; $('gTam').textContent = vnd(tam);
    $('gPhi').textContent = chon.length && !p ? 'Miễn phí' : vnd(p); $('gTong').textContent = vnd(tam + p);
    $('gMua').disabled = $('xoaChon').disabled = !chon.length;
  };
  const doi = () => {
    tinh();
    const f = new FormData(gio); f.set('action', 'select');           // nhớ lựa chọn để tải lại trang không mất
    fetch('cart.php', { method: 'POST', body: f, keepalive: true }).catch(() => {});
  };
  o.forEach(c => c.addEventListener('change', doi));
  het.addEventListener('change', () => { bat.forEach(c => { c.checked = het.checked; }); doi(); });
  $('xoaChon').addEventListener('click', e => { if (!confirm('Xóa ' + $('gSo').textContent + ' sản phẩm đã chọn khỏi giỏ hàng?')) e.preventDefault(); });
  tinh();
  addEventListener('pageshow', tinh);
})();

// Hộp thoại (thông số kỹ thuật chi tiết)
document.querySelectorAll('[data-open-dialog]').forEach(b => b.addEventListener('click', () => {
  const d = document.getElementById(b.dataset.openDialog);
  if (d && d.showModal) d.showModal();
}));
document.querySelectorAll('dialog').forEach(d => {
  d.addEventListener('click', e => { if (e.target === d) d.close(); });
  d.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => d.close()));
});

// ======================================================================
// Đợt 4: header, slider, máy hot, chuyên mục theo hãng, tìm kiếm gợi ý
// ======================================================================

// Đóng menu Danh mục / Tài khoản khi bấm ra ngoài hoặc nhấn Esc
document.addEventListener('click', e => {
  document.querySelectorAll('details.mega[open], details.acct[open]').forEach(d => { if (!d.contains(e.target)) d.open = false; });
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.querySelectorAll('details.mega[open], details.acct[open]').forEach(d => { d.open = false; });
});

// Tự gửi form khi đổi ô chọn (sắp xếp kết quả)
document.querySelectorAll('select[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form.submit()));

// Banner trang chủ: tự chuyển, kéo chuột / vuốt tay, mũi tên, thanh tab; nền và điện thoại lệch nhẹ theo chuột
(function () {
  const hero = document.getElementById('hero');
  if (!hero) return;
  const view = hero.querySelector('.hero-view');
  const slides = [...hero.querySelectorAll('.hero-slide')];
  const tabs = hero.querySelectorAll('.hero-tab');
  const n = slides.length;

  // Xóa nền trắng của ảnh sản phẩm để điện thoại nổi trên ảnh nền (chỉ xóa phần trắng nối liền với mép ảnh)
  hero.querySelectorAll('.hero-cut').forEach(img => {
    img.classList.add('wait');
    const run = () => { try { cutout(img); } catch (e) { /* không xử lý được thì giữ ảnh gốc trên khung trắng */ } img.classList.remove('wait'); };
    if (img.complete) { if (img.naturalWidth) run(); else img.classList.remove('wait'); }
    else { img.addEventListener('load', run, { once: true }); img.addEventListener('error', () => img.classList.remove('wait'), { once: true }); }
  });
  function cutout(img) {
    const k = Math.min(1, 900 / Math.max(img.naturalWidth, img.naturalHeight));
    const w = Math.round(img.naturalWidth * k), h = Math.round(img.naturalHeight * k);
    const cv = document.createElement('canvas'); cv.width = w; cv.height = h;
    const cx = cv.getContext('2d', { willReadFrequently: true });
    cx.drawImage(img, 0, 0, w, h);
    const im = cx.getImageData(0, 0, w, h), d = im.data;
    const blank = p => d[p * 4 + 3] < 10 || (d[p * 4] > 243 && d[p * 4 + 1] > 243 && d[p * 4 + 2] > 243);
    if ([0, w - 1, (h - 1) * w, h * w - 1].filter(blank).length < 3) return;   // ảnh không có nền trắng
    const out = new Uint8Array(w * h), st = [];
    const add = p => { if (!out[p] && blank(p)) { out[p] = 1; st.push(p); } };
    for (let x = 0; x < w; x++) { add(x); add((h - 1) * w + x); }
    for (let y = 0; y < h; y++) { add(y * w); add(y * w + w - 1); }
    while (st.length) {
      const p = st.pop(), x = p % w;
      if (x) add(p - 1); if (x < w - 1) add(p + 1); if (p >= w) add(p - w); if (p < w * (h - 1)) add(p + w);
    }
    let x0 = w, y0 = h, x1 = -1, y1 = -1;
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
      const p = y * w + x;
      if (out[p]) { d[p * 4 + 3] = 0; continue; }
      let c = 0, t = 0;                                              // làm mềm viền 2px để không còn quầng trắng quanh máy
      for (let j = -2; j <= 2; j++) for (let i = -2; i <= 2; i++) {
        const X = x + i, Y = y + j;
        if (X >= 0 && Y >= 0 && X < w && Y < h) { t++; if (out[Y * w + X]) c++; }
      }
      if (c) {
        const v = 1 - c / t * 2.4;                                   // mép thẳng: 1px ngoài cùng gần trong suốt, 1px kế mờ một nửa
        d[p * 4 + 3] *= v < 0 ? 0 : v;
        if (v <= 0) continue;
      }
      if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
    }
    if ((x1 - x0) * (y1 - y0) < w * h * .05) return;                 // gần như trắng hết => để nguyên
    cx.putImageData(im, 0, 0);
    const o = document.createElement('canvas'); o.width = x1 - x0 + 1; o.height = y1 - y0 + 1;
    o.getContext('2d').drawImage(cv, -x0, -y0);
    img.src = o.toDataURL('image/png');
    img.classList.add('cut');
  }

  // Lệch nhẹ theo chuột (không áp dụng cho màn hình cảm ứng)
  const still = matchMedia('(prefers-reduced-motion: reduce)');
  view.addEventListener('pointermove', e => {
    if (e.pointerType !== 'mouse' || still.matches) return;
    const r = view.getBoundingClientRect();
    view.style.setProperty('--mx', ((e.clientX - r.left) / r.width * 2 - 1).toFixed(3));
    view.style.setProperty('--my', ((e.clientY - r.top) / r.height * 2 - 1).toFixed(3));
  });
  if (n < 2) return;

  let cur = 0;
  const mod = i => ((i % n) + n) % n;
  const put = (s, x, anim) => { s.classList.toggle('move', !!anim); s.style.transform = x ? `translateX(${x})` : ''; };
  // Dọn trạng thái: chỉ slide hiện tại đứng giữa, các slide khác ẩn
  const settle = () => slides.forEach((s, k) => { put(s, 0); if (k !== cur) s.classList.remove('near'); });
  const mark = () => {
    slides.forEach((s, k) => {
      s.classList.toggle('on', k === cur);
      s.setAttribute('aria-hidden', k === cur ? 'false' : 'true');
      s.querySelectorAll('a').forEach(a => a.tabIndex = k === cur ? 0 : -1);
    });
    tabs.forEach((t, k) => t.classList.toggle('on', k === cur));
  };
  // Chuyển tới slide i; dir = 1: trượt sang trái, -1: sang phải; dx = độ lệch đang kéo (px)
  const go = (i, dir, dx = 0) => {
    i = mod(i);
    if (i === cur) return;
    const a = slides[cur], b = slides[i];
    if (!dx) settle();
    hero.classList.toggle('dragged', !!dx);
    b.classList.add('near'); a.classList.add('near');
    put(b, `calc(${dir * 100}% + ${dx}px)`);
    void b.offsetWidth;                                              // chốt vị trí xuất phát trước khi bật transition
    cur = i; mark();
    put(a, `${-dir * 100}%`, true); put(b, 0, true);
  };
  slides.forEach((s, k) => s.addEventListener('transitionend', e => {
    if (e.target === s && e.propertyName === 'transform' && k !== cur) { put(s, 0); s.classList.remove('near'); }
  }));

  // Tự chuyển: vạch đỏ dưới tab chạy hết là sang slide kế; rê chuột vào / đang kéo / chuyển tab trình duyệt thì vạch dừng
  const ms = +hero.dataset.autoplay || 0;
  hero.style.setProperty('--ms', (ms || 5000) + 'ms');
  tabs.forEach(t => t.addEventListener('animationend', e => { if (ms && e.animationName === 'heroBar') go(cur + 1, 1); }));
  let over = false, focus = false, drag = null;
  const hold = () => hero.classList.toggle('paused', !ms || over || focus || !!drag || document.hidden);
  hero.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') { over = true; hold(); } });
  hero.addEventListener('pointerleave', () => { over = false; hold(); });
  hero.addEventListener('focusin', e => { focus = e.target.matches(':focus-visible'); hold(); });
  hero.addEventListener('focusout', () => { focus = false; hold(); });
  document.addEventListener('visibilitychange', hold);
  hold();

  hero.querySelectorAll('[data-hero]').forEach(b => b.addEventListener('click', () => go(cur + +b.dataset.hero, +b.dataset.hero)));
  tabs.forEach(t => t.addEventListener('click', () => go(+t.dataset.go, +t.dataset.go > cur ? 1 : -1)));

  // Kéo chuột / vuốt tay
  let justDragged = false;
  view.addEventListener('dragstart', e => e.preventDefault());
  view.addEventListener('pointerdown', e => {
    justDragged = false;
    if (e.button || e.target.closest('.hero-arrow')) return;
    drag = { x: e.clientX, t: e.timeStamp, dx: 0, on: false, id: e.pointerId };
  });
  view.addEventListener('pointermove', e => {
    if (!drag || e.pointerId !== drag.id) return;
    drag.dx = e.clientX - drag.x;
    if (!drag.on) {
      if (Math.abs(drag.dx) < 7) return;
      drag.on = true; settle(); view.setPointerCapture(e.pointerId); view.classList.add('drag'); hold();
    }
    const dir = drag.dx < 0 ? 1 : -1, b = slides[mod(cur + dir)];
    slides.forEach((s, k) => { if (k !== cur && s !== b) { s.classList.remove('near'); put(s, 0); } });
    b.classList.add('near');
    put(slides[cur], drag.dx + 'px'); put(b, `calc(${dir * 100}% + ${drag.dx}px)`);
  });
  const drop = e => {
    if (!drag || e.pointerId !== drag.id) return;
    const { on, dx, t } = drag; drag = null;
    view.classList.remove('drag'); hold();
    if (!on) return;
    justDragged = true;
    const dir = dx < 0 ? 1 : -1, w = view.clientWidth;
    const far = Math.abs(dx) > w * .18 || (Math.abs(dx) > 30 && Math.abs(dx) / Math.max(1, e.timeStamp - t) > .45);
    if (far && e.type === 'pointerup') { go(cur + dir, dir, dx); return; }
    put(slides[cur], 0, true); put(slides[mod(cur + dir)], `${dir * 100}%`, true);   // kéo chưa đủ xa: trả về chỗ cũ
  };
  view.addEventListener('pointerup', drop);
  view.addEventListener('pointercancel', drop);
  // Vừa kéo xong thì không tính là bấm vào liên kết
  view.addEventListener('click', e => { if (justDragged) { e.preventDefault(); e.stopPropagation(); justDragged = false; } }, true);
})();

// Sắp xếp / lọc thẻ sản phẩm phía trình duyệt (khung Máy hot + chuyên mục hãng)
function sortCards(grid, mode) {
  const cards = [...grid.querySelectorAll('.pcard')];
  if (!grid._orig) grid._orig = cards.slice();
  let list = grid._orig.slice();
  if (mode === 'best') list.sort((a, b) => b.dataset.sold - a.dataset.sold || b.dataset.disc - a.dataset.disc);
  else if (mode === 'cheap') list.sort((a, b) => a.dataset.price - b.dataset.price);
  list.forEach(c => grid.appendChild(c));
}
document.querySelectorAll('.brandsec').forEach(sec => {
  const grid = sec.querySelector('[data-grid]');
  sec.querySelectorAll('[data-sort]').forEach(b => b.addEventListener('click', () => {
    sec.querySelectorAll('[data-sort]').forEach(x => x.classList.toggle('on', x === b));
    sortCards(grid, b.dataset.sort);
  }));
});
document.querySelectorAll('.hotbox').forEach(box => {
  const grid = box.querySelector('[data-grid]');
  const empty = box.querySelector('.hot-empty');
  box.querySelectorAll('[data-hot]').forEach(b => b.addEventListener('click', () => {
    box.querySelectorAll('[data-hot]').forEach(x => x.classList.toggle('on', x === b));
    const mode = b.dataset.hot;
    sortCards(grid, mode === 'best' ? 'best' : 'new');
    let shown = 0;
    grid.querySelectorAll('.pcard').forEach(c => {
      const ok = mode === 'sale' ? +c.dataset.disc > 0 : mode === 'best' ? +c.dataset.sold > 0 : true;
      c.hidden = !ok; if (ok) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  }));
});

// Gợi ý tìm kiếm trực tiếp (gọi search.php)
(function () {
  const inp = document.getElementById('liveSearch');
  const drop = document.getElementById('liveDrop');
  if (!inp || !drop || !window.fetch) return;
  const list = document.getElementById('liveList');
  const count = document.getElementById('liveCount');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let t = null, last = '', ctrl = null;
  const close = () => { drop.hidden = true; };
  const run = () => {
    const q = inp.value.trim();
    if (q === last) return;
    last = q;
    if (!q) { close(); return; }
    if (ctrl) ctrl.abort();
    ctrl = new AbortController();
    fetch('search.php?q=' + encodeURIComponent(q), { signal: ctrl.signal })
      .then(r => r.json())
      .then(d => {
        count.textContent = d.total + ' sản phẩm';
        list.innerHTML = d.items.length ? d.items.map(it => `
          <a class="ls-item" href="product.php?id=${+it.id}">
            <span class="ls-img">${it.img ? `<img src="${esc(it.img)}" alt="">` : '<i class="fa-solid fa-mobile-screen-button"></i>'}</span>
            <span class="ls-tx"><b>${esc(it.name)}</b><small>${esc(it.sub)}${it.out ? ' • <em>Hết hàng</em>' : ''}</small></span>
            <span class="ls-pr"><b>${esc(it.price)}</b>${it.old ? `<s>${esc(it.old)}</s>` : ''}</span>
          </a>`).join('') + (d.total > d.items.length ? `<a class="ls-all" href="index.php?q=${encodeURIComponent(q)}#ket-qua">Xem tất cả ${d.total} kết quả</a>` : '')
          : `<div class="ls-none">Không tìm thấy máy phù hợp với “${esc(q)}”</div>`;
        drop.hidden = false;
      })
      .catch(() => {});
  };
  inp.addEventListener('input', () => { clearTimeout(t); t = setTimeout(run, 200); });
  inp.addEventListener('focus', () => { if (inp.value.trim() && list.innerHTML) drop.hidden = false; });
  inp.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
  document.addEventListener('click', e => { if (!inp.form.contains(e.target)) close(); });
})();

// ======================================================================
// Đợt 5: tải nhiều ảnh (xem trước, kéo-thả, tự gửi)
// ======================================================================
document.querySelectorAll('input[type=file][data-preview]').forEach(inp => {
  const box = document.getElementById(inp.dataset.preview);
  const show = () => {
    if (!box) return;
    box.innerHTML = '';
    [...inp.files].forEach(f => {
      const fig = document.createElement('figure');
      const ok = /^image\//.test(f.type);
      const big = f.size > 2 * 1024 * 1024;
      if (ok) { const im = document.createElement('img'); im.src = URL.createObjectURL(f); im.onload = () => URL.revokeObjectURL(im.src); fig.appendChild(im); }
      const cap = document.createElement('figcaption');
      cap.textContent = f.name + (big ? ' – quá 2 MB' : '');
      if (big || !ok) fig.className = 'bad';
      fig.appendChild(cap);
      box.appendChild(fig);
    });
    const zone = inp.closest('.drop');
    if (zone) zone.querySelector('span').textContent = inp.files.length ? 'Đã chọn ' + inp.files.length + ' ảnh – bấm để chọn lại' : '📁 Bấm để chọn hoặc kéo-thả ảnh vào đây';
  };
  inp.addEventListener('change', show);
  const zone = inp.closest('.drop');
  if (zone) {
    ['dragenter', 'dragover'].forEach(ev => zone.addEventListener(ev, e => { e.preventDefault(); zone.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => zone.addEventListener(ev, () => zone.classList.remove('over')));
    zone.addEventListener('drop', e => { e.preventDefault(); if (e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; show(); } });
  }
});
// Nút "+ Ảnh" trên từng phiên bản: chọn xong là gửi luôn
document.querySelectorAll('input[type=file][data-autosubmit-file]').forEach(inp => inp.addEventListener('change', () => { if (inp.files.length) inp.form.submit(); }));
// Hiện số ảnh đã chọn cạnh nút
document.querySelectorAll('input[type=file][data-count]').forEach(inp => inp.addEventListener('change', () => {
  const out = document.getElementById(inp.dataset.count);
  if (out) out.textContent = inp.files.length ? inp.files.length + ' ảnh' : '';
}));

// Lọc nhanh danh sách trong ô chọn (Nhập kho: chọn phiên bản)
document.querySelectorAll('input[data-filter-select]').forEach(inp => {
  const sel = document.getElementById(inp.dataset.filterSelect);
  if (!sel) return;
  const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd');
  inp.addEventListener('input', () => {
    const words = norm(inp.value).split(/\s+/).filter(Boolean);
    let first = null, n = 0;
    [...sel.options].forEach(o => {
      const ok = words.every(w => norm(o.text).includes(w));
      o.hidden = !ok; o.disabled = !ok;
      if (ok) { n++; if (!first) first = o; }
    });
    const curSel = sel.selectedOptions[0];
    if (first && (!curSel || curSel.hidden)) first.selected = true;
    sel.size = inp.value ? Math.min(8, Math.max(2, n)) : 1;
  });
});
