// V2.14.2 Fix Mobile: skrip kecil tanpa pustaka. Dimuat dari fail sendiri (CSP script-src 'self').
// Pinjaman: kira RM/bulan serta-merta bila jumlah & tempoh diisi. Pelayan tetap kira semula semasa hantar.
(function () {
  var a = document.querySelector('[data-adv="amount"]');
  var m = document.querySelector('[data-adv="months"]');
  var o = document.querySelector('[data-adv="out"]');
  if (!a || !m || !o) return;
  var max = parseInt(m.getAttribute('max'), 10) || 36;
  function rm(sen) {
    var s = String(Math.floor(sen / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    var c = String(sen % 100);
    return 'RM ' + s + '.' + (c.length < 2 ? '0' + c : c);
  }
  function calc() {
    var amt = String(a.value).replace(/,/g, '').trim();
    var n = String(m.value).trim();
    if (!/^\d{1,7}(\.\d{1,2})?$/.test(amt) || !/^\d{1,3}$/.test(n) || +n < 1 || +n > max || +amt <= 0) {
      o.textContent = 'RM - / bulan';
      return;
    }
    var p = amt.split('.');
    var sen = parseInt(p[0], 10) * 100 + (p[1] ? parseInt((p[1] + '0').slice(0, 2), 10) : 0);
    o.textContent = rm(Math.ceil(sen / +n)) + ' / bulan';
  }
  a.addEventListener('input', calc);
  m.addEventListener('input', calc);
  var b = document.querySelector('[data-adv="btn"]');
  if (b) b.hidden = true;
  calc();
})();

// V2.14.8: tapisan auto. Dropdown hantar bila ditukar; carian nama hantar 400ms selepas berhenti menaip (atau Enter).
// Tanpa JS, butang Tapis kekal dan borang berfungsi seperti biasa.
(function () {
  var forms = document.querySelectorAll('form[data-fm-auto]');
  for (var i = 0; i < forms.length; i++) (function (f) {
    var btn = f.querySelector('button[type="submit"]');
    if (btn) btn.hidden = true;
    // data-fm-auto-btn: borang POST (cth. Minta stok) mesti hantar butang "browse" supaya kuantiti yang ditaip dikekalkan.
    var sb = f.querySelector('[data-fm-auto-btn]');
    var go = function () { if (f.requestSubmit) { if (sb) f.requestSubmit(sb); else f.requestSubmit(); } else f.submit(); };
    var sels = f.querySelectorAll('select');
    for (var j = 0; j < sels.length; j++) sels[j].addEventListener('change', go);
    var cbs = f.querySelectorAll('input[type="checkbox"], input[type="date"], input[type="month"]');
    for (var k = 0; k < cbs.length; k++) cbs[k].addEventListener('change', go);
    var q = f.querySelector('input[type="search"]');
    if (!q) return;
    var start = q.value, t = null;
    q.addEventListener('input', function () {
      clearTimeout(t);
      t = setTimeout(function () {
        if (q.value.trim() === start.trim()) return;
        try { sessionStorage.setItem('fmAutoFocus', q.name); } catch (e) {}
        go();
      }, 400);
    });
    var key = null;
    try { key = sessionStorage.getItem('fmAutoFocus'); sessionStorage.removeItem('fmAutoFocus'); } catch (e) {}
    if (key === q.name) { q.focus(); var n = q.value.length; try { q.setSelectionRange(n, n); } catch (e) {} }
  })(forms[i]);
})();

// V2.15: butang Cetak pada invois / resit / sticker Repair.
(function () {
  var bs = document.querySelectorAll('[data-fm-print]');
  for (var i = 0; i < bs.length; i++) {
    bs[i].hidden = false;
    bs[i].addEventListener('click', function () { window.print(); });
  }
})();

// V2.14.11: pilih semua + kiraan untuk bayar sekali gus.
(function () {
  var all = document.querySelector('[data-fm-all]');
  var out = document.querySelector('[data-fm-count]');
  if (!all) return;
  var boxes = document.querySelectorAll('input[type="checkbox"][name="' + all.getAttribute('data-fm-all') + '"]');
  function rm(sen) {
    var s = String(Math.floor(sen / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    var c = String(sen % 100);
    return 'RM ' + s + '.' + (c.length < 2 ? '0' + c : c);
  }
  function upd() {
    var n = 0, sen = 0;
    for (var i = 0; i < boxes.length; i++) if (boxes[i].checked) { n++; sen += parseInt(boxes[i].getAttribute('data-sen'), 10) || 0; }
    all.checked = n > 0 && n === boxes.length;
    all.indeterminate = n > 0 && n < boxes.length;
    if (out) { out.hidden = n === 0; out.textContent = n + ' dipilih · ' + rm(sen); }
  }
  all.addEventListener('change', function () { for (var i = 0; i < boxes.length; i++) boxes[i].checked = all.checked; upd(); });
  for (var i = 0; i < boxes.length; i++) boxes[i].addEventListener('change', upd);
  upd();
})();

// V2.18 Item baru: Margin % = (harga jual - kos) / harga jual, dan jumlah stok semua cawangan. Paparan sahaja; pelayan tidak guna nilai ini.
(function () {
  var c = document.querySelector('[data-fm-cost]'), s = document.querySelector('[data-fm-sell]'), m = document.querySelector('[data-fm-margin]');
  var num = function (el) { var x = String(el.value).replace(/,/g, '').trim(); return /^\d{1,7}(\.\d{1,2})?$/.test(x) ? parseFloat(x) : null; };
  if (c && s && m) {
    var mg = function () { var a = num(c), b = num(s); m.value = a === null || b === null || b <= 0 ? '' : (((b - a) / b) * 100).toFixed(1); };
    c.addEventListener('input', mg); s.addEventListener('input', mg); mg();
  }
  var t = document.querySelector('[data-fm-total]'), q = document.querySelectorAll('[data-fm-qty]');
  if (!t || !q.length) return;
  var sum = function () { var n = 0; for (var i = 0; i < q.length; i++) { var v = parseInt(q[i].value, 10); if (v > 0) n += v; } t.value = n; };
  for (var i = 0; i < q.length; i++) q[i].addEventListener('input', sum);
  sum();
})();

// V2.18.3 Item baru: pratonton barcode auto = huruf pertama nama + 2 huruf brand + nombor id 4 digit (cth. LAP0038).
// Pelayan jana yang sebenar (nombor naik jika sudah digunakan).
(function () {
  var bc = document.querySelector('[data-fm-code]'), nm = document.querySelector('[data-fm-sku-name]'), br = document.querySelector('[data-fm-sku-brand]');
  if (!bc || !nm || !br) return;
  var no = String(parseInt(bc.getAttribute('data-fm-code'), 10) || 1);
  while (no.length < 4) no = '0' + no;
  function make() {
    var n = String(nm.value).toUpperCase().replace(/[^A-Z]/g, ''), b = String(br.value).toUpperCase().replace(/[^A-Z]/g, '');
    b = (b.slice(0, 2) + 'XX').slice(0, 2);
    bc.placeholder = n === '' && String(br.value).trim() === '' ? 'Auto: huruf nama + brand + ' + no : 'Auto: ' + n.slice(0, 1) + b + no;
  }
  nm.addEventListener('input', make); br.addEventListener('input', make); make();
})();

// V2.18.2 Advance: "Bayar yang dipilih" buka pop-up sahkan atas senarai (tanpa tukar halaman).
// Baris dibina dengan textContent sahaja. Pelayan semak semula semua id dan CSRF semasa hantar.
(function () {
  var bulk = document.getElementById('fm-bulk');
  var dlg = document.querySelector('[data-fm-bulk-modal]');
  if (!bulk || !dlg || typeof dlg.showModal !== 'function') return;
  var form = dlg.querySelector('form'), body = dlg.querySelector('[data-fm-m-rows]');
  var cnt = dlg.querySelector('[data-fm-m-count]'), tot = dlg.querySelector('[data-fm-m-total]'), go = dlg.querySelector('[data-fm-m-go]');
  function rm(sen) {
    var s = String(Math.floor(sen / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    var c = String(sen % 100);
    return 'RM ' + s + '.' + (c.length < 2 ? '0' + c : c);
  }
  function cell(tr, text, cls) {
    var td = document.createElement('td');
    if (cls) { var sp = document.createElement('span'); sp.className = cls; sp.textContent = text; td.appendChild(sp); }
    else td.textContent = text;
    tr.appendChild(td);
    return td;
  }
  bulk.addEventListener('submit', function (e) {
    var boxes = document.querySelectorAll('input[type="checkbox"][name="ids[]"][form="fm-bulk"]:checked');
    if (!boxes.length) return; // biar pelayan beri mesej "tiada dipilih"
    e.preventDefault();
    var old = form.querySelectorAll('input[name="ids[]"]');
    for (var i = 0; i < old.length; i++) old[i].remove();
    while (body.firstChild) body.removeChild(body.firstChild);
    var sen = 0;
    for (var j = 0; j < boxes.length; j++) {
      var b = boxes[j], s = parseInt(b.getAttribute('data-sen'), 10) || 0, tr = document.createElement('tr');
      sen += s;
      cell(tr, b.getAttribute('data-no') || '');
      cell(tr, b.getAttribute('data-name') || '');
      var k = b.getAttribute('data-kind');
      cell(tr, b.getAttribute('data-kind-label') || '', 'fm-kind fm-k-' + (/^[a-z]+$/.test(k || '') ? k : 'x'));
      var st = document.createElement('strong'); st.textContent = rm(s); cell(tr, '').appendChild(st);
      body.appendChild(tr);
      var h = document.createElement('input'); h.type = 'hidden'; h.name = 'ids[]'; h.value = b.value; form.appendChild(h);
    }
    cnt.textContent = boxes.length + ' permohonan';
    tot.textContent = rm(sen);
    go.textContent = 'Sahkan bayar ' + boxes.length + ' permohonan';
    dlg.showModal();
    var sel = form.querySelector('select');
    if (sel) sel.focus();
  });
  dlg.querySelector('[data-fm-m-close]').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
})();

// V2.18.5 Item: kotak Point hanya muncul (dan wajib) bila Pointshop = Ya. Pelayan semak semula.
(function () {
  var ps = document.querySelector('[data-fm-pointshop]'), pt = document.querySelector('[data-fm-point]');
  if (!ps || !pt) return;
  var box = pt.closest('label') || pt.parentNode;
  function upd() {
    var on = ps.value === '1';
    box.hidden = !on;
    pt.required = on;
    pt.disabled = !on;
  }
  ps.addEventListener('change', upd);
  upd();
})();

// Repair intake: damage choices and Special Case are mutually exclusive.
(function () {
  var f = document.querySelector('form.fm-intake');
  if (!f) return;
  var boxes = f.querySelectorAll('.fm-dmg input[type="checkbox"][name="damage[]"]');
  var special = f.querySelector('select[name="package_id"]');
  var issue = f.querySelector('textarea[name="issue"]');
  var hint = f.querySelector('[data-fm-intake-hint]');
  if (!boxes.length || !special) return;
  function sync() {
    var damage = Array.prototype.some.call(boxes, function (b) { return b.checked; });
    var hasSpecial = special.value !== '';
    var conflict = damage && hasSpecial;
    // If a restored/invalid submission has both, leave both editable to resolve it.
    special.disabled = damage && !hasSpecial;
    for (var i = 0; i < boxes.length; i++) boxes[i].disabled = hasSpecial && !damage;
    if (issue) issue.disabled = hasSpecial;
    special.setCustomValidity(conflict ? 'Pilih kerosakan atau Special Case sahaja.' : '');
    if (hint) hint.textContent = conflict ? 'Buang salah satu pilihan untuk teruskan.' : damage ? 'Buang semua pilihan kerosakan untuk aktifkan Special Case.' : hasSpecial ? 'Pilih Tiada pakej untuk aktifkan kerosakan dan ruangan nyatakan kerosakan semula.' : 'Pilih kerosakan atau Special Case sahaja.';
  }
  for (var i = 0; i < boxes.length; i++) boxes[i].addEventListener('change', sync);
  special.addEventListener('change', sync);
  f.addEventListener('reset', function () { setTimeout(sync, 0); });
  window.addEventListener('pageshow', sync);
  sync();
})();

// V2.18.8 Stok owner: klik sel cawangan buka pop-up Stok masuk / Pelarasan (tanpa tukar halaman). Tanpa JS pautan terus ke halaman item.
(function () {
  var dlg = document.querySelector('[data-fm-cell-modal]');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  var q = function (s) { return dlg.querySelector(s); };
  var cells = document.querySelectorAll('a[data-fm-cell]');
  for (var i = 0; i < cells.length; i++) cells[i].addEventListener('click', function (e) {
    var a = e.currentTarget, id = a.getAttribute('data-id');
    if (!/^\d+$/.test(id || '')) return;
    e.preventDefault();
    var pd = a.closest('dialog');
    if (pd && pd.open) pd.close();
    q('[data-fm-c-title]').textContent = a.getAttribute('data-item') || '';
    q('[data-fm-c-sub]').textContent = (a.getAttribute('data-branch') || '') + ' · ' + (a.getAttribute('data-sku') || '');
    q('[data-fm-c-qty]').textContent = a.getAttribute('data-qty') || '0';
    q('[data-fm-c-avail]').textContent = a.getAttribute('data-avail') || '0';
    q('[data-fm-c-res]').textContent = a.getAttribute('data-reserved') || '0';
    var def = q('[data-fm-c-def]'); if (def) def.textContent = a.getAttribute('data-defect') || '0';
    var ids = dlg.querySelectorAll('[data-fm-c-id]');
    for (var j = 0; j < ids.length; j++) ids[j].value = id;
    var forms = dlg.querySelectorAll('form');
    for (var k = 0; k < forms.length; k++) forms[k].reset !== undefined && (function (f) { var ins = f.querySelectorAll('input:not([type="hidden"])'); for (var m = 0; m < ins.length; m++) ins[m].value = ''; })(forms[k]);
    q('[data-fm-c-open]').setAttribute('href', 'inventory.php?id=' + id);
    dlg.showModal();
    var first = q('input[name="qty"]');
    if (first) first.focus();
  });
  q('[data-fm-c-close]').addEventListener('click', function () { dlg.close(); });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
})();
// V2.18.9 Stok owner: klik "N cawangan" buka pop-up senarai stok setiap cawangan untuk item itu. Tanpa JS pautan ke Matriks cawangan.
(function () {
  var btns = document.querySelectorAll('a[data-fm-branches]');
  for (var i = 0; i < btns.length; i++) btns[i].addEventListener('click', function (e) {
    var id = e.currentTarget.getAttribute('data-fm-branches') || '';
    if (!/^fm-br-\d+$/.test(id)) return;
    var d = document.getElementById(id);
    if (!d || typeof d.showModal !== 'function') return;
    e.preventDefault();
    d.showModal();
  });
  var ds = document.querySelectorAll('dialog.fm-branch-modal');
  for (var j = 0; j < ds.length; j++) (function (d) {
    var c = d.querySelector('[data-fm-br-close]');
    if (c) c.addEventListener('click', function () { d.close(); });
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  })(ds[j]);
})();

// Smart status: normal links work if dialog API or JavaScript is unavailable.
(function () {
  document.querySelectorAll('[data-fm-smart-open]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var d = document.getElementById(a.getAttribute('data-fm-smart-open'));
      if (!d || typeof d.showModal !== 'function') return;
      e.preventDefault(); d.showModal();
    });
  });
  document.querySelectorAll('.fm-smart-dialog').forEach(function (d) {
    var b = d.querySelector('[data-fm-smart-close]');
    if (b) b.addEventListener('click', function () { d.close(); });
  });
  document.querySelectorAll('[data-fm-smart-form]').forEach(function (f) {
    var note = f.querySelector('[name="note"]');
    var tags = Array.from(f.querySelectorAll('[name="report[]"]'));
    var reset = f.querySelector('[data-fm-report-reset]');
    function lines() { return note.value.split(/\r\n|\r|\n/); }
    function isTag(line) { return tags.some(function (tag) { return tag.value === line.trim(); }); }
    function sync() {
      var s = f.querySelector('[name="status"]:checked');
      note.required = !!s && (s.value === 'rejected' || s.value === 'cancelled');
      var selected = lines().filter(isTag).pop();
      tags.forEach(function (tag) { tag.checked = !!selected && selected.trim() === tag.value; });
    }
    function choose(tag) {
      var manual = lines().filter(function (line) { return !isTag(line); }).join('\n').trimEnd();
      var next = (manual ? manual + '\n' : '') + tag.value;
      if (next.length > note.maxLength) {
        sync(); note.focus(); return;
      }
      note.value = next;
      sync();
    }
    // Native radios enforce one selection, including without JavaScript.
    // Rehydrate a server-side selection after validation errors.
    var initial = tags.filter(function (tag) { return tag.checked; }).pop();
    if (initial) choose(initial);
    tags.forEach(function (tag) {
      tag.addEventListener('change', function () { if (tag.checked) choose(tag); });
    });
    if (reset) {
      reset.hidden = false;
      reset.addEventListener('click', function () { note.value = ''; sync(); });
    }
    note.addEventListener('input', sync);
    f.addEventListener('change', sync);
    sync();
  });
})();

// V2.19.14 tab halaman item: tanpa JS semua bahagian dipapar. #fm-ubah / #fm-stok-masuk / #fm-tab-x buka tab yang betul.
(function () {
  var bar = document.querySelector('[data-fm-tabs]');
  if (!bar) return;
  var tabs = bar.querySelectorAll('[data-fm-tab]'), panels = document.querySelectorAll('[data-fm-panel]');
  var show = function (k) {
    for (var i = 0; i < tabs.length; i++) tabs[i].classList.toggle('is-on', tabs[i].getAttribute('data-fm-tab') === k);
    for (var j = 0; j < panels.length; j++) panels[j].hidden = panels[j].getAttribute('data-fm-panel') !== k;
  };
  var fromHash = function () {
    var h = location.hash.replace('#', '');
    if (!h) return null;
    var el = document.getElementById(h);
    if (!el) return null;
    var p = el.closest ? el.closest('[data-fm-panel]') : null;
    return p ? p.getAttribute('data-fm-panel') : null;
  };
  var cur = bar.querySelector('.is-on');
  show(fromHash() || (cur ? cur.getAttribute('data-fm-tab') : 'stok'));
  for (var i = 0; i < tabs.length; i++) tabs[i].addEventListener('click', function (e) {
    e.preventDefault();
    var k = e.currentTarget.getAttribute('data-fm-tab');
    show(k);
    try { history.replaceState(null, '', '#fm-tab-' + k); } catch (x) {}
  });
  window.addEventListener('hashchange', function () { var k = fromHash(); if (k) show(k); });
})();

// Item sticker print date: refresh before print (including Ctrl+P after midnight).
(function () {
  var dates = document.querySelectorAll('[data-fm-sticker-date]');
  if (!dates.length) return;
  function updateDate() {
    try {
      var value = new Intl.DateTimeFormat('en-GB', {timeZone:'Asia/Kuala_Lumpur', day:'2-digit', month:'2-digit', year:'numeric'}).format(new Date());
      for (var i=0; i<dates.length; i++) dates[i].textContent = value;
    } catch (e) { /* Keep server-rendered date if Intl is unavailable. */ }
  }
  window.addEventListener('beforeprint', updateDate);
  updateDate();
})();

// Fit the full name into the remaining label space without resizing code, price or date.
(function () {
  var names = document.querySelectorAll('[data-fm-sticker-fit]');
  if (!names.length) return;
  function fitNames() {
    for (var i = 0; i < names.length; i++) {
      var name = names[i], frame = name.parentElement;
      if (!frame || !frame.clientHeight || !frame.clientWidth) continue;
      var size = 10;
      name.style.fontSize = size + 'pt';
      // Measure actual wrapped text. Reserve one CSS pixel for rounding in print engines.
      while ((name.getBoundingClientRect().height > frame.clientHeight - 1 || name.scrollWidth > frame.clientWidth) && size > 3.5) {
        size -= 0.25;
        name.style.fontSize = size + 'pt';
      }
    }
  }
  fitNames();
  window.addEventListener('resize', fitNames);
  window.addEventListener('beforeprint', fitNames);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitNames);
})();

// Supplier stock intake: local row editing and quantity total; server validates all values.
(function(){
  var form=document.querySelector('[data-fm-purchase-form]');
  if(!form)return;
  var body=form.querySelector('[data-fm-purchase-lines]'), tpl=form.querySelector('[data-fm-purchase-template]');
  function calc(){
    var total=0;
    body.querySelectorAll('[data-fm-purchase-row]').forEach(function(r){
      var qty=Number(r.querySelector('[data-fm-purchase-qty]').value)||0;
      total+=qty;
    });
    form.querySelector('[data-fm-purchase-total]').textContent=String(total);
  }
  function add(){
    if(body.children.length>=100)return null;
    body.appendChild(tpl.content.cloneNode(true));
    return body.lastElementChild;
  }
  form.addEventListener('click',function(e){
    var b=e.target.closest('button');
    if(!b)return;
    if(b.hasAttribute('data-fm-purchase-add'))add();
    if(b.hasAttribute('data-fm-purchase-remove')){
      var r=b.closest('[data-fm-purchase-row]');
      if(body.children.length>1)r.remove();
      else r.querySelectorAll('input').forEach(function(i){i.value='';});
    }
    if(b.hasAttribute('data-fm-purchase-pick')){
      var field=Array.from(body.querySelectorAll('[data-fm-purchase-sku]')).find(function(i){return !i.value;});
      if(!field){var r=add();if(r)field=r.querySelector('[data-fm-purchase-sku]');}
      if(field){field.value=b.getAttribute('data-fm-purchase-pick');field.closest('tr').querySelector('[data-fm-purchase-qty]').focus();}
    }
    calc();
  });
  form.addEventListener('input',calc);calc();
})();

// V2.24 Pilih alat ganti: butang jumlah stok buka pop-up Minta stok (data-fm-dlg = id dialog).
(function () {
  var btns = document.querySelectorAll('[data-fm-dlg]');
  for (var i = 0; i < btns.length; i++) btns[i].addEventListener('click', function (e) {
    var id = e.currentTarget.getAttribute('data-fm-dlg') || '';
    if (!/^fm-(rq|tk|tp|se)-\d+$/.test(id)) return;
    var d = document.getElementById(id);
    if (!d || typeof d.showModal !== 'function') return;
    if (e.currentTarget.tagName === 'A') e.preventDefault();
    d.showModal();
    var f = d.querySelector('input[name="qty"]');
    if (f) { f.focus(); f.select(); }
  });
  var ds = document.querySelectorAll('dialog.fm-rq-modal');
  for (var j = 0; j < ds.length; j++) (function (d) {
    var cs = d.querySelectorAll('[data-fm-dlg-close]');
    for (var k = 0; k < cs.length; k++) cs[k].addEventListener('click', function () { d.close(); });
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  })(ds[j]);
})();

// V2.26 Pilih alat ganti: tekan kad item = tambah ke tiket. Cegah hantar dua kali bila ditekan pantas.
(function () {
  var forms = document.querySelectorAll('form.fm-picker-hitform');
  for (var i = 0; i < forms.length; i++) forms[i].addEventListener('submit', function (e) {
    var f = e.currentTarget;
    if (f.getAttribute('data-fm-busy') === '1') { e.preventDefault(); return; }
    f.setAttribute('data-fm-busy', '1');
    var card = f.closest('.fm-picker-item');
    if (card) card.classList.add('is-busy');
    var tip = f.querySelector('.fm-picker-tip');
    if (tip) tip.textContent = 'Menambah\u2026';
  });
  window.addEventListener('pageshow', function () {
    var busy = document.querySelectorAll('.fm-picker-item.is-busy');
    for (var j = 0; j < busy.length; j++) {
      busy[j].classList.remove('is-busy');
      var f = busy[j].querySelector('form.fm-picker-hitform');
      if (f) { f.removeAttribute('data-fm-busy'); var t = f.querySelector('.fm-picker-tip'); if (t) t.textContent = '+ Tambah ke tiket'; }
    }
  });
})();

// V2.28 Item dipilih: tukar Waranti / Harga / Qty terus disimpan (butang Simpan kekal tanpa JS).
(function () {
  var forms = document.querySelectorAll('form[data-fm-pl]');
  if (!forms.length) return;
  for (var i = 0; i < forms.length; i++) {
    var b = forms[i].querySelector('button[type="submit"]');
    if (b) b.hidden = true;
    forms[i].addEventListener('submit', function (e) {
      var f = e.currentTarget;
      if (f.getAttribute('data-fm-busy') === '1') { e.preventDefault(); return; }
      f.setAttribute('data-fm-busy', '1');
      var row = f.closest('.fm-pl-row');
      if (row) row.classList.add('is-busy');
    });
  }
  document.addEventListener('change', function (e) {
    var t = e.target;
    var f = t && t.form;
    if (!f || !f.hasAttribute('data-fm-pl')) return;
    if (t.validity && !t.validity.valid) { t.reportValidity(); return; }
    if (f.requestSubmit) f.requestSubmit(); else f.submit();
  });
  window.addEventListener('pageshow', function () {
    var busy = document.querySelectorAll('.fm-pl-row.is-busy');
    for (var j = 0; j < busy.length; j++) {
      busy[j].classList.remove('is-busy');
      var f = busy[j].querySelector('form[data-fm-pl]');
      if (f) f.removeAttribute('data-fm-busy');
    }
  });
})();

// V2.31 Kaunter bayaran: kalkulator wang diterima dan baki dikembalikan (hanya untuk Tunai; tidak dihantar ke pelayan).
(function () {
  var boxes = document.querySelectorAll('[data-fm-cash]');
  var num = function (v) { var n = parseFloat(String(v).replace(/,/g, '')); return isNaN(n) ? 0 : n; };
  var fmt = function (n) { return 'RM ' + n.toFixed(2); };
  for (var i = 0; i < boxes.length; i++) (function (box) {
    var form = box.closest('form');
    if (!form) return;
    var input = box.querySelector('.fm-cashin');
    var out = box.querySelector('[data-fm-change]');
    var amountIn = form.querySelector('input[name="amount"]');
    var posSum = box.hasAttribute('data-fm-pos') ? form.querySelector('[data-fm-possum]') : null;
    var posDisc = posSum ? form.querySelector('input[name="discount"]') : null;
    var due = function () {
      if (posSum) { return Math.max(0, num(posSum.textContent.replace(/[^0-9.,]/g, '')) - (posDisc ? num(posDisc.value) : 0)); }
      return amountIn ? num(amountIn.value) : num(box.getAttribute('data-due'));
    };
    var upd = function () {
      var c = num(input.value) - due();
      out.textContent = fmt(c > 0 ? c : 0);
      out.classList.toggle('is-short', input.value !== '' && c < 0);
    };
    var cash = function () {
      var r = form.querySelector('input[name="method"]:checked') || form.querySelector('select[name="method"]');
      return !r || r.value === 'cash';
    };
    // Opay: kalau bukan Tunai, medan wang diterima dilumpuhkan supaya tidak dihantar (pelayan menolak jumlah selain tepat).
    var sync = function () { var c = cash(); box.hidden = !c; if (posSum) input.disabled = !c; };
    var radios = form.querySelectorAll('input[name="method"]');
    for (var j = 0; j < radios.length; j++) radios[j].addEventListener('change', sync);
    var msel = form.querySelector('select[name="method"]');
    if (msel) msel.addEventListener('change', sync);
    if (posSum) form.addEventListener('input', function (e) { if (e.target !== input) upd(); });
    input.addEventListener('input', upd);
    if (amountIn) amountIn.addEventListener('input', upd);
    box.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('button[data-q]') : null;
      if (!b) return;
      var q = b.getAttribute('data-q');
      input.value = q === 'exact' ? due().toFixed(2) : (q === '0' ? '' : parseFloat(q).toFixed(2));
      upd();
    });
    sync(); upd();
  })(boxes[i]);
})();

