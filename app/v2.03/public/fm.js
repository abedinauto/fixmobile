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
    var go = function () { if (f.requestSubmit) f.requestSubmit(); else f.submit(); };
    var sels = f.querySelectorAll('select');
    for (var j = 0; j < sels.length; j++) sels[j].addEventListener('change', go);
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
  var b = document.querySelector('[data-fm-print]');
  if (!b) return;
  b.hidden = false;
  b.addEventListener('click', function () { window.print(); });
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

// V2.18.3 Item baru: pratonton kod item (SKU) auto = 3 huruf brand + perkataan nama item. Pelayan jana yang sebenar (tambah -2 jika sudah wujud).
(function () {
  var sku = document.querySelector('[data-fm-sku]'), nm = document.querySelector('[data-fm-sku-name]'), br = document.querySelector('[data-fm-sku-brand]');
  if (!sku || !nm || !br) return;
  var words = function (s) { return String(s).toUpperCase().split(/[^A-Z0-9]+/).filter(function (w) { return w !== ''; }); };
  function make() {
    var b = words(br.value), parts = b.length ? [b.join('').slice(0, 3)] : [], n = words(nm.value), out = '';
    for (var i = 0; i < n.length; i++) if (b.indexOf(n[i]) < 0) parts.push(n[i]);
    for (var j = 0; j < parts.length; j++) { var nx = out === '' ? parts[j] : out + '-' + parts[j]; if (nx.length > 36) break; out = nx; }
    if (out === '' && parts.length) out = parts[0].slice(0, 36);
    sku.placeholder = out === '' ? 'Auto: brand + nama' : 'Auto: ' + (out.length < 2 ? 'ITEM-' + out : out);
  }
  nm.addEventListener('input', make); br.addEventListener('input', make); make();
})();
