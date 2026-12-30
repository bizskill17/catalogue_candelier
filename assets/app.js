'use strict';
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.from((r || document).querySelectorAll(s)); };
  /* Edit windows */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-dialog]');
    if (b) {
      var d = document.getElementById(b.dataset.dialog), v = JSON.parse(b.dataset.set || '{}');
      Object.keys(v).forEach(function (k) { var f = d.querySelector('[name="' + k + '"]'); if (f) f.value = v[k] === null ? '' : v[k]; });
      d.showModal();
    }
    if (ev.target.closest('[data-close]')) ev.target.closest('dialog').close();
  });
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-copy]'); if (!b) return;
    var f = document.getElementById(b.dataset.copy); f.select();
    var done = function () { b.textContent = 'Copied'; };
    if (navigator.clipboard) navigator.clipboard.writeText(f.value).then(done, function () { if (document.execCommand('copy')) done(); }); else if (document.execCommand('copy')) done();
  });
  $$('form[data-ask]').forEach(function (f) { f.addEventListener('submit', function (ev) { if (!confirm(f.dataset.ask)) ev.preventDefault(); }); });

  /* Short message at the bottom of the screen */
  var note = document.createElement('p'), hide = 0; note.className = 'toast'; note.hidden = true; note.setAttribute('role', 'status'); document.body.append(note);
  function tell(text, bad, stay) { note.textContent = text; note.classList.toggle('bad', !!bad); note.hidden = false; clearTimeout(hide); if (!stay) hide = setTimeout(function () { note.hidden = true; }, bad ? 8000 : 3000); }

  /* Share a PDF: the phone or Windows shows its own list (WhatsApp, email ...) */
  var ready = null, busy = false;
  function keep(file, text) { var a = document.createElement('a'); a.href = URL.createObjectURL(file); a.download = file.name; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000); tell(text + ' The PDF is downloaded, so attach it in WhatsApp or email.', true); }
  function send(file, href) {
    if (!navigator.canShare || !navigator.canShare({ files: [file] })) { keep(file, 'This browser cannot share files.'); return; }
    var again = ready && ready.href === href; ready = null;
    navigator.share({ files: [file], title: file.name.replace(/\.pdf$/, '') }).then(function () { note.hidden = true; }, function (err) {
      if (err.name === 'AbortError') note.hidden = true;
      else if (err.name === 'NotAllowedError' && !again) { ready = { href: href, file: file }; tell('The PDF is ready. Click Share again.', false, true); }      // it took too long for the browser to connect it with the click
      else keep(file, 'Sharing did not open.');
    });
  }
  function share(href, title) {
    if (busy) return;
    if (ready && ready.href === href) { send(ready.file, href); return; }
    busy = true; tell('Preparing the PDF...', false, true);
    fetch(href).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.blob(); })
      .then(function (d) { busy = false; send(new File([d], (title.replace(/[^A-Za-z0-9_-]+/g, ' ').trim() || 'Catalogue') + '.pdf', { type: 'application/pdf' }), href); })
      .catch(function () { busy = false; tell('The PDF could not be made. Refresh the page and try again.', true); });
  }
  document.addEventListener('click', function (ev) { var b = ev.target.closest('[data-share]'); if (b) share(b.dataset.share, b.dataset.title); });

  /* Mouse on a picture (Pending and category pages): a bigger one opens beside the card. Not for touch screens. */
  var big = null, soon = 0;
  function bigOff() { clearTimeout(soon); if (big) big.hidden = true; }
  function bigOn(pic) {
    var img = $('img', pic), r = pic.closest('.card').getBoundingClientRect(), W = document.documentElement.clientWidth, H = window.innerHeight, w = Math.min(420, H - 16);
    if (!img || !img.naturalWidth || !pic.isConnected) return;
    var left = r.right + 8 + w <= W ? r.right + 8 : r.left - 8 - w; if (left < 0) return;          // no room on either side
    if (!big) { big = document.createElement('div'); big.className = 'peek'; big.hidden = true; big.setAttribute('aria-hidden', 'true'); big.append(new Image()); document.body.append(big); }
    big.firstChild.src = img.currentSrc || img.src; big.style.width = big.style.height = w + 'px'; big.style.left = left + 'px'; big.style.top = Math.max(8, Math.min(r.top, H - w - 8)) + 'px'; big.hidden = false;
  }
  if (window.matchMedia('(hover: hover)').matches) {
    document.addEventListener('mouseover', function (ev) { var p = ev.target.closest('.card:not(.tile) .pic'); if (!p || p.contains(ev.relatedTarget)) return; clearTimeout(soon); soon = setTimeout(bigOn, 120, p); });
    document.addEventListener('mouseout', function (ev) { var p = ev.target.closest('.card:not(.tile) .pic'); if (p && !p.contains(ev.relatedTarget)) bigOff(); });
    document.addEventListener('scroll', bigOff, true); document.addEventListener('click', bigOff, true); document.addEventListener('keydown', bigOff, true);
  }
  document.addEventListener('click', function (ev) { var p = ev.target.closest('.pic.still'), a = p && $('[data-view]', p.closest('.card')); if (a) a.click(); });

  /* Picture viewer: zoom with the buttons, the wheel, two fingers or a double click; drag to move */
  var V = null;
  function viewer() {
    var d = document.createElement('dialog'); d.className = 'viewer'; d.setAttribute('aria-label', 'Picture');
    d.innerHTML = '<div class="vbar"><b></b><span class="do"><button type="button" class="quiet" data-z="out" aria-label="Zoom out">\u2212</button><output>100%</output><button type="button" class="quiet" data-z="in" aria-label="Zoom in">+</button><button type="button" class="quiet" data-z="fit">Fit</button><a class="button">Download</a><button type="button" class="quiet" data-close>Close</button></span></div><div class="stage"><img alt="" draggable="false"><p>Loading...</p></div>';
    document.body.append(d);
    var stage = $('.stage', d), img = $('img', d), note = $('.stage p', d), s = 1, x = 0, y = 0, at = new Map(), gap = 0;
    function fit() { return Math.min(stage.clientWidth / img.naturalWidth, stage.clientHeight / img.naturalHeight, 1) || 1; }
    function draw() {
      var w = img.naturalWidth * s, h = img.naturalHeight * s, W = stage.clientWidth, H = stage.clientHeight;
      x = w <= W ? (W - w) / 2 : Math.min(0, Math.max(W - w, x)); y = h <= H ? (H - h) / 2 : Math.min(0, Math.max(H - h, y));
      img.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + s + ')'; $('output', d).textContent = Math.round(s * 100) + '%'; stage.classList.toggle('big', w > W + 1 || h > H + 1);
    }
    function zoom(to, px, py) {          // the point under the pointer stays where it is
      if (!img.naturalWidth) return;
      var f = fit(), n = Math.min(Math.max(4, f), Math.max(f, to)); if (px === undefined) { px = stage.clientWidth / 2; py = stage.clientHeight / 2; }
      x = px - (px - x) * n / s; y = py - (py - y) * n / s; s = n; draw();
    }
    function place(ev) { var r = stage.getBoundingClientRect(); return [ev.clientX - r.left, ev.clientY - r.top]; }
    img.addEventListener('load', function () { note.hidden = true; img.hidden = false; s = fit(); draw(); });
    img.addEventListener('error', function () { if (img.getAttribute('src')) note.textContent = 'The picture could not be opened. Close it and try again.'; });
    d.addEventListener('click', function (ev) { var b = ev.target.closest('[data-z]'); if (b) zoom(b.dataset.z === 'in' ? s * 1.4 : b.dataset.z === 'out' ? s / 1.4 : 0); });
    d.addEventListener('keydown', function (ev) { if (ev.key === '+' || ev.key === '=') zoom(s * 1.4); else if (ev.key === '-') zoom(s / 1.4); });
    stage.addEventListener('wheel', function (ev) { ev.preventDefault(); var p = place(ev); zoom(s * (ev.deltaY < 0 ? 1.2 : 1 / 1.2), p[0], p[1]); }, { passive: false });
    stage.addEventListener('dblclick', function (ev) { var p = place(ev); zoom(s > fit() * 1.05 ? 0 : Math.max(1, fit() * 2.5), p[0], p[1]); });
    stage.addEventListener('pointerdown', function (ev) { stage.setPointerCapture(ev.pointerId); at.set(ev.pointerId, place(ev)); gap = 0; });
    stage.addEventListener('pointermove', function (ev) {
      var was = at.get(ev.pointerId); if (!was) return; var now = place(ev); at.set(ev.pointerId, now);
      if (at.size === 1) { x += now[0] - was[0]; y += now[1] - was[1]; draw(); }
      else if (at.size === 2) { var p = Array.from(at.values()), g = Math.hypot(p[0][0] - p[1][0], p[0][1] - p[1][1]); if (gap) zoom(s * g / gap, (p[0][0] + p[1][0]) / 2, (p[0][1] + p[1][1]) / 2); gap = g; }
    });
    ['pointerup', 'pointercancel'].forEach(function (t) { stage.addEventListener(t, function (ev) { at.delete(ev.pointerId); gap = 0; }); });
    window.addEventListener('resize', function () { if (d.open && img.naturalWidth) zoom(s); });
    d.addEventListener('close', function () { img.removeAttribute('src'); at.clear(); });
    return { open: function (href, name) { $('b', d).textContent = name; $('a', d).href = href + '&download'; note.textContent = 'Loading...'; note.hidden = false; img.hidden = true; $('output', d).textContent = ''; d.showModal(); img.alt = name; img.src = href; } };
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('[data-view]'); if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    ev.preventDefault(); V = V || viewer(); V.open(a.getAttribute('href'), a.dataset.view);
  });

  /* Pending: each picture is saved by itself, and the page stays where it is */
  var P = $('#pending');
  if (P) {
    var full = function (f) { return f.elements.name.value.trim() !== '' && f.elements.category.value !== ''; };
    var mark = function (f) { $('.main', f).disabled = !full(f); };
    P.addEventListener('input', function (ev) { mark(ev.target.form); }); P.addEventListener('change', function (ev) { mark(ev.target.form); });
    P.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = ev.target, act = ev.submitter ? ev.submitter.value : 'save'; if (f.dataset.busy) return;
      if (act === 'delete' && !confirm('Delete this picture?')) return;
      if (act === 'save' && !full(f)) return;
      var data = new URLSearchParams(new FormData(f)); data.set('do', act); f.dataset.busy = '1'; f.classList.add('wait');
      fetch(location.href, { method: 'POST', body: data, headers: { 'X-Requested-With': 'fetch' } }).then(function (r) {
        if (r.redirected) { location.reload(); throw new Error('You are logged out. Log in again.'); }
        return r.ok ? r.json() : r.text().then(function (t) { throw new Error(t.slice(0, 200)); });
      }).then(function (d) {
        if (!d.ok) throw new Error(d.text);
        var next = f.nextElementSibling; f.remove(); tell(d.text);
        $('#left').textContent = d.left + (d.left === 1 ? ' picture' : ' pictures');
        var b = $('header nav b'); if (b) { if (d.left) b.textContent = d.left; else b.remove(); }
        if (!P.children.length) location.reload(); else if (act === 'save' && next) next.elements.name.focus({ preventScroll: true });
      }).catch(function (e) { delete f.dataset.busy; f.classList.remove('wait'); tell(e instanceof TypeError ? 'No connection. This picture is not saved. Try again.' : e.message, true); });
    });
    window.addEventListener('pageshow', function () { $$('form', P).forEach(mark); });
  }

  /* Picture grid */
  var g = $('#grid'); if (!g) return;
  var boxes = $$('input[name="ids[]"]', g), all = $('#all'), problem = $('#problem');
  var picked = function () { return boxes.filter(function (b) { return b.checked; }); };
  function show() {
    var n = picked().length;
    $('#count').textContent = n + ' selected'; all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length;
    boxes.forEach(function (b) { b.closest('.card').classList.toggle('on', b.checked); }); problem.textContent = '';
    $$('[data-pick]', g).forEach(function (b) { b.disabled = n === 0; });
  }
  all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); show(); });
  g.addEventListener('change', function (ev) { if (boxes.includes(ev.target)) show(); });
  /* Download and Share: one PDF of the selected pictures */
  var pdf = function () { return g.dataset.pdf + '&ids=' + picked().map(function (b) { return b.value; }).join(','); };
  g.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-pick]'); if (!b) return;
    if (b.dataset.pick === 'download') location.href = pdf();
    if (b.dataset.pick !== 'share') return;
    share(pdf(), g.dataset.title);
  });
  g.addEventListener('submit', function (ev) {          // only Delete sends this form
    var n = picked().length;
    if (!n || !confirm('Delete ' + n + (n === 1 ? ' picture?' : ' pictures?'))) ev.preventDefault();
  });
  window.addEventListener('pageshow', show);
})();