// V2.36 Invois dibayar: klik mana-mana baris buka tiket (pautan dan butang sendiri tetap berfungsi).
(function () {
  document.addEventListener('click', function (ev) {
    var tr = ev.target.closest ? ev.target.closest('tr[data-href]') : null;
    if (!tr || ev.target.closest('a, button, input, select, textarea, label, form')) return;
    if (window.getSelection && String(window.getSelection())) return;
    var href = tr.getAttribute('data-href');
    if (href && /^repair\.php\?id=\d+$/.test(href)) window.location.href = href;
  });
})();

// V2.37 Voucher RM10 (kotak tanda): tolak nilai voucher daripada amaun/baki yang ditunjuk; pelayan mengira sendiri semula.
(function () {
  var num = function (v) { var n = parseFloat(String(v).replace(/,/g, '')); return isNaN(n) ? 0 : n; };
  var boxes = document.querySelectorAll('input[data-fm-voucher]');
  for (var i = 0; i < boxes.length; i++) (function (cb) {
    var form = cb.closest('form');
    if (!form) return;
    var v = num(cb.getAttribute('data-fm-voucher')) / 100;
    var cash = form.querySelector('[data-fm-cash]');
    var cashIn = form.querySelector('.fm-cashin');
    var amountIn = form.querySelector('input[name="amount"]');
    var btn = form.querySelector('.fm-big-btn');
    var base = cash ? num(cash.getAttribute('data-due')) : 0;
    var box = document.querySelector('.fm-paybox b');
    var boxBase = box ? box.textContent : '';
    var fire = function (el) { if (el) el.dispatchEvent(new Event('input', { bubbles: true })); };
    cb.addEventListener('change', function () {
      var due = Math.max(0, base - (cb.checked ? v : 0));
      if (cash) cash.setAttribute('data-due', due.toFixed(2));
      if (amountIn) {
        var cur = num(amountIn.value);
        amountIn.value = (cb.checked ? Math.max(0, cur - v) : Math.min(base, cur + v)).toFixed(2);
        fire(amountIn);
      } else { fire(cashIn); }
      if (btn && /RM [0-9.,]+$/.test(btn.textContent)) btn.textContent = btn.textContent.replace(/RM [0-9.,]+$/, 'RM ' + due.toFixed(2));
      if (box) box.textContent = cb.checked ? 'RM ' + due.toFixed(2) : boxBase;
    });
  })(boxes[i]);
})();

