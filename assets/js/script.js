(function () {
  'use strict';

  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  /* Show / Hide password */
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', String(show));
    });
  });

  /* Password strength hint */
  document.querySelectorAll('[data-strength]').forEach(function (input) {
    var hint = document.getElementById(input.getAttribute('data-strength'));
    if (!hint) return;
    var base = hint.textContent;
    input.addEventListener('input', function () {
      var v = input.value, missing = [];
      if (v.length < 8) missing.push('8+ characters');
      if (!/[A-Z]/.test(v)) missing.push('an uppercase letter');
      if (!/[a-z]/.test(v)) missing.push('a lowercase letter');
      if (!/[0-9]/.test(v)) missing.push('a number');
      if (!v) { hint.textContent = base; hint.className = 'hint'; }
      else if (missing.length) { hint.textContent = 'Still needs: ' + missing.join(', ') + '.'; hint.className = 'hint hint-warn'; }
      else { hint.textContent = 'Looks good.'; hint.className = 'hint hint-ok'; }
    });
  });

  /* Same rule as format_full_name() in includes/validation.php: first letter of every word in capitals.
     A new word starts at the beginning or after a space, hyphen, slash or full stop. */
  function capitalizeName(value) {
    return value.replace(/\s+/g, ' ').trim().toLowerCase()
      .replace(/(^|[\s\-\/.])(\p{L})/gu, function (m, lead, ch) { return lead + ch.toUpperCase(); });
  }

  /* Client-side validation (server-side validation is still the authority) */
  function setError(form, name, msg) {
    var out = form.querySelector('[data-error-for="' + name + '"]');
    if (out) out.textContent = msg || '';
    var field = form.elements[name];
    if (field && field.classList) field.classList.toggle('invalid', !!msg);
  }

  /* Optional per-field attributes (used by the registration forms; forms without them behave as before):
       data-required-msg   message when the field is empty
       data-pattern        regular expression the value must match (with data-pattern-msg as the message)
       data-capitalize     format the value as a full name
       data-password-rule  8-72 characters with an uppercase letter, a lowercase letter and a number */
  function checkInput(form, input) {
    if (input.hasAttribute('data-capitalize')) input.value = capitalizeName(input.value);
    var v = input.type === 'password' ? input.value : input.value.trim();
    var msg = '';
    if (input.required && v === '') msg = input.getAttribute('data-required-msg') || 'This field is required.';
    else if (input.type === 'email' && v !== '' && !EMAIL_RE.test(v)) msg = 'Please enter a valid email address.';
    else if (input.hasAttribute('data-pattern') && v !== '' && !new RegExp(input.getAttribute('data-pattern'), 'u').test(v)) {
      msg = input.getAttribute('data-pattern-msg') || 'Please check this field.';
    }
    else if (input.hasAttribute('data-password-rule') && v !== ''
      && (v.length < 8 || v.length > 72 || !/[A-Z]/.test(v) || !/[a-z]/.test(v) || !/[0-9]/.test(v))) {
      msg = 'Password must be 8-72 characters with uppercase, lowercase and a number.';
    }
    else if (input.getAttribute('data-match')) {
      var other = form.elements[input.getAttribute('data-match')];
      if (other && v !== other.value) msg = 'Passwords do not match.';
    }
    setError(form, input.name, msg);
    return msg === '';
  }

  document.querySelectorAll('form[data-validate]').forEach(function (form) {
    var fields = Array.prototype.filter.call(form.elements, function (el) {
      return el.name && el.type !== 'hidden' && el.type !== 'radio' && el.type !== 'submit' && el.type !== 'button';
    });

    fields.forEach(function (input) {
      input.addEventListener('blur', function () { checkInput(form, input); });
      // A dropdown is checked as soon as an option is chosen, so its error clears immediately.
      if (input.tagName === 'SELECT') input.addEventListener('change', function () { checkInput(form, input); });
    });

    form.addEventListener('submit', function (ev) {
      var ok = true;
      fields.forEach(function (input) { if (!checkInput(form, input)) ok = false; });

      if (form.querySelector('[data-role-group]')) {
        var chosen = form.querySelector('input[name="role"]:checked');
        setError(form, 'role', chosen ? '' : 'Please select a valid account role.');
        if (!chosen) ok = false;
      }

      if (!ok) { ev.preventDefault(); return; }
      var btn = form.querySelector('button[type="submit"]');
      if (btn) setTimeout(function () { btn.disabled = true; btn.textContent = 'Please wait...'; }, 0);
    });
  });
})();
