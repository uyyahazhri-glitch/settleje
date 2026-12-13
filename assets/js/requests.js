/* Incoming Requests: stops a double click from sending the same Accept / Reject twice.
   (The confirmation question itself is handled by the shared form[data-confirm-message] code in admin.js.) */
(function () {
  document.querySelectorAll('form.req-form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (ev.defaultPrevented) { return; }                       // the runner pressed Cancel in the confirmation
      if (form.dataset.sent === '1') { ev.preventDefault(); return; }
      document.querySelectorAll('form.req-form').forEach(function (f) { f.dataset.sent = '1'; });
      setTimeout(function () {
        document.querySelectorAll('form.req-form button').forEach(function (b) { b.disabled = true; });
      }, 0);
    });
  });
})();