// Tetapan > Kepala resit: pratonton hidup semasa menaip (pelayan tetap mengesahkan semasa simpan).
(function () {
  var srcs = document.querySelectorAll('[data-fm-prev-src]');
  Array.prototype.forEach.call(srcs, function (src) {
    var key = src.getAttribute('data-fm-prev-src');
    var tgt = document.querySelector('[data-fm-prev="' + key + '"]');
    if (!tgt) return;
    src.addEventListener('input', function () {
      var v = src.value.replace(/\s+/g, ' ').trim();
      tgt.textContent = v;
      if (tgt.tagName === 'SPAN' && tgt.hasAttribute('hidden') !== (v === '')) { if (v === '') tgt.setAttribute('hidden', ''); else tgt.removeAttribute('hidden'); }
    });
  });
})();

// V2.47 Sejarah Stok Masuk: klik no. invois buka butiran dalam pop-up (tanpa JS = pautan ke halaman penuh).
(function () {
  var links = document.querySelectorAll('a[data-fm-inv]');
  for (var i = 0; i < links.length; i++) links[i].addEventListener('click', function (e) {
    var id = e.currentTarget.getAttribute('data-fm-inv') || '';
    if (!/^fm-(inv|tr|ed|pt|te)-\d+$/.test(id)) return;
    var d = document.getElementById(id);
    if (!d || typeof d.showModal !== 'function') return;
    e.preventDefault();
    d.showModal();
  });
  var ds = document.querySelectorAll('dialog.fm-inv-modal');
  for (var j = 0; j < ds.length; j++) (function (d) {
    var cs = d.querySelectorAll('[data-fm-inv-close]');
    for (var k = 0; k < cs.length; k++) cs[k].addEventListener('click', function () { d.close(); });
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  })(ds[j]);
})();

