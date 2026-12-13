/* Customer Dashboard: clicking ONE notification marks only that notification as read and updates the bell at once.
   Without JavaScript the same button simply posts the form and the page reloads. */
(function () {
  'use strict';
  document.querySelectorAll('[data-notice-form]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData) { return; }          // normal form post
      ev.preventDefault();
      var li = form.closest('.notice');
      fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || d.ok !== true || typeof d.unread !== 'number') { throw new Error('not ok'); }
          if (li) {
            var btn = form.querySelector('.notice-btn');
            var icon = btn.querySelector('svg'), text = btn.querySelector('span');
            li.classList.remove('is-unread'); li.classList.add('is-read');
            li.textContent = '';
            if (icon) { li.appendChild(icon); }
            if (text) { li.appendChild(text); }
          }
          setUnread(d.unread);
        })
        .catch(function () { form.submit(); });                      // anything unexpected: do it the normal way
    });
  });

  function setUnread(n) {
    var link = document.querySelector('[data-notify-link]');
    var badge = document.querySelector('[data-notify-count]');
    if (link) { link.setAttribute('aria-label', 'Notifications: ' + n + ' unread'); }
    if (badge) {
      if (n > 0) { badge.textContent = String(n); } else { badge.remove(); }
    }
    var sum = document.getElementById('notice-summary');
    if (sum) {
      sum.setAttribute('data-unread', String(n));
      sum.textContent = n > 0 ? n + ' unread. Click a notification to read it.' : 'All notifications are read.';
    }
  }
})();
