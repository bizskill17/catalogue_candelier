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

  /* Picture grid */
  var g = $('#grid'); if (!g) return;
  var boxes = $$('input[name="ids[]"]', g), all = $('#all'), problem = $('#problem');
  var nameOf = function (b) { return $('input[name^="name["]', b.closest('.card')); };
  var picked = function () { return boxes.filter(function (b) { return b.checked; }); };
  function show() {
    var n = picked().length;
    $('#count').textContent = n + ' selected'; all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length;
    boxes.forEach(function (b) { b.closest('.card').classList.toggle('on', b.checked); }); problem.textContent = '';
  }
  all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); show(); });
  g.addEventListener('change', function (ev) { if (boxes.includes(ev.target)) show(); });
  g.addEventListener('input', function (ev) {                       // typing a name selects the picture
    if (/^name\[/.test(ev.target.name || '')) { var b = $('input[name="ids[]"]', ev.target.closest('.card')); if (!b.checked && ev.target.value.trim()) { b.checked = true; } show(); }
  });
  g.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && ev.target.matches('input:not([type=checkbox])')) { ev.preventDefault(); if (ev.target.id === 'onename') $('#fill').click(); } });
  var fill = $('#fill');
  if (fill) fill.addEventListener('click', function () {
    var n = $('#onename').value.trim(), p = picked();
    if (!p.length) { problem.textContent = 'Select the pictures first.'; return; }
    if (!n) { problem.textContent = 'Type the name first.'; $('#onename').focus(); return; }
    if (p.length === 1) { nameOf(p[0]).value = n; show(); return; }
    fetch('index.php?page=next-number&name=' + encodeURIComponent(n)).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.json(); })
      .then(function (d) { p.forEach(function (b, i) { nameOf(b).value = n + ' ' + (d.next + i); }); show(); })
      .catch(function () { problem.textContent = 'Could not fill the names. Refresh the page and try again.'; });
  });
  g.addEventListener('submit', function (ev) {
    var act = ev.submitter ? ev.submitter.value : '', p = picked(), say = '', at = null;
    if (!p.length) say = 'Select at least one picture.';
    else if ((act === 'save' || act === 'move') && !g.elements.category.value) { say = 'Select a category.'; at = g.elements.category; }
    else if (act === 'save') { var miss = p.map(nameOf).find(function (f) { return !f.value.trim(); }); if (miss) { say = 'Enter a name for every selected picture.'; at = miss; } }
    if (say) { ev.preventDefault(); problem.textContent = say; if (at) at.focus(); return; }
    if (act === 'delete' && !confirm('Delete ' + p.length + (p.length === 1 ? ' picture?' : ' pictures?'))) { ev.preventDefault(); return; }
    boxes.forEach(function (b) { var f = nameOf(b); if (f && !b.checked) f.disabled = true; });      // send only what is selected
  });
  window.addEventListener('pageshow', function () { boxes.forEach(function (b) { var f = nameOf(b); if (f) f.disabled = false; }); show(); });
})();