// V2.49/V2.50 Stok Rosak: butang (Tindakan / N cawangan) buka pop-up; kandungan <details> dipindah ke <dialog>. Tanpa JS kekal panel <details>.
(function () {
  if (typeof HTMLDialogElement === 'undefined') return;
  var dets = document.querySelectorAll('details.fm-rosak-act, details.fm-rosak-br');
  for (var i = 0; i < dets.length; i++) (function (det) {
    var sum = det.querySelector('summary');
    if (!sum || det.children.length < 2) return;
    var d = document.createElement('dialog');
    d.className = 'fm-modal fm-rosak-modal' + (det.className.indexOf('fm-rosak-br') >= 0 ? ' fm-rosak-brmodal' : '');
    var head = document.createElement('div');
    head.className = 'fm-section-head';
    var h = document.createElement('h3');
    h.textContent = det.getAttribute('data-fm-rosak-title') || 'Stok rosak';
    var x = document.createElement('button');
    x.type = 'button'; x.className = 'ghost'; x.textContent = 'Tutup';
    x.addEventListener('click', function () { d.close(); });
    head.appendChild(h); head.appendChild(x); d.appendChild(head);
    var kids = [];
    for (var k = 0; k < det.children.length; k++) if (det.children[k] !== sum) kids.push(det.children[k]);
    for (var m = 0; m < kids.length; m++) d.appendChild(kids[m]);
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
    det.parentNode.appendChild(d);
    sum.addEventListener('click', function (e) { e.preventDefault(); d.showModal(); });
  })(dets[i]);
})();

