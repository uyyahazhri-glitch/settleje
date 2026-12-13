(function () {
  'use strict';

  /* ---------- Mobile sidebar ---------- */
  var body = document.body;
  document.querySelectorAll('[data-sidebar-open]').forEach(function (btn) {
    btn.addEventListener('click', function () { body.classList.add('sidebar-open'); });
  });
  document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
    el.addEventListener('click', function () { body.classList.remove('sidebar-open'); });
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') body.classList.remove('sidebar-open');
  });

  /* ---------- Generic confirmation before submitting a form that has data-confirm-message ---------- */
  document.querySelectorAll('form[data-confirm-message]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      var input = form.querySelector('input[type="text"]');
      var msg = form.getAttribute('data-confirm-message') + (input && input.value.trim() ? '\n\nNew fee: RM ' + input.value.trim() : '');
      if (!window.confirm(msg)) { ev.preventDefault(); return; }
      // a form marked data-confirm-lock cannot be sent twice by a quick double click (the server also ignores repeats)
      if (form.hasAttribute('data-confirm-lock')) { setTimeout(function () { form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; }); }, 0); }
    });
  });

  /* ---------- Filters: submit when a dropdown changes (the Search button still works without JS) ---------- */
  document.querySelectorAll('[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      if (select.form) select.form.submit();
    });
  });

  /* ---------- Account status confirmation modal ---------- */
  var modal = document.getElementById('status-modal');
  if (!modal) return;

  var form = modal.querySelector('form');
  var supportsDialog = typeof modal.showModal === 'function';

  function setText(selector, text) {
    var el = modal.querySelector(selector);
    if (el) el.textContent = text;
  }

  document.querySelectorAll('[data-status-action]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var newStatus = btn.getAttribute('data-new-status');
      var name = btn.getAttribute('data-name') || '';
      var student = btn.getAttribute('data-student') || '';
      var deactivate = newStatus === 'Inactive';
      var noun = modal.getAttribute('data-noun') || 'customer';   // 'runner' on Runner Management
      var question = deactivate
        ? 'Are you sure you want to deactivate this ' + noun + ' account?'
        : 'Are you sure you want to activate this ' + noun + ' account?';

      // Browsers too old for <dialog> fall back to the built-in confirm box.
      if (!supportsDialog) {
        form.querySelector('[data-modal-id]').value = btn.getAttribute('data-id');
        form.querySelector('[data-modal-status]').value = newStatus;
        if (window.confirm(question + '\n\n' + name + ' (' + student + ')')) form.submit();
        return;
      }

      form.querySelector('[data-modal-id]').value = btn.getAttribute('data-id');
      form.querySelector('[data-modal-status]').value = newStatus;
      setText('[data-modal-title]', deactivate ? 'Deactivate account' : 'Activate account');
      setText('[data-modal-question]', question);
      setText('[data-modal-customer]', name + ' (' + student + ')');
      var note = noun === 'runner'
        ? (deactivate
          ? 'The runner will no longer be able to accept new orders and will be set to Offline (they can still log in and finish their current orders). Their records are kept, and the account can be activated again at any time.'
          : 'The runner will be able to accept new orders again if their subscription is valid. Their availability is not changed.')
        : (deactivate
          ? 'The customer will no longer be able to log in. Their records and order history are kept, and the account can be activated again at any time.'
          : 'The customer will be able to log in again.');
      setText('[data-modal-note]', note);

      var confirmBtn = modal.querySelector('[data-modal-confirm]');
      confirmBtn.textContent = deactivate ? 'Yes, deactivate' : 'Yes, activate';
      confirmBtn.className = 'btn ' + (deactivate ? 'btn-danger' : 'btn-success');
      modal.showModal();
    });
  });

  var cancel = modal.querySelector('[data-modal-cancel]');
  if (cancel) cancel.addEventListener('click', function () { modal.close(); });

  // Clicking the dimmed backdrop closes the dialog.
  modal.addEventListener('click', function (ev) {
    if (ev.target === modal) modal.close();
  });

  // Prevent double submission.
  form.addEventListener('submit', function () {
    var confirmBtn = modal.querySelector('[data-modal-confirm]');
    setTimeout(function () { confirmBtn.disabled = true; }, 0);
  });
})();
