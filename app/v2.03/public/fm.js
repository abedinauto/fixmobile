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