// V2.60 Overtime: total minit dikira dari masa mula/tamat. Pelayan tetap kira semula semasa hantar.
(function () {
  var s = document.querySelector('[data-cl="start"]');
  var e = document.querySelector('[data-cl="end"]');
  var o = document.querySelector('[data-cl="out"]');
  if (!s || !e || !o) return;
  function mins(v) { var m = /^(\d\d):(\d\d)$/.exec(v); return m ? parseInt(m[1], 10) * 60 + parseInt(m[2], 10) : null; }
  function upd() {
    var a = mins(s.value), b = mins(e.value);
    if (a === null || b === null) { o.textContent = '-'; return; }
    var d = b - a;
    o.textContent = d > 0 && d <= 960 ? d + ' minit (' + Math.floor(d / 60) + 'j ' + (d % 60) + 'm)' : 'Masa tamat mesti selepas masa mula (maksimum 16 jam)';
  }
  s.addEventListener('input', upd); e.addEventListener('input', upd); upd();
})();

// V2.61 Resit claim: kecilkan gambar kamera (maks 1600px, JPEG) sebelum muat naik supaya cepat dan muat had pelayan.
// Jika pelayar tidak menyokong, fail asal dihantar (pelayan tetap semak saiz 6 MB dan jenis sebenar).
(function () {
  var inp = document.querySelector('[data-fm-receipt]');
  if (!inp || !window.createImageBitmap || !window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) return;
  inp.addEventListener('change', function () {
    var f = inp.files && inp.files[0];
    if (!f || f.type.indexOf('image/') !== 0) return;
    createImageBitmap(f).then(function (bmp) {
      var k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(bmp.width * k)); c.height = Math.max(1, Math.round(bmp.height * k));
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      c.toBlob(function (b) {
        if (!b || b.size >= f.size) return;
        var dt = new DataTransfer();
        dt.items.add(new File([b], 'resit.jpg', { type: 'image/jpeg' }));
        inp.files = dt.files;
      }, 'image/jpeg', 0.82);
    }).catch(function () {});
  });
})();

// V2.62 Pop-up resit claim atas senarai: butang [data-fm-open] buka <dialog>; gambar dimuat ketika dibuka sahaja.
(function () {
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;
    var o = t.closest('[data-fm-open]');
    if (o) {
      var d = document.getElementById(o.getAttribute('data-fm-open'));
      if (!d || typeof d.showModal !== 'function') { if (o.getAttribute('href')) { window.location.href = o.getAttribute('href'); return; } window.location.href = 'claim.php?' + (o.getAttribute('data-fm-open').indexOf('img-') === 0 ? 'receipt=' : 'id=') + o.getAttribute('data-fm-open').replace(/^(rc|img)-/, ''); return; }
      var img = d.querySelector('img[data-src]');
      if (img && !img.getAttribute('src')) img.setAttribute('src', img.getAttribute('data-src'));
      if (o.tagName === 'A') e.preventDefault();
      d.showModal();
      return;
    }
    var c = t.closest('[data-fm-close]');
    if (c) { var dlg = c.closest('dialog'); if (dlg) dlg.close(); return; }
    if (t.tagName === 'DIALOG' && t.classList.contains('fm-rc-modal')) t.close();
  });
})();

// V2.67 Edit invois (owner): jumlah invois, dibayar dan baki dikira semula terus bila upah / harga item / amaun bayaran diubah.
// Jika hanya satu bayaran dan ia sama dengan jumlah asal, amaun bayaran mengikut jumlah baharu.
(function () {
  var forms = document.querySelectorAll('form[data-fm-edtotal]');
  function sen(v) { v = String(v || '').replace(/,/g, '').trim(); return /^\d{1,7}(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 100) : 0; }
  function rm(n) { return 'RM ' + (n / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  for (var i = 0; i < forms.length; i++) (function (f) {
    var extra = parseInt(f.getAttribute('data-extra') || '0', 10) || 0;
    var labour = f.querySelector('input[name="labour"]');
    var units = f.querySelectorAll('input[data-qty]');
    var amts = f.querySelectorAll('input[data-sign]');
    function total() {
      var t = extra + sen(labour && labour.value);
      for (var k = 0; k < units.length; k++) t += sen(units[k].value) * (parseInt(units[k].getAttribute('data-qty'), 10) || 0);
      return t;
    }
    function paid() {
      var p = 0;
      for (var k = 0; k < amts.length; k++) p += sen(amts[k].value) * (amts[k].getAttribute('data-sign') === '-1' ? -1 : 1);
      return p;
    }
    var lastTotal = total(), lastPaid = paid();
    var single = amts.length === 1 && amts[0].getAttribute('data-sign') !== '-1' && lastTotal === lastPaid;
    function show() {
      var t = total(), p = paid();
      var a = f.querySelector('[data-fm-ed-total]'), b = f.querySelector('[data-fm-ed-paid]'), c = f.querySelector('[data-fm-ed-baki]');
      if (a) a.textContent = rm(t);
      if (b) b.textContent = rm(p);
      if (c) { c.textContent = rm(t - p); c.className = (t - p) === 0 ? 'fm-ed-ok' : 'fm-ed-bad'; }
    }
    function onPrice() {
      if (single) amts[0].value = (total() / 100).toFixed(2);
      show();
    }
    if (labour) labour.addEventListener('input', onPrice);
    for (var k = 0; k < units.length; k++) units[k].addEventListener('input', onPrice);
    for (var m = 0; m < amts.length; m++) amts[m].addEventListener('input', function () { single = false; show(); });
    show();
  })(forms[i]);
})();

// V2.77 Opay: harga item boleh diubah dan Jumlah item dikira semula terus (harga x qty setiap baris).
(function () {
  var forms = document.querySelectorAll('form[data-fm-postotal]');
  function sen(v) { v = String(v || '').replace(/,/g, '').trim(); return /^\d{1,8}(\.\d{1,2})?$/.test(v) ? Math.round(parseFloat(v) * 100) : 0; }
  function rm(n) { return 'RM ' + (n / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  for (var i = 0; i < forms.length; i++) (function (f) {
    var out = f.querySelector('[data-fm-possum]');
    var rows = f.querySelectorAll('tr[data-fm-pr]');
    if (!out || !rows.length) return;
    function calc() {
      var t = 0;
      for (var k = 0; k < rows.length; k++) {
        var q = rows[k].querySelector('input[data-fm-uq]'), p = rows[k].querySelector('input[data-fm-up]');
        var qty = q ? (parseInt(q.value, 10) || 0) : 0;
        var price = p ? sen(p.value) : sen((rows[k].querySelector('td.num:last-of-type') || {}).textContent);
        t += Math.max(0, qty) * price;
      }
      out.textContent = rm(t);
    }
    f.addEventListener('input', function (e) {
      var t = e.target;
      if (t && t.matches && (t.matches('input[data-fm-up]') || t.matches('input[data-fm-uq]'))) calc();
    });
  })(forms[i]);
})();

// V2.86 Opay: tukar Waranti baris troli terus disimpan (hantar butang Kemas kini) supaya tidak hilang bila item lain ditambah.
(function () {
  var sels = document.querySelectorAll('select[data-fm-lw]');
  for (var i = 0; i < sels.length; i++) sels[i].addEventListener('change', function (e) {
    var f = e.currentTarget.form;
    if (!f) return;
    var b = f.querySelector('button[name="do"][value="update"]');
    if (b && f.requestSubmit) f.requestSubmit(b); else if (b) b.click();
  });
})();

// V2.94 Bank Receipt: pilih gambar terus hantar borang muat naik (tiada butang hantar berasingan).
(function () {
  document.addEventListener('change', function (ev) {
    var t = ev.target;
    if (!t || !t.hasAttribute || !t.hasAttribute('data-fm-autosubmit') || !t.files || !t.files.length) return;
    var form = t.closest('form');
    if (form) { t.disabled = false; form.submit(); }
  });
})();

// V2.100 Bukti bayaran: klik gambar kecil buka gambar penuh dalam pop-up di halaman sama (dialog .fm-rc-modal; Tutup/klik luar ditangani modul sedia ada).
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[data-fm-bank]') : null;
    if (!a) return;
    var id = a.getAttribute('data-fm-bank') || '';
    if (!/^fm-bk-[rs]\d+$/.test(id)) return;
    var d = document.getElementById(id);
    if (!d || typeof d.showModal !== 'function') return;
    e.preventDefault();
    var img = d.querySelector('img[data-src]');
    if (img && !img.getAttribute('src')) img.setAttribute('src', img.getAttribute('data-src'));
    d.showModal();
  });
})();

