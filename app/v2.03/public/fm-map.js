// V2.205 Peta kehadiran (Leaflet + OpenStreetMap). Data datang dari atribut data-* sahaja (JSON); tiada gaya sebaris.
// Hanya petak peta diminta daripada tile.openstreetmap.org; koordinat staf tidak dihantar ke luar.
(function () {
  if (!window.L) return;
  var els = document.querySelectorAll('[data-fm-map]');
  function parse(el, name) { try { var v = JSON.parse(el.getAttribute(name) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function ok(n) { return typeof n === 'number' && isFinite(n); }
  for (var i = 0; i < els.length; i++) (function (el) {
    var locs = parse(el, 'data-locs'), track = parse(el, 'data-track'), live = parse(el, 'data-live');
    var map = L.map(el, { attributionControl: false, scrollWheelZoom: false });
    L.control.attribution({ prefix: 'Leaflet' }).addTo(map);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, referrerPolicy: 'origin', attribution: '&copy; OpenStreetMap' }).addTo(map);
    var pts = [];
    locs.forEach(function (l) {
      if (!ok(l.lat) || !ok(l.lng)) return;
      L.circle([l.lat, l.lng], { radius: ok(l.r) ? l.r : 100, color: '#e8b10b', weight: 2, fillOpacity: 0.12 }).bindTooltip(String(l.n || '')).addTo(map);
      pts.push([l.lat, l.lng]);
    });
    var line = [];
    track.forEach(function (p, idx) {
      if (!ok(p.lat) || !ok(p.lng)) return;
      line.push([p.lat, p.lng]); pts.push([p.lat, p.lng]);
      L.circleMarker([p.lat, p.lng], { radius: idx === 0 ? 8 : 5, color: p['in'] === false ? '#dc2626' : '#16a34a', fillOpacity: 0.9, weight: 1 }).bindTooltip(String(p.t || '')).addTo(map);
    });
    if (line.length > 1) L.polyline(line, { color: '#7c3aed', weight: 3 }).addTo(map);
    live.forEach(function (p) {
      if (!ok(p.lat) || !ok(p.lng)) return;
      L.circleMarker([p.lat, p.lng], { radius: 8, color: p['in'] === false ? '#dc2626' : '#16a34a', fillOpacity: 0.9, weight: 2 }).bindTooltip(String(p.n || '')).addTo(map);
      pts.push([p.lat, p.lng]);
    });
    if (pts.length) map.fitBounds(L.latLngBounds(pts).pad(0.2), { maxZoom: 17 }); else map.setView([4.2, 102], 6);
    var pick = el.getAttribute('data-pick'), mk = null;
    if (pick) map.on('click', function (e) {
      var f = document.getElementById(pick); if (!f) return;
      f.value = e.latlng.lat.toFixed(6) + ', ' + e.latlng.lng.toFixed(6);
      if (mk) mk.setLatLng(e.latlng); else mk = L.circleMarker(e.latlng, { radius: 9, color: "#2563eb", fillOpacity: 0.9 }).addTo(map);
    });
  })(els[i]);
})();
