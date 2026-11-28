/* Itinerář cesty – záložky, formulář, hledání souřadnic a mapa. */
(function () {
  'use strict';

  var map = null; // musí být nahoře: záložky volají initMap() hned při načtení

  /* ---------- záložky ---------- */
  var panes = Array.prototype.slice.call(document.querySelectorAll('[data-pane]'));
  var tabs = Array.prototype.slice.call(document.querySelectorAll('#trip-tabs [data-tab]'));
  var names = panes.map(function (p) { return p.getAttribute('data-pane'); });
  var current = null;

  function paneFromHash() {
    var h = (location.hash || '').replace('#', '');
    if (names.indexOf(h) !== -1) return h;
    if (h.indexOf('den-') === 0) return 'program';
    return null; // #pridat apod. – záložku neměň
  }

  function show(name) {
    if (!name || names.indexOf(name) === -1) name = current || 'program';
    current = name;
    panes.forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== name; });
    tabs.forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('data-tab') === name); });
    if (name === 'mapa') initMap();
  }

  if (panes.length) {
    document.documentElement.classList.add('trip-js');
    show(paneFromHash() || 'program');
    window.addEventListener('hashchange', function () {
      var p = paneFromHash();
      if (p) show(p);
    });
    tabs.forEach(function (t) {
      t.addEventListener('click', function (e) {
        e.preventDefault();
        var name = t.getAttribute('data-tab');
        history.replaceState(null, '', '#' + name);
        show(name);
      });
    });
    // odkaz na konkrétní den: po přepnutí záložky k němu doskroluj
    var h = (location.hash || '').replace('#', '');
    if (h.indexOf('den-') === 0) {
      var el = document.getElementById(h);
      if (el) el.scrollIntoView({ block: 'start' });
    }
  }

  /* ---------- formulář: pole podle typu ---------- */
  var typeSel = document.getElementById('trip-type');
  function syncType() {
    if (!typeSel) return;
    var isTip = typeSel.value === 'tip';
    document.querySelectorAll('.trip-form [data-only="tip"]').forEach(function (el) { el.hidden = !isTip; });
    document.querySelectorAll('.trip-form [data-hide="tip"]').forEach(function (el) { el.hidden = isTip; });
  }
  if (typeSel) { typeSel.addEventListener('change', syncType); syncType(); }

  /* ---------- hledání souřadnic podle místa (OpenStreetMap) ---------- */
  var geoBtn = document.getElementById('trip-geocode');
  if (geoBtn) {
    geoBtn.addEventListener('click', function () {
      var place = document.getElementById('trip-place');
      var title = document.querySelector('.trip-form input[name="title"]');
      var coords = document.getElementById('trip-coords');
      var msg = document.getElementById('trip-geocode-msg');
      var q = (place && place.value.trim()) || (title && title.value.trim()) || '';
      if (!q) { msg.textContent = 'Nejdřív vyplň Místo nebo Název.'; return; }
      msg.textContent = 'Hledám…';
      geoBtn.disabled = true;
      fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&accept-language=cs&q=' + encodeURIComponent(q))
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.length) {
            coords.value = (+res[0].lat).toFixed(5) + ', ' + (+res[0].lon).toFixed(5);
            msg.textContent = 'Nalezeno: ' + res[0].display_name;
          } else {
            msg.textContent = 'Nic jsem nenašla. Zkus přesnější název, nebo vlož odkaz z Google Map.';
          }
        })
        .catch(function () { msg.textContent = 'Hledání se nepovedlo. Zkus to znovu, nebo vlož souřadnice ručně.'; })
        .then(function () { geoBtn.disabled = false; });
    });
  }

  /* ---------- mapa ---------- */
  function initMap() {
    var box = document.getElementById('trip-map');
    if (!box || typeof L === 'undefined') return;
    if (map) { map.invalidateSize(); return; }

    var points = window.HD_TRIP_POINTS || [];
    map = L.map(box, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; přispěvatelé OpenStreetMap'
    }).addTo(map);
    map.on('click', function () { map.scrollWheelZoom.enable(); });

    var layers = { plan: L.layerGroup(), tip: L.layerGroup(), stay: L.layerGroup() };
    var bounds = [];
    points.forEach(function (p) {
      var icon = L.divIcon({ className: 'trip-pin trip-pin-' + p.type, html: '<span></span>', iconSize: [34, 34], iconAnchor: [17, 17] });
      var m = L.marker([p.lat, p.lng], { icon: icon, title: p.title });
      m.on('add', function () { // emoji vkládáme jako text, ne HTML
        var s = m.getElement() && m.getElement().querySelector('span');
        if (s) s.textContent = p.icon;
      });

      var pop = document.createElement('div');
      var b = document.createElement('strong'); b.textContent = p.title; pop.appendChild(b);
      [p.when, p.place].forEach(function (line) {
        if (!line) return;
        var d = document.createElement('div'); d.textContent = line; pop.appendChild(d);
      });
      if (p.url && /^https?:\/\//i.test(p.url)) {
        var a = document.createElement('a');
        a.href = p.url; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = 'Otevřít odkaz';
        pop.appendChild(a);
      }
      m.bindPopup(pop);
      (layers[p.type] || layers.plan).addLayer(m);
      bounds.push([p.lat, p.lng]);
    });

    Object.keys(layers).forEach(function (k) { layers[k].addTo(map); });
    function fit() {
      map.invalidateSize();
      if (bounds.length) map.fitBounds(bounds, { padding: [40, 40], maxZoom: 13 });
      else map.setView([30, 15], 2); // zatím nic na mapě – ukaž svět
    }
    fit();
    setTimeout(fit, 150); // po dokreslení záložky znovu, ať nic neuteče za okraj

    document.querySelectorAll('.trip-map-legend input[data-layer]').forEach(function (cb) {
      cb.addEventListener('change', function () {
        var l = layers[cb.getAttribute('data-layer')];
        if (!l) return;
        if (cb.checked) l.addTo(map); else map.removeLayer(l);
      });
    });
  }
})();