// V2.107 kad staf: cahaya mengikut kursor (CSSOM setProperty, dibenarkan CSP). Tanpa gerakan kursor = hanya kesan CSS hover.
(function () {
  document.addEventListener('pointermove', function (ev) {
    var c = ev.target && ev.target.closest ? ev.target.closest('.fm-staff-card,.fm-mini,.fm-kpi') : null;
    if (!c) return;
    var r = c.getBoundingClientRect();
    c.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
    c.style.setProperty('--my', (ev.clientY - r.top) + 'px');
  }, { passive: true });
})();

// V2.137 countdown baki waranti: bergerak setiap saat (baki dari pelayan semasa halaman dimuat, tidak bergantung jam peranti).
(function () {
  var els = document.querySelectorAll('[data-fm-cd]');
  if (!els.length) return;
  var t0 = Date.now(), pad = function (n) { return n < 10 ? '0' + n : '' + n; };
  function tick() {
    var el0 = (Date.now() - t0) / 1000;
    for (var i = 0; i < els.length; i++) {
      var s = Math.max(0, Math.floor((parseInt(els[i].getAttribute('data-fm-cd'), 10) || 0) - el0));
      els[i].textContent = Math.floor(s / 86400) + 'h ' + pad(Math.floor(s % 86400 / 3600)) + 'j ' + pad(Math.floor(s % 3600 / 60)) + 'm ' + pad(s % 60) + 's';
    }
  }
  tick();
  setInterval(tick, 1000);
})();

// V2.140 had point technician: "Langkau had point" membuka nama technician yang penuh dalam dropdown (owner/admin sahaja).
(function () {
  var boxes = document.querySelectorAll('input[name="cap_override"]');
  Array.prototype.forEach.call(boxes, function (box) {
    var form = box.form;
    if (!form) return;
    var sel = form.querySelector('select[name="assigned_to"]');
    if (!sel) return;
    function sync() {
      Array.prototype.forEach.call(sel.options, function (o) {
        if (o.getAttribute('data-full') === '1') { o.disabled = !box.checked; o.hidden = !box.checked; }
      });
    }
    box.addEventListener('change', sync);
    sync();
  });
})();

// V2.151 Cuti staf: jumlah hari dikira dari tarikh mula/akhir. Pelayan tetap kira semula semasa hantar.
(function () {
  var s = document.querySelector('[data-lv="start"]');
  var e = document.querySelector('[data-lv="end"]');
  var o = document.querySelector('[data-lv="out"]');
  if (!s || !e || !o) return;
  function parse(v) { var m = /^(\d{4})-(\d\d)-(\d\d)$/.exec(v); return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) : null; }
  function upd() {
    var a = parse(s.value), b = parse(e.value);
    if (a === null || b === null) { o.value = ''; return; }
    var d = Math.round((b - a) / 86400000) + 1, ok = d >= 1, n = d;
    if (ok && o.dataset.lvOff) { // tolak hari rehat dan cuti umum staf ini (pelayan kira semula semasa hantar)
      var off = {}; o.dataset.lvOff.split(',').forEach(function (x) { off[x] = 1; });
      n = 0; for (var i = 0; i < d && i < 400; i++) { if (!off[new Date(a + i * 86400000).toISOString().slice(0, 10)]) n++; }
    }
    o.value = !ok ? 'Tarikh akhir tidak sah' : n + ' hari';
    if (d >= 1 && s.value && !e.min) e.min = s.value;
  }
  s.addEventListener('change', function () { if (s.value) e.min = s.value; upd(); });
  e.addEventListener('change', upd);
  upd();
})();

// V2.165 Pembelian / Perbelanjaan: Pembekal hanya papar senarai untuk kategori yang dipilih.
Array.prototype.forEach.call(document.querySelectorAll('select[data-fm-cat]'), function (cat) {
  var form = cat.closest('form');
  var sup = form ? form.querySelector('select[data-fm-sup]') : null;
  if (!sup) return;
  var all = Array.prototype.slice.call(sup.options).filter(function (o) { return o.value !== ''; }).map(function (o) { return { v: o.value, c: o.getAttribute('data-cat') }; });
  function build() {
    var keep = sup.value, c = cat.value, ok = false;
    while (sup.options.length) sup.remove(0);
    var first = document.createElement('option');
    first.value = ''; first.textContent = c === '' ? 'Pilih kategori dahulu' : 'Pilih pembekal';
    sup.appendChild(first);
    all.forEach(function (x) {
      if (x.c !== c) return;
      var o = document.createElement('option');
      o.value = x.v; o.setAttribute('data-cat', x.c); o.textContent = x.v;
      if (x.v === keep) { o.selected = true; ok = true; }
      sup.appendChild(o);
    });
    if (!ok) sup.value = '';
  }
  cat.addEventListener('change', build);
  build();
});

// V2.173 Payment Voucher: pratonton langsung + jumlah dalam perkataan (Inggeris) dari Amount.
(function () {
  var root = document.querySelector('[data-fm-pv]');
  if (!root) return;
  var ones = ['Zero','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
  var tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
  function below(n) {
    var h = '';
    if (n >= 100) { h = ones[Math.floor(n / 100)] + ' Hundred'; n %= 100; if (!n) return h; h += ' '; }
    if (n < 20) return h + ones[n];
    return h + tens[Math.floor(n / 10)] + (n % 10 ? ' ' + ones[n % 10] : '');
  }
  function conv(n) {
    if (n === 0) return 'Zero';
    var out = [], d = [[1e9, 'Billion'], [1e6, 'Million'], [1e3, 'Thousand']];
    d.forEach(function (x) { if (n >= x[0]) { out.push(below(Math.floor(n / x[0])) + ' ' + x[1]); n %= x[0]; } });
    if (n > 0) out.push(below(n));
    return out.join(' ');
  }
  function words(sen) {
    var rm = Math.floor(sen / 100), c = sen % 100;
    return ((rm > 0 || c === 0 ? conv(rm) + ' Ringgit' : '') + (c > 0 ? (rm > 0 ? ' And ' : '') + conv(c) + ' Sen' : '')).trim() + ' Only';
  }
  function out(k, v, dash) {
    Array.prototype.forEach.call(root.querySelectorAll('[data-fm-pv-out="' + k + '"]'), function (el) { el.textContent = v !== '' ? v : (dash ? '-' : ''); });
  }
  function val(k) { var el = root.querySelector('[data-fm-pv-in="' + k + '"]'); return el ? el.value : ''; }
  var wordsEl = root.querySelector('[data-fm-pv-in="words"]');
  function sync(k) {
    var v = val(k);
    if (k === 'date') { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v); out('date', m ? m[3] + '/' + m[2] + '/' + m[1] : '', false); return; }
    if (k === 'amount') {
      var t = v.replace(/,/g, '').trim(), ok = /^\d{1,8}(\.\d{1,2})?$/.test(t), sen = ok ? Math.round(parseFloat(t) * 100) : 0;
      out('amount', 'RM ' + (sen / 100).toFixed(2), false);
      if (wordsEl && !wordsEl.dataset.touched) { wordsEl.value = ok && sen > 0 ? words(sen) : ''; out('words', wordsEl.value, true); }
      return;
    }
    out(k, v, ['pv_no', 'branch'].indexOf(k) < 0);
  }
  Array.prototype.forEach.call(root.querySelectorAll('form'), function (f) { f.addEventListener('submit', function (e) { if (!f.querySelector('[name=do]')) e.preventDefault(); }); });
  if (wordsEl) wordsEl.addEventListener('input', function () { wordsEl.dataset.touched = '1'; });
  Array.prototype.forEach.call(root.querySelectorAll('[data-fm-pv-in]'), function (el) {
    var k = el.getAttribute('data-fm-pv-in');
    el.addEventListener('input', function () { sync(k); });
    el.addEventListener('change', function () { sync(k); });
  });
})();

