'use strict';
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.from((r || document).querySelectorAll(s)); };
  /* Phone: the menu slides in from the left */
  var side = $('#side'), burger = $('.burger');
  if (side) {
    var slide = function (on) { side.classList.toggle('open', on); burger.setAttribute('aria-expanded', on); };
    burger.addEventListener('click', function (ev) { ev.stopPropagation(); slide(!side.classList.contains('open')); if (side.classList.contains('open')) $('nav a', side).focus({ preventScroll: true }); });
    document.addEventListener('click', function (ev) { if (side.classList.contains('open') && !side.contains(ev.target)) { ev.preventDefault(); ev.stopPropagation(); slide(false); } }, true);
    $('.shut', side).addEventListener('click', function () { slide(false); burger.focus(); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && side.classList.contains('open')) { slide(false); burger.focus(); } });
    window.addEventListener('pageshow', function () { slide(false); });
  }
  /* Search in a list of categories. Enter ticks the first one that is shown. */
  function sift(f) {
    var words = f.value.toLowerCase().trim().split(/\s+/), box = f.previousElementSibling, any = false;
    $$('label', box).forEach(function (l) { var t = l.textContent.toLowerCase(), ok = words.every(function (w) { return t.includes(w); }); l.hidden = !ok; any = any || ok; });
    $('.none', box).hidden = any;
  }
  document.addEventListener('input', function (ev) { if (ev.target.type === 'search') sift(ev.target); });
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || ev.target.type !== 'search') return;
    ev.preventDefault(); if (ev.target.value.trim() === '') return;
    var l = $('label:not([hidden])', ev.target.previousElementSibling); if (l) l.click(); ev.target.value = ''; sift(ev.target);
  });
  /* Edit windows */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-dialog]');
    if (b) {
      var d = document.getElementById(b.dataset.dialog), v = JSON.parse(b.dataset.set || '{}');
      Object.keys(v).forEach(function (k) { if (Array.isArray(v[k])) { $$('[name="' + k + '"]', d).forEach(function (t) { t.checked = v[k].includes(t.value); }); return; } var f = d.querySelector('[name="' + k + '"]'); if (f) f.value = v[k] === null ? '' : v[k]; });
      $$('[type=search]', d).forEach(function (f) { f.value = ''; sift(f); });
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

  /* Spinners: on the button that is working, and in the middle while the next page opens */
  function spin(b) { if (!b || b.classList.contains('busy')) return; b.classList.add('busy'); b.setAttribute('aria-busy', 'true'); var i = document.createElement('i'); i.className = 'ring'; b.prepend(i); }
  function stop(b) { if (!b) return; b.classList.remove('busy'); b.removeAttribute('aria-busy'); var i = $('.ring', b); if (i) i.remove(); }
  var load = document.createElement('div'), slow = 0; load.className = 'load'; load.hidden = true; load.setAttribute('role', 'status'); load.innerHTML = '<i class="ring"></i><span>Loading...</span>'; document.body.append(load);
  window.addEventListener('submit', function (ev) {
    var f = ev.target; if (ev.defaultPrevented) return;
    if (f.dataset.sent) { ev.preventDefault(); return; }          // a second click sends nothing
    f.dataset.sent = '1'; spin(ev.submitter || $('button', f));
  });
  window.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('a[href]');
    if (!a || ev.defaultPrevented || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || a.target || !/\/(index\.php)?$/.test(a.pathname) || a.origin !== location.origin) return;
    clearTimeout(slow); slow = setTimeout(function () { load.hidden = false; }, 250);
  });
  window.addEventListener('pageshow', function () { clearTimeout(slow); load.hidden = true; $$('.busy').forEach(stop); $$('form[data-sent]').forEach(function (f) { delete f.dataset.sent; }); });

  /* Short message at the bottom of the screen */
  var note = document.createElement('p'), hide = 0; note.className = 'toast'; note.hidden = true; note.setAttribute('role', 'status'); document.body.append(note);
  function tell(text, bad, stay) { note.textContent = text; note.classList.toggle('bad', !!bad); note.classList.toggle('spin', busy); note.hidden = false; clearTimeout(hide); if (!stay) hide = setTimeout(function () { note.hidden = true; }, bad ? 8000 : 3000); }

  /* Share: asks Image or PDF, then the phone or Windows shows its own list (WhatsApp, email ...) */
  var busy = false, MOST = 10, HEAVY = 45e6;          // the browser shares 10 files and 50 MB at a time, so more pictures go in parts
  var lastSave = 0;          // the browser drops files when more than 10 are saved within a second, so they go 150 ms apart
  function saveFile(file, name) {
    var at = lastSave = Math.max(Date.now(), lastSave + 150);
    return new Promise(function (done) { setTimeout(function () { var a = document.createElement('a'); a.href = URL.createObjectURL(file); a.download = name; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000); done(); }, at - Date.now()); });
  }
  function what(files) { return files[0].type === 'application/pdf' ? (files.length === 1 ? 'PDF is' : 'PDFs are') : files.length === 1 ? 'picture is' : 'pictures are'; }
  function keep(files, text) { files.forEach(function (f) { saveFile(f, f.name); }); tell(text + ' The ' + what(files) + ' downloaded, so attach ' + (files.length > 1 ? 'them' : 'it') + ' in WhatsApp or email.', true); }
  function canSend(files) { return !!navigator.canShare && navigator.canShare({ files: files }); }
  /* The question at the bottom: its button is a fresh click, which the browser wants before it opens the share window */
  var next = document.createElement('div'), go = null; next.className = 'toast next'; next.hidden = true; next.setAttribute('role', 'group');
  next.innerHTML = '<span role="status"></span><button type="button" data-go></button><button type="button" class="quiet" data-stop>Close</button>'; document.body.append(next);
  function offer(text, button, then) { note.hidden = true; $('span', next).textContent = text; $('[data-go]', next).textContent = button; $('[data-stop]', next).hidden = !then; go = then; next.hidden = false; $('[data-go]', next).focus({ preventScroll: true }); }
  next.addEventListener('click', function (ev) { if (!ev.target.closest('button')) return; var f = go; go = null; next.hidden = true; if (ev.target.closest('[data-go]') && f) f(); });
  function send(files, job, again) {
    if (!canSend(files)) { keep(files, 'This browser cannot share files.'); return; }
    navigator.share({ files: files }).then(function () {
      note.hidden = true; job.done += files.length; if (!job.left.length) return;
      part(job, function (more) { offer(job.done + ' of ' + job.all + (files[0].type === 'application/pdf' ? ' PDFs' : ' pictures') + ' done.', 'Share next ' + more.length, function () { send(more, job); }); });
    }, function (err) {
      if (err.name === 'AbortError') note.hidden = true;
      else if (err.name === 'NotAllowedError' && !again) offer('The ' + what(files) + ' ready.', 'Share now', function () { send(files, job, true); });          // it took too long for the browser to connect it with the click
      else keep(files, 'Sharing did not open.');
    });
  }
  function part(job, then) {
    var some = job.left.splice(0, job.most);
    get(some, job.b, function (files) {
      var size = 0, n = 0; while (n < files.length && (n === 0 || size + files[n].size <= HEAVY)) size += files[n++].size;
      if (job.most === MOST && n < files.length) { job.left = some.slice(n).concat(job.left); files = files.slice(0, n); }
      then(files);
    });
  }
  function get(hrefs, b, done) {          // one after the other, to be gentle with the server
    var pdf = hrefs[0].indexOf('pdf.php') === 0, files = [], used = {};
    busy = true; spin(b); tell(pdf ? (hrefs.length === 1 ? 'Preparing the PDF...' : 'Preparing ' + hrefs.length + ' PDFs...') : hrefs.length === 1 ? 'Preparing the picture...' : 'Preparing the pictures...', false, true);
    hrefs.reduce(function (before, href) {
      return before.then(function () { return fetch(href); }).then(function (r) {
        if (!r.ok || r.redirected) throw 0;
        var name = (/filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') || '') || [])[1] || (pdf ? 'Catalogue.pdf' : 'Picture.jpg'), n = used[name] = (used[name] || 0) + 1;
        if (n > 1) name = name.replace(/(\.\w+)$/, ' ' + n + '$1');
        return r.blob().then(function (d) { files.push(new File([d], name, { type: d.type })); });
      });
    }, Promise.resolve()).then(function () { busy = false; stop(b); done(files); }, function () { busy = false; stop(b); tell(pdf ? 'The PDF could not be made. Refresh the page and try again.' : 'The picture could not be opened. Refresh the page and try again.', true); });
  }
  function download(href, b) { if (!busy) get([href], b, function (f) { saveFile(f[0], f[0].name); tell('PDF downloaded.'); }); }
  var ask = document.createElement('div'), asked = null; ask.className = 'ask'; ask.hidden = true; ask.setAttribute('role', 'group'); ask.setAttribute('aria-label', 'Share as');
  ask.innerHTML = '<button type="button" data-as="image"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15.500 9h.01"/></svg><span>Image</span></button><button type="button" data-as="pdf"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/></svg><span>PDF</span></button><button type="button" data-as="all"><span></span></button><small></small>';
  document.body.append(ask);
  function askOff() { ask.hidden = true; asked = null; }
  function share(pdf, ids, b) {
    if (busy) return;
    if (asked && asked.b === b) { askOff(); return; }
    var images = ids.map(function (i) { return 'image.php?id=' + i + '&full&download'; });
    asked = { b: b, pdf: [pdf], image: images }; asked.title = (b.dataset.title || $('#grid').dataset.title).replace(/[^A-Za-z0-9_-]+/g, ' ').trim() || 'Picture';
    var many = images.length > MOST; $('[data-as=image]', ask).disabled = many; $('[data-as=all]', ask).hidden = !many; $('[data-as=all] span', ask).textContent = 'Download all ' + images.length + ' images';
    $('small', ask).textContent = many ? 'Image works for up to ' + MOST + '. For more, download all and attach them in WhatsApp.' : '';
    ask.hidden = false; next.hidden = true;
    var r = b.getBoundingClientRect(), w = ask.offsetWidth, h = ask.offsetHeight, W = document.documentElement.clientWidth;
    ask.style.left = Math.max(8, Math.min(r.right - w, W - w - 8)) + 'px'; ask.style.top = (r.bottom + 6 + h <= window.innerHeight ? r.bottom + 6 : Math.max(8, r.top - h - 6)) + 'px';
    $('button:enabled', ask).focus({ preventScroll: true });
  }
  ask.addEventListener('click', function (ev) { var o = ev.target.closest('[data-as]'); if (!o) return; var a = asked, list = a[o.dataset.as]; askOff();
    if (o.dataset.as === 'all') { saveAll(a.image, a.b, a.title); return; }
    start(list, a.b); });
  /* Chrome shares only 10 files at a time but WhatsApp takes 100, so all are downloaded with names that stay together: Classic Chandelier 01, 02 ... */
  function saveAll(list, b, title) {
    var n = 0, size = String(list.length).length; busy = true; spin(b);
    list.reduce(function (before, href) {
      return before.then(function () { tell('Downloading ' + (n + 1) + ' of ' + list.length + '...', false, true); return fetch(href); }).then(function (r) {
        if (!r.ok || r.redirected) throw 0;
        var end = (/filename="[^"]*(\.\w+)"/.exec(r.headers.get('Content-Disposition') || '') || [])[1] || '.jpg';
        return r.blob().then(function (d) { n++; return saveFile(d, title + ' ' + String(n).padStart(size, '0') + end); });
      });
    }, Promise.resolve()).then(function () {
      busy = false; stop(b); offer(n + ' images are in Downloads, named "' + title + '". In WhatsApp click +, Photos, select them all and send.' + (n > 100 ? ' WhatsApp takes 100 at a time.' : ''), 'OK', null);
    }, function () { busy = false; stop(b); tell(n + ' of ' + list.length + ' downloaded, then it stopped. Check the internet and try again.', true); });
  }
  function start(list, b) {
    var job = { b: b, left: list.slice(), all: list.length, done: 0, most: canSend([new File(['x'], 'x.jpg', { type: 'image/jpeg' })]) ? MOST : list.length };          // no sharing here: all of them are downloaded
    part(job, function (files) { send(files, job); });
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-share]'); if (b) { share(b.dataset.share, b.dataset.ids ? b.dataset.ids.split(',') : [], b); return; }
    if (asked && !ask.contains(ev.target) && !asked.b.contains(ev.target)) askOff();
  });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && asked) { var b = asked.b; askOff(); b.focus(); } });
  window.addEventListener('scroll', function () { if (asked) askOff(); }, true); window.addEventListener('resize', askOff);
  document.addEventListener('click', function (ev) { var a = ev.target.closest('a[href^="pdf.php"]'); if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return; ev.preventDefault(); download(a.getAttribute('href'), a); });

  /* Pending: a click on the picture opens it */
  document.addEventListener('click', function (ev) { var p = ev.target.closest('.pic.still'), a = p && $('[data-view]', p.closest('.card')); if (a) a.click(); });

  /* Picture viewer: zoom with the buttons, the wheel, two fingers or a double click; drag to move */
  var V = null;
  function viewer() {
    var d = document.createElement('dialog'); d.className = 'viewer'; d.setAttribute('aria-label', 'Picture');
    d.innerHTML = '<div class="vbar"><b></b><span class="do"><button type="button" class="icon" data-z="out" title="Zoom out" aria-label="Zoom out"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 10.500a6.500 6.500 0 1 1-13 0a6.500 6.500 0 1 1 13 0M20.500 20.500l-5.300-5.300M8 10.500h5"/></svg></button><output>100%</output><button type="button" class="icon" data-z="in" title="Zoom in" aria-label="Zoom in"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 10.500a6.500 6.500 0 1 1-13 0a6.500 6.500 0 1 1 13 0M20.500 20.500l-5.300-5.300M8 10.500h5M10.500 8v5"/></svg></button><button type="button" class="icon" data-z="fit" title="Fit to screen" aria-label="Fit to screen"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button><a class="icon get" title="Download" aria-label="Download"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5M5 20h14"/></svg></a><button type="button" class="icon" data-close title="Close" aria-label="Close"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></span></div><div class="stage"><img alt="" draggable="false"><p class="spin">Loading...</p></div>';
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
    img.addEventListener('error', function () { if (img.getAttribute('src')) { note.className = ''; note.textContent = 'The picture could not be opened. Close it and try again.'; } });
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
    return { open: function (href, name) { $('b', d).textContent = name; $('a', d).href = href + '&download'; note.textContent = 'Loading...'; note.className = 'spin'; note.hidden = false; img.hidden = true; $('output', d).textContent = ''; d.showModal(); img.alt = name; img.src = href; } };
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('[data-view]'); if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    ev.preventDefault(); V = V || viewer(); V.open(a.getAttribute('href'), a.dataset.view);
  });

  /* Pending: each picture is saved by itself, and the page stays where it is */
  var P = $('#pending');
  if (P) {
    var ticks = function (f) { return $$('[name="categories[]"]:checked', f); }, full = function (f) { return ticks(f).length > 0; };
    var mark = function (f) { if (!f) return; var t = ticks(f).map(function (c) { return c.nextElementSibling.textContent; }).join(', '); $('.main', f).disabled = !t; var s = $('summary', f); s.textContent = t || 'Select category'; s.title = t; s.classList.toggle('set', !!t); };
    var post = function (data) {
      return fetch(location.href, { method: 'POST', body: data, headers: { 'X-Requested-With': 'fetch' } }).then(function (r) {
        if (r.redirected) { location.reload(); throw new Error('You are logged out. Log in again.'); }
        return r.ok ? r.json() : r.text().then(function (t) { throw new Error(t.slice(0, 200)); });
      }).then(function (d) { if (!d.ok) throw new Error(d.text); return d; });
    };
    var shut = function (but) { $$('.many[open]').forEach(function (d) { if (d !== but) d.open = false; }); };          // only one list is open
    document.addEventListener('click', function (ev) { shut(ev.target.closest('.many')); });
    document.addEventListener('toggle', function (ev) { if (!ev.target.matches('.many')) return; var f = $('[type=search]', ev.target); f.value = ''; sift(f);
      var row = $('.bar'); if (ev.target.open && P.contains(ev.target)) { var hidden = (row ? row.getBoundingClientRect().bottom : 0) + 6 - $('div', ev.target).getBoundingClientRect().top; if (hidden > 0) window.scrollBy(0, -hidden); }          // the list opens upward: not under the fixed row
      if (ev.target.open && window.matchMedia('(hover: hover)').matches) f.focus({ preventScroll: true }); }, true);
    document.addEventListener('keydown', function (ev) { var d = ev.target.closest && ev.target.closest('.many[open]'); if (ev.key === 'Escape' && d) { d.open = false; $('summary', d).focus(); } });
    P.addEventListener('change', function (ev) { mark(ev.target.form); });
    P.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = ev.target, act = ev.submitter ? ev.submitter.value : 'save'; if (f.dataset.busy) return;
      if (act === 'delete' && !confirm('Delete this picture?')) return;
      if (act === 'save' && !full(f)) return;
      var data = new URLSearchParams(new FormData(f)); data.set('do', act); f.dataset.busy = '1'; f.classList.add('wait'); var b0 = ev.submitter || $('.main', f); spin(b0);
      post(data).then(function (d) {
        var next = f.nextElementSibling; f.remove(); left(d); picks();
        if (P.children.length && act === 'save' && next) $('summary', next).focus({ preventScroll: true });
      }).catch(function (e) { delete f.dataset.busy; f.classList.remove('wait'); stop(b0); tell(e instanceof TypeError ? 'No connection. This picture is not saved. Try again.' : e.message, true); });
    });
    var left = function (d) {
      tell(d.text); $('#left').textContent = d.left + (d.left === 1 ? ' picture' : ' pictures');
      $$('header b').forEach(function (b) { if (d.left) b.textContent = d.left; else b.remove(); });
      if (!P.children.length) location.reload();
    };
    /* Many at once: the same categories for all ticked pictures */
    var B = $('#bulk'), chosen = function () { return $$('.pickcat:checked', P); };
    var picks = function () {
      if (!B) return;
      var n = chosen().length, of = $$('.pickcat', P).length, a = $('#bulkall');
      $('output b', B).textContent = n; B.classList.toggle('some', n > 0); a.checked = n > 0 && n === of; a.indeterminate = n > 0 && n < of;
      $$('form', P).forEach(function (f) { f.classList.toggle('on', $('.pickcat', f).checked); $(':scope > p', f).inert = $('.many', f).inert = n > 1; });          // with two or more ticked, the row on top is used
      mark(B); if (!n) $('.main', B).disabled = true;
    };
    if (B) {
      P.addEventListener('change', function (ev) { if (ev.target.matches('.pickcat')) picks(); });
      B.addEventListener('change', function (ev) { if (ev.target.id === 'bulkall') $$('.pickcat', P).forEach(function (c) { c.checked = ev.target.checked; }); picks(); });
      B.addEventListener('submit', function (ev) {
        ev.preventDefault(); var some = chosen(), b = $('.main', B); if (!some.length || !full(B) || B.dataset.busy) return;
        var data = new URLSearchParams(new FormData(B)); data.set('do', 'bulk'); some.forEach(function (c) { data.append('ids[]', c.value); });
        B.dataset.busy = '1'; spin(b); some.forEach(function (c) { c.form.classList.add('wait'); });
        var end = function () { delete B.dataset.busy; stop(b); };
        post(data).then(function (d) { end(); some.forEach(function (c) { c.form.remove(); }); ticks(B).forEach(function (c) { c.checked = false; }); picks(); left(d); })
          .catch(function (e) { end(); some.forEach(function (c) { c.form.classList.remove('wait'); }); tell(e instanceof TypeError ? 'No connection. Nothing is saved. Try again.' : e.message, true); });
      });
    }
    window.addEventListener('pageshow', function () { $$('form', P).forEach(mark); picks(); });
  }

  /* Category Wise: a separate PDF of each ticked category */
  var M = $('#many');
  if (M) {
    var cats = $$('.pickcat'), every = $('input', M), on = function () { return cats.filter(function (c) { return c.checked; }); };
    var count = function () { var n = on().length; $('output', M).textContent = n + ' selected'; every.checked = n > 0 && n === cats.length; every.indeterminate = n > 0 && n < cats.length; cats.forEach(function (c) { c.closest('.card').classList.toggle('on', c.checked); }); $$('[data-many]', M).forEach(function (b) { b.disabled = !n; }); };
    every.addEventListener('change', function () { cats.forEach(function (c) { c.checked = every.checked; }); count(); });
    cats.forEach(function (c) { c.addEventListener('change', count); }); window.addEventListener('pageshow', count);
    M.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-many]'); if (!b || busy) return; next.hidden = true;
      var list = on().map(function (c) { return 'pdf.php?id=' + c.value; });
      if (b.dataset.many === 'share') start(list, b);
      else get(list, b, function (files) { files.forEach(function (f) { saveFile(f, f.name); }); tell(files.length === 1 ? 'PDF downloaded.' : files.length + ' PDFs downloaded.'); });
    });
  }

  /* Picture grid */
  var g = $('#grid'); if (!g) return;
  var boxes = $$('input[name="ids[]"]', g), all = $('#all'), problem = $('#problem');
  var picked = function () { return boxes.filter(function (b) { return b.checked; }); };
  function show() {
    var n = picked().length;
    $('#count').textContent = n + ' selected'; all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length;
    boxes.forEach(function (b) { b.closest('.card').classList.toggle('on', b.checked); $('p', b.closest('.card')).inert = n > 1; }); problem.textContent = '';
    $$('[data-pick]', g).forEach(function (b) { b.disabled = n === 0; });
  }
  all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); show(); });
  g.addEventListener('change', function (ev) { if (boxes.includes(ev.target)) show(); });
  /* Download and Share: one PDF of the selected pictures */
  var pdf = function () { return g.dataset.pdf + '&ids=' + picked().map(function (b) { return b.value; }).join(','); };
  g.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-pick]'); if (!b) return;
    if (b.dataset.pick === 'download') download(pdf(), b);
    if (b.dataset.pick !== 'share') return;
    share(pdf(), picked().map(function (c) { return c.value; }), b);
  });
  g.addEventListener('submit', function (ev) {          // only Delete sends this form
    var n = picked().length;
    if (!n || !confirm('Delete ' + n + (n === 1 ? ' picture? It goes' : ' pictures? They go') + ' away from every category.')) ev.preventDefault();
  });
  window.addEventListener('pageshow', show);
})();
