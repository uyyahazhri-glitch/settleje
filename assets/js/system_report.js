/* System Report form: shows the chosen file name (and a preview for images) before submitting, checks the size and
   type in the browser for convenience (the server checks everything again), and stops a double submit. */
(function () {
  'use strict';
  var form = document.getElementById('report-form');
  if (!form) { return; }
  var input = document.getElementById('proof');
  var box = document.getElementById('proof-picked');
  var nameEl = document.getElementById('proof-name');
  var img = document.getElementById('proof-preview');
  var MAX = 5 * 1024 * 1024, OK = /\.(pdf|docx?|jpe?g|png)$/i, url = null;

  function note(msg) {
    var old = document.getElementById('proof-client-error');
    if (old) { old.remove(); }
    if (!msg) { return; }
    var s = document.createElement('small');
    s.id = 'proof-client-error'; s.className = 'field-error'; s.textContent = msg;
    input.insertAdjacentElement('afterend', s);
  }
  function clear() { if (url) { URL.revokeObjectURL(url); url = null; } img.hidden = true; img.removeAttribute('src'); box.hidden = true; nameEl.textContent = ''; }

  input.addEventListener('change', function () {
    clear(); note('');
    var f = input.files && input.files[0];
    if (!f) { return; }
    if (!OK.test(f.name)) { note('Only PDF, DOC, DOCX, JPG, JPEG and PNG files are allowed.'); input.value = ''; return; }
    if (f.size > MAX) { note('The file is too large. The maximum size is 5 MB.'); input.value = ''; return; }
    nameEl.textContent = f.name; box.hidden = false;
    if (/\.(jpe?g|png)$/i.test(f.name) && window.URL && URL.createObjectURL) { url = URL.createObjectURL(f); img.src = url; img.hidden = false; }
  });

  form.addEventListener('submit', function (ev) {
    var btn = document.getElementById('report-submit');
    if (form.getAttribute('data-sending') === '1') { ev.preventDefault(); return; }
    form.setAttribute('data-sending', '1');
    if (btn) { btn.disabled = true; btn.textContent = 'Submitting…'; }
  });
})();