// V2.181 Pop-up yang perlu terbuka semula selepas ralat borang (cth. Cash Deposit owner).
(function () {
  var ds = document.querySelectorAll('dialog[data-fm-showopen]');
  for (var i = 0; i < ds.length; i++) { if (typeof ds[i].showModal === 'function' && !ds[i].open) ds[i].showModal(); }
})();

// V2.185 Kedatangan saya: kamera selfie + GPS, kemudian hantar borang biasa (CSP tidak benarkan fetch).
(function () {
  var box = document.querySelector('[data-fm-clock]');
  if (!box) return;
  var form = box.querySelector('[data-fm-clock-form]');
  var video = box.querySelector('[data-fm-clock-video]');
  var canvas = box.querySelector('[data-fm-clock-canvas]');
  var shot = box.querySelector('[data-fm-clock-shot]');
  var camMsg = box.querySelector('[data-fm-clock-cam-msg]');
  var locEl = box.querySelector('[data-fm-clock-loc]');
  var radius = parseInt(box.getAttribute('data-radius'), 10) || 0;
  var pos = null, photo = '', stream = null;
  function loc(t, ok) { locEl.textContent = t; locEl.className = 'fm-clock-loc' + (ok === true ? ' is-ok' : ok === false ? ' is-bad' : ''); }
  function gps() {
    if (!navigator.geolocation) { loc('Lokasi: pelayar tidak menyokong GPS.', false); return; }
    loc('Lokasi: mencari GPS...');
    navigator.geolocation.getCurrentPosition(function (p) {
      pos = { lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy, at: Date.now() };
      loc('GPS: ' + pos.lat.toFixed(6) + ', ' + pos.lng.toFixed(6) + ' (±' + Math.round(pos.acc) + 'm). Jarak dari cawangan disemak semasa tekan butang (had ' + radius + 'm).', pos.acc <= 100);
    }, function (e) {
      pos = null;
      loc('Lokasi gagal: ' + (e && e.code === 1 ? 'kebenaran lokasi ditolak. Benarkan lokasi untuk laman ini.' : 'tidak dapat GPS. Cuba lagi.'), false);
    }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
  }
  function cam() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { camMsg.textContent = 'Kamera tidak disokong pelayar ini.'; return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } }, audio: false }).then(function (s) {
      stream = s; video.srcObject = s; video.hidden = false; shot.hidden = true; camMsg.textContent = 'Kamera sedia. Tekan Ambil gambar.';
    }, function () { camMsg.textContent = 'Kamera ditolak. Benarkan kamera untuk laman ini, kemudian tekan Ambil gambar.'; });
  }
  function snap() {
    if (!stream || !video.videoWidth) { cam(); return false; }
    var w = 480, h = Math.round(w * video.videoHeight / video.videoWidth);
    canvas.width = w; canvas.height = h;
    canvas.getContext('2d').drawImage(video, 0, 0, w, h);
    photo = canvas.toDataURL('image/jpeg', 0.7);
    shot.src = photo; shot.hidden = false; video.hidden = true; camMsg.textContent = 'Gambar diambil. Tekan Ambil gambar untuk ambil semula.';
    return true;
  }
  box.querySelector('[data-fm-clock-snap]').addEventListener('click', function () {
    if (!shot.hidden) { shot.hidden = true; video.hidden = false; photo = ''; if (!stream) cam(); return; }
    snap();
  });
  box.querySelector('[data-fm-clock-gps]').addEventListener('click', gps);
  var btns = box.querySelectorAll('[data-fm-clock-act]');
  for (var i = 0; i < btns.length; i++) btns[i].addEventListener('click', function () {
    var b = this;
    if (!pos) { loc('Lokasi: belum diperoleh. Tekan Muat semula lokasi.', false); gps(); return; }
    if (b.getAttribute('data-photo') === '1' && !photo && !snap()) { camMsg.textContent = 'Ambil gambar selfie dahulu.'; return; }
    form.elements.kind.value = b.getAttribute('data-fm-clock-act');
    form.elements.lat.value = pos.lat.toFixed(6); form.elements.lng.value = pos.lng.toFixed(6); form.elements.acc.value = String(Math.round(pos.acc));
    form.elements.photo.value = b.getAttribute('data-photo') === '1' ? photo : '';
    for (var j = 0; j < btns.length; j++) btns[j].disabled = true;
    form.submit();
  });
  var t = box.querySelector('[data-fm-clock-time]');
  setInterval(function () { var d = new Date(); t.textContent = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }, 20000);
  cam(); gps();
})();

// V2.192 Jejak lokasi staf: selepas Check In hingga Check Out, hantar lokasi mengikut sela yang ditetapkan owner.
// Semakan status tanpa lokasi dahulu supaya pelayar tidak minta kebenaran lokasi sebelum staf Check In.
(function () {
  var el = document.querySelector('[data-fm-track]');
  if (!el || !window.fetch || !navigator.geolocation) return;
  var csrf = el.getAttribute('data-csrf') || '';
  var iv = 5, working = null, lastSent = 0, lastCheck = 0, busy = false;
  function post(f) {
    f.append('ping', '1'); f.append('csrf', csrf);
    return fetch('attendance.php', { method: 'POST', body: f, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) { return r.ok ? r.json() : { tracking: false }; });
  }
  function reply(d) { working = !!(d && d.tracking); if (d && d.interval_min) iv = d.interval_min; if (working && d && !d.probe) lastSent = Date.now(); }
  function tick(force) {
    if (busy || document.visibilityState !== 'visible') return;
    var now = Date.now();
    if (!working && !force && now - lastCheck < 5 * 60000) return;
    if (working && !force && now - lastSent < iv * 60000 - 5000) return;
    busy = true; lastCheck = now;
    var done = function () { busy = false; };
    if (!working) { post(new FormData()).then(function (d) { reply(d); if (working) { busy = false; tick(true); } else done(); }).catch(done); return; }
    navigator.geolocation.getCurrentPosition(function (p) {
      var f = new FormData(); f.append('lat', String(p.coords.latitude)); f.append('lng', String(p.coords.longitude)); f.append('acc', String(p.coords.accuracy || 0));
      post(f).then(reply).catch(function () {}).then(done);
    }, done, { enableHighAccuracy: true, timeout: 25000, maximumAge: 60000 });
  }
  setInterval(function () { tick(false); }, 30000);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') tick(false); });
  tick(true);
})();

// V2.202: papan kehadiran muat semula sendiri setiap N saat selagi tab kelihatan dan tiada dialog dibuka.
(function () {
  var el = document.querySelector('[data-fm-reload]');
  if (!el) return;
  var sec = parseInt(el.getAttribute('data-fm-reload'), 10);
  if (!(sec >= 15 && sec <= 600)) return;
  setInterval(function () {
    if (document.visibilityState !== 'visible' || document.querySelector('dialog[open]')) return;
    var q = document.activeElement; // jangan putuskan carian yang sedang ditaip
    if (q && q.type === 'search') { if (q.value !== q.defaultValue) return; try { sessionStorage.setItem('fmAutoFocus', q.name); } catch (e) {} }
    window.location.reload();
  }, sec * 1000);
})();

// V2.203: kotak carian [data-fm-search=ID] menapis baris jadual ikut teks (tanpa JS, jadual penuh kekal).
(function () {
  var box = document.querySelector('input[data-fm-search]');
  if (!box) return;
  var tbl = document.getElementById(box.getAttribute('data-fm-search'));
  if (!tbl) return;
  box.addEventListener('input', function () {
    var q = box.value.trim().toLowerCase();
    var rows = tbl.querySelectorAll('tbody tr, [data-fm-g]');
    for (var i = 0; i < rows.length; i++) rows[i].hidden = q !== '' && rows[i].textContent.toLowerCase().indexOf(q) === -1;
  });
})();

// V2.204: butang tapis [data-fm-chip] menapis kad [data-fm-g] (mengandungi token) tanpa muat semula.
(function () {
  var chips = document.querySelectorAll('[data-fm-chip]');
  if (!chips.length) return;
  var cards = document.querySelectorAll('[data-fm-g]');
  for (var i = 0; i < chips.length; i++) chips[i].addEventListener('click', function () {
    var k = this.getAttribute('data-fm-chip');
    for (var a = 0; a < chips.length; a++) chips[a].classList.toggle('fm-chip-on', chips[a] === this);
    for (var b = 0; b < cards.length; b++) cards[b].hidden = k !== 'all' && (' ' + cards[b].getAttribute('data-fm-g') + ' ').indexOf(' ' + k + ' ') === -1;
  });
})();

// V2.228 graf dan bar laporan: CSP menyekat atribut style, jadi nilai dalam data-fm-style dipasang di sini (sifat yang dibenarkan sahaja).
(function () {
  var ok = { width: 1, height: 1, left: 1, background: 1, color: 1, display: 1, flex: 1, gap: 1, 'flex-direction': 1, 'flex-wrap': 1, 'justify-content': 1, 'align-items': 1, 'grid-template-columns': 1, 'text-align': 1, 'font-size': 1, 'margin-top': 1 };
  var els = document.querySelectorAll('[data-fm-style]');
  for (var i = 0; i < els.length; i++) {
    var parts = els[i].getAttribute('data-fm-style').split(';');
    for (var j = 0; j < parts.length; j++) {
      var c = parts[j].indexOf(':'), k = parts[j].slice(0, c).trim(), v = parts[j].slice(c + 1).trim();
      if (c > 0 && ok[k] === 1 && !/url\(/i.test(v)) els[i].style.setProperty(k, v);
    }
  }
})();

// V2.228: sidebar boleh dikecilkan kepada ikon sahaja. Pilihan disimpan dalam kuki fm_sb supaya server terus memaparkan keadaan yang betul (tiada kelipan).
(function () {
  var btn = document.querySelector('[data-fm-collapse]');
  var shell = document.querySelector('.fm-shell');
  if (!btn || !shell) return;
  function set(on) {
    shell.classList.toggle('is-collapsed', on);
    btn.setAttribute('aria-expanded', on ? 'false' : 'true');
    btn.setAttribute('aria-label', on ? 'Besarkan sidebar' : 'Kecilkan sidebar');
    document.cookie = 'fm_sb=' + (on ? '1' : '0') + '; path=/; max-age=31536000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    if (on) { var m = shell.querySelector('details.fm-menu'); if (m) m.open = true; }
  }
  btn.addEventListener('click', function () { set(!shell.classList.contains('is-collapsed')); });
  // Dalam mod ikon, klik menu induk (ada submenu) membesarkan sidebar dan membuka submenunya.
  shell.addEventListener('click', function (e) {
    if (!shell.classList.contains('is-collapsed')) return;
    var s = e.target.closest ? e.target.closest('details.fm-inventory-menu>summary') : null;
    if (!s) return;
    e.preventDefault();
    s.parentNode.open = true;
    set(false);
  });
  if (shell.classList.contains('is-collapsed')) btn.setAttribute('aria-label', 'Besarkan sidebar');
})();

// Caruman KWSP/PERKESO/SIP: kira semula terus bila gaji pokok / elaun diubah (mod edit profil staf).
(function () {
  var box = document.getElementById('fm-cr');
  if (!box || !box.getAttribute('data-fm-calc')) return;
  var form = box.closest('form'); if (!form) return;
  var f = { s: form.elements.salary, a: form.elements.allowance, aa: form.elements.attendance_allowance };
  var t = null;
  function go() {
    clearTimeout(t);
    t = setTimeout(function () {
      var q = 'staff.php?u=' + encodeURIComponent(box.getAttribute('data-fm-calc')) + '&calc=1';
      ['s', 'a', 'aa'].forEach(function (k) { q += '&' + k + '=' + encodeURIComponent(f[k] ? f[k].value : ''); });
      var off = []; ['epf', 'socso', 'eis', 'lindung'].forEach(function (k) { var c = form.elements['co_' + k]; if (c && !c.checked) off.push(k); }); q += '&off=' + off.join(',');
      box.querySelectorAll('.fm-pv-ca').forEach(function (i) { if (i.value.trim() !== '' && i.value.trim() !== i.getAttribute('data-auto')) q += '&' + i.name + '=' + encodeURIComponent(i.value.trim()); });
      fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (h) {
        if (h && box.parentNode) { var d = document.createElement('div'); d.innerHTML = h; var n = d.firstChild; box.parentNode.replaceChild(n, box); box = n; }
      }).catch(function () {});
    }, 150);
  }
  ['s', 'a', 'aa'].forEach(function (k) { if (f[k]) { f[k].addEventListener('input', go); f[k].addEventListener('change', go); } });
  ['epf', 'socso', 'eis', 'lindung'].forEach(function (k) { var c = form.elements['co_' + k]; if (c) c.addEventListener('change', go); });
})();
/* V2.258 edit sebaris jadual Kehadiran bulanan */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-fm-rowedit],[data-fm-rowcancel]');
    if (!b) return;
    var tr = b.closest('tr');
    if (!tr) return;
    var on = b.hasAttribute('data-fm-rowedit');
    tr.classList.toggle('is-editing', on);
    if (on) { var i = tr.querySelector('.fm-mb-ti'); if (i) i.focus(); }
    else tr.querySelectorAll('.fm-mb-ti').forEach(function (x) { x.value = x.defaultValue; });
  });
})();

/* Kadar gaji: Bulanan = dropdown tangga gaji, lain-lain = input kadar */
document.addEventListener('change', function (e) {
  var t = e.target;
  if (!t || t.name !== 'pay_type' || !t.form) return;
  var sel = t.form.querySelector('[data-fm-ratesel]'), inp = t.form.querySelector('[data-fm-rateinp]');
  if (!sel || !inp) return;
  var m = t.value === 'monthly';
  sel.hidden = !m; sel.disabled = !m; inp.hidden = m; inp.disabled = m; inp.required = !m;
});

/* V2.312 profil staf: butang "+ Tingkat" membuka baris tingkat imbuhan seterusnya (maksimum 5) */
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('[data-fm-imb-more]') : null;
  if (!b) return;
  var box = b.closest('.fm-pv-imb'), nx = box ? box.querySelector('.fm-imb-t[hidden]') : null;
  if (nx) nx.hidden = false;
  if (!box || !box.querySelector('.fm-imb-t[hidden]')) b.hidden = true;
});

/* V2.322: butang Salin pautan (data-fm-copy = id input). */
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('[data-fm-copy]') : null;
  if (!b) return;
  var inp = document.getElementById(b.getAttribute('data-fm-copy'));
  if (!inp) return;
  inp.select();
  var done = function () { var t = b.textContent; b.textContent = 'Disalin'; setTimeout(function () { b.textContent = t; }, 1500); };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(inp.value).then(done, function () { try { document.execCommand('copy'); done(); } catch (x) {} });
  else { try { document.execCommand('copy'); done(); } catch (x) {} }
});

// Tanda semua: kotak di kepala jadual menanda/nyahtanda semua kotak ids[] dalam jadual yang sama.
(function () {
  document.querySelectorAll('[data-fm-checkall]').forEach(function (all) {
    all.addEventListener('change', function () {
      var t = all.closest('table');
      if (!t) return;
      t.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = all.checked; });
    });
  });
  document.querySelectorAll('[data-fm-rules]').forEach(function (f) {
    f.querySelectorAll('[data-fm-rules-edit]').forEach(function (b) {
      b.addEventListener('click', function () {
        var on = f.classList.toggle('is-edit');
        if (!on) f.reset();
        else { var i = f.querySelector('input.fm-re'); if (i) i.focus(); }
      });
    });
  });
})();
