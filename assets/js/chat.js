/* Order chat: sends messages, polls for new ones, and runs the payment arrangement that lives inside the chat
   (QR code / bank details / cash / proof of payment / runner confirmation). All text is inserted with textContent. */
(function () {
  var box = document.getElementById('chat-messages');
  var form = document.getElementById('chat-form');
  if (!box || !form) { return; }
  var api = box.dataset.api, order = box.dataset.order, peerName = box.dataset.peer;
  var input = document.getElementById('chat-input'), sendBtn = document.getElementById('chat-send'), errBox = document.getElementById('chat-error');
  var closedNote = document.getElementById('chat-closed'), empty = box.querySelector('.chat-empty');
  var strip = document.getElementById('pay-strip');
  var seen = {}, last = 0, sending = false, busy = false;

  Array.prototype.forEach.call(box.querySelectorAll('.msg'), function (el) {
    var id = parseInt(el.dataset.id, 10); seen[id] = true; if (id > last) { last = id; }
  });
  function toBottom() { box.scrollTop = box.scrollHeight; }
  toBottom();
  function showError(t) { if (t) { errBox.textContent = t; errBox.hidden = false; } else { errBox.hidden = true; errBox.textContent = ''; } }
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
  function csrf() { return form.elements.csrf_token.value; }
  function imageUrl(file) { return api + '?order=' + encodeURIComponent(order) + '&file=' + encodeURIComponent(file); }

  function timeEl(m) { var t = el('time', 'msg-time', m.time); t.title = m.full; return t; }
  function add(m) {
    if (seen[m.id]) { return false; }
    seen[m.id] = true; if (m.id > last) { last = m.id; }
    var wrap;
    if (m.kind === 'price') {
      wrap = el('div', 'msg notice tone-price'); wrap.dataset.id = m.id;
      var pc = el('div', 'price-card'); pc.appendChild(el('strong', 'price-title', 'Order Payment Update')); pc.appendChild(el('span', 'price-order', 'Order ID: #' + m.order));
      var pl = el('dl', 'price-lines');
      [['Item Cost', m.item, ''], ['Delivery Fee', m.fee, ''], ['Total Payment', m.total, 'price-total']].forEach(function (x) {
        var row = el('div', x[2]); row.appendChild(el('dt', '', x[0])); row.appendChild(el('dd', '', 'RM' + x[1])); pl.appendChild(row);
      });
      pc.appendChild(pl); pc.appendChild(el('span', 'status-badge status-progress price-badge', 'PRICE UPDATED'));
      pc.appendChild(el('span', 'price-text', m.mine ? 'You updated the actual item cost. The customer has been sent this total.' : 'Your runner has updated the actual item cost. Please review the updated total amount before proceeding with payment.'));
      if (m.note) { pc.appendChild(el('span', 'price-note', m.note)); }
      wrap.appendChild(pc); wrap.appendChild(timeEl(m));
    } else if (m.kind === 'notice') {
      wrap = el('div', 'msg notice tone-' + m.tone); wrap.dataset.id = m.id;
      if (m.tone === 'pref') {
        var card = el('div', 'pref-card'); card.appendChild(el('strong', 'pref-title', 'Order Payment Preference')); card.appendChild(el('span', 'pref-line', m.text));
        wrap.appendChild(card);
      } else { wrap.appendChild(el('div', 'notice-text', m.text)); }
      wrap.appendChild(timeEl(m));
    } else {
      wrap = el('div', 'msg ' + (m.mine ? 'mine' : 'theirs')); wrap.dataset.id = m.id;
      wrap.appendChild(el('span', 'msg-who', m.mine ? 'You' : peerName));
      var bubble;
      if (m.kind === 'image') {
        bubble = el('div', 'bubble bubble-image');
        var a = el('a'); a.href = imageUrl(m.file); a.target = '_blank'; a.rel = 'noopener';
        var img = el('img'); img.src = imageUrl(m.file); img.alt = m.label; img.loading = 'lazy'; img.addEventListener('load', function () { toBottom(); });
        a.appendChild(img); bubble.appendChild(a); bubble.appendChild(el('span', 'img-label', m.label));
      } else if (m.kind === 'bank') {
        bubble = el('div', 'bubble bubble-bank'); bubble.appendChild(el('strong', '', 'Bank details'));
        var dl = el('dl');
        m.lines.forEach(function (l) { var row = el('div'); row.appendChild(el('dt', '', l[0])); row.appendChild(el('dd', '', l[1])); dl.appendChild(row); });
        bubble.appendChild(dl);
      } else { bubble = el('div', 'bubble', m.text); }
      wrap.appendChild(bubble); wrap.appendChild(timeEl(m));
    }
    box.appendChild(wrap);
    if (empty) { empty.hidden = true; }
    return true;
  }
  function badge(sel, text, cls) { var s = document.querySelector(sel + ' .status-badge'); if (s) { s.textContent = text; if (cls) { s.className = 'status-badge ' + cls; } } }
  function setOpen(open) { form.hidden = !open; if (closedNote) { closedNote.hidden = open; } }

  /* ---------- payment strip (rendered from the server's JSON; the server decides which buttons exist) ---------- */
  function postAction(action, extra, file) {
    if (busy) { return; }
    busy = true; showError('');
    var fd = new FormData(); fd.append('csrf_token', csrf()); fd.append('order_id', order); fd.append('action', action);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    if (file) { fd.append('image', file); }
    setStripBusy(true);
    return fetch(api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (res.ok && res.d.ok) {
          if (res.d.message) { add(res.d.message); toBottom(); }
          if (res.d.payment) { renderStrip(res.d.payment); }
          if (res.d.info) { showError(''); infoNote(res.d.info); }
          return true;
        }
        showError((res.d && res.d.error) || 'That could not be done. Please try again.'); return false;
      })
      .catch(function () { showError('Could not reach the server. Please refresh the page and try again.'); })
      .then(function () { busy = false; setStripBusy(false); });
  }
  function infoNote(t) { var n = strip && strip.querySelector('.pay-info'); if (n) { n.textContent = t; } }
  function setStripBusy(b) { if (strip) { Array.prototype.forEach.call(strip.querySelectorAll('button'), function (x) { x.disabled = b; }); } }

  function fileButton(label, action, cls) {
    var wrap = el('span', 'pay-file');
    var btn = el('button', cls || 'btn btn-outline btn-sm', label); btn.type = 'button';
    var inp = el('input'); inp.type = 'file'; inp.accept = 'image/jpeg,image/png,image/webp'; inp.hidden = true;
    btn.addEventListener('click', function () { inp.click(); });
    inp.addEventListener('change', function () {
      var f = inp.files && inp.files[0]; inp.value = '';
      if (!f) { return; }
      if (f.size > 2 * 1024 * 1024) { showError('That image is too large (maximum 2 MB).'); return; }
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { showError('Only JPG, PNG or WebP images can be sent.'); return; }
      postAction(action, {}, f);
    });
    wrap.appendChild(btn); wrap.appendChild(inp); return wrap;
  }
  function actionButton(label, cls, onClick) { var b = el('button', cls, label); b.type = 'button'; b.addEventListener('click', onClick); return b; }

  function bankForm() {
    var f = el('form', 'pay-bank'); f.hidden = true; f.noValidate = false;
    [['bank_name', 'Bank name', 60, 'text'], ['account_number', 'Account number', 30, 'text'], ['account_name', 'Account holder name', 80, 'text']].forEach(function (x) {
      var l = el('label', 'pay-field'); l.appendChild(el('span', '', x[1]));
      var i = el('input'); i.name = x[0]; i.maxLength = x[2]; i.required = true; i.type = x[3]; i.autocomplete = 'off';
      if (x[0] === 'account_number') { i.inputMode = 'numeric'; }
      l.appendChild(i); f.appendChild(l);
    });
    var row = el('div', 'pay-bank-actions');
    var ok = el('button', 'btn btn-primary btn-sm', 'Send bank details'); ok.type = 'submit';
    var cancel = actionButton('Cancel', 'btn btn-outline btn-sm', function () { f.hidden = true; });
    row.appendChild(ok); row.appendChild(cancel); f.appendChild(row);
    f.addEventListener('submit', function (e) {
      e.preventDefault(); var data = {};
      Array.prototype.forEach.call(f.elements, function (i) { if (i.name) { data[i.name] = i.value; } });
      postAction('send_bank', data).then(function (okk) { if (okk) { f.reset(); f.hidden = true; } });
    });
    return f;
  }

  function costForm(revising) {
    var f = el('form', 'pay-cost-form');
    var l = el('label', 'pay-field'); l.appendChild(el('span', '', revising ? 'Revised item cost (RM)' : 'Actual item cost (RM)'));
    var i = el('input'); i.name = 'item_cost'; i.type = 'text'; i.inputMode = 'decimal'; i.maxLength = 8; i.required = true; i.autocomplete = 'off'; i.placeholder = '0.00';
    l.appendChild(i); f.appendChild(l);
    var ok = el('button', 'btn btn-primary btn-sm', revising ? 'Submit revised cost' : 'Submit item cost'); ok.type = 'submit'; f.appendChild(ok);
    f.addEventListener('submit', function (e) {
      e.preventDefault(); var v = i.value.trim();
      if (!/^\d{1,4}(\.\d{1,2})?$/.test(v) || parseFloat(v) <= 0) { showError('Please enter a valid amount in RM, for example 12.50.'); return; }
      if (!window.confirm('Submit RM' + parseFloat(v).toFixed(2) + ' as the actual item cost? The customer will be shown the new total and can ask for a revision.')) { return; }
      postAction('submit_cost', { item_cost: v }).then(function (done) { if (done) { f.reset(); } });
    });
    return f;
  }
  function updateCost(c) {
    if (!c) { return; }
    var set = function (s, t) { var n = document.querySelector(s); if (n) { n.textContent = t; } };
    set('[data-cost-item]', c.submitted ? c.item : 'Not entered yet'); set('[data-cost-fee]', c.fee); set('[data-cost-total]', c.total);
  }

  function renderStrip(p) {
    if (!strip) { return; }
    var cost = p.cost || {};
    updateCost(p.cost);
    strip.dataset.payment = JSON.stringify(p);
    while (strip.firstChild) { strip.removeChild(strip.firstChild); }
    var line = el('p', 'pay-line'); line.appendChild(el('strong', '', 'Payment'));
    if (p.exists) {
      var b = el('span', 'status-badge ' + p.badge, p.status); line.appendChild(b);
      line.appendChild(el('span', 'muted', p.method + ' · ' + p.amount));
    } else {
      var note;
      if (p.role === 'customer') {
        note = !p.arrange ? 'The runner has not sent payment instructions yet.' : !cost.submitted ? 'Waiting for the runner to enter the item cost.' :
          cost.revision ? 'Payment is paused for the price revision.' : 'The runner has not sent payment instructions yet.';
      } else {
        note = !p.arrange ? 'Payment can be arranged after you accept the order.' : !cost.submitted ? 'Enter the actual item cost to start payment.' :
          cost.revision ? 'Price revision requested. Submit the item cost again.' : 'No payment instructions sent yet.';
      }
      line.appendChild(el('span', 'muted', note));
    }
    strip.appendChild(line);
    if (p.arrange && cost.submitted) {
      var cl = el('p', 'pay-cost'); cl.appendChild(el('strong', '', 'Price'));
      cl.appendChild(el('span', 'muted', 'Item ' + cost.item + ' + Delivery ' + cost.fee + ' = ')); cl.appendChild(el('strong', 'pay-cost-total', cost.total)); strip.appendChild(cl);
    }
    if (p.arrange && cost.revision) { strip.appendChild(el('p', 'pay-paused', p.role === 'customer' ? 'Price revision requested. Payment is paused until the runner submits the item cost again.' : 'The customer asked for a price revision. Payment is paused until you submit the item cost again.')); }
    var can = p.can || [], has = function (a) { return can.indexOf(a) !== -1; };
    var actions = el('div', 'pay-actions');
    if (p.role === 'runner') {
      if (has('submit_cost')) { strip.appendChild(costForm(!!cost.revision)); }
      if (has('send_qr') || has('send_bank') || has('send_cash')) {
        actions.appendChild(el('span', 'pay-hint', 'Send payment instructions:'));
        if (has('send_qr')) { actions.appendChild(fileButton('QR code', 'send_qr')); }
        if (has('send_bank')) { actions.appendChild(actionButton('Bank details', 'btn btn-outline btn-sm', function () { var f = strip.querySelector('.pay-bank'); if (f) { f.hidden = !f.hidden; if (!f.hidden) { f.elements[0].focus(); } } })); }
        if (has('send_cash')) { actions.appendChild(actionButton('Cash', 'btn btn-outline btn-sm', function () { if (window.confirm('Tell the customer to pay ' + p.amount + ' in cash?')) { postAction('send_cash'); } })); }
      }
      if (has('pay_confirm')) { actions.appendChild(actionButton(p.cash ? 'Confirm cash received' : 'Confirm payment received', 'btn btn-success btn-sm', function () { if (window.confirm('Confirm that you have received ' + p.amount + '? The payment will be marked as Paid.')) { postAction('pay_confirm'); } })); }
      if (has('pay_reject')) { actions.appendChild(actionButton('Payment not received', 'btn btn-outline btn-sm btn-reject', function () { if (window.confirm('Tell the customer that the payment was not received?')) { postAction('pay_reject'); } })); }
    } else {
      if (has('proof_image')) { actions.appendChild(fileButton('Send proof of payment', 'proof_image', 'btn btn-primary btn-sm')); }
      if (has('request_revision')) { actions.appendChild(actionButton('Request Price Revision', 'btn btn-outline btn-sm', function () { if (window.confirm('Ask the runner to review the item cost? Payment is paused until the runner submits it again.')) { postAction('request_revision'); } })); }
      if (has('proof_paid')) { actions.appendChild(actionButton('I have paid', 'btn btn-outline btn-sm', function () { if (window.confirm('Tell the runner that you have paid ' + p.amount + '?')) { postAction('proof_paid'); } })); }
      if (p.exists && p.cash && p.status === 'Pending') { actions.appendChild(el('span', 'pay-hint', 'Pay in cash. The runner will confirm here once it is received.')); }
    }
    if (actions.childNodes.length) { strip.appendChild(actions); }
    if (p.role === 'runner' && has('send_bank')) { strip.appendChild(bankForm()); }
    strip.appendChild(el('p', 'pay-info muted'));
  }
  if (strip) { try { renderStrip(JSON.parse(strip.dataset.payment)); } catch (e) { /* the server-made summary line stays */ } }

  function poll() {
    if (document.hidden || sending || busy) { return; }
    fetch(api + '?order=' + encodeURIComponent(order) + '&after=' + last, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { return; }
        var nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120, any = false;
        d.messages.forEach(function (m) { if (add(m)) { any = true; } });
        if (any && nearBottom) { toBottom(); }
        if (d.availability) { badge('[data-peer-status]', d.availability, d.availability === 'Online' ? 'status-online' : 'status-offline'); }
        if (d.status) { badge('[data-order-status]', d.status); }
        setOpen(!!d.open);
        if (d.payment && strip) {
          var typing = (strip.querySelector('.pay-bank') && !strip.querySelector('.pay-bank').hidden) || (strip.querySelector('.pay-cost-form input') && (strip.querySelector('.pay-cost-form input').value !== '' || document.activeElement === strip.querySelector('.pay-cost-form input')));
          if (!typing && JSON.stringify(d.payment) !== strip.dataset.payment) { renderStrip(d.payment); }
        }
      }).catch(function () { /* temporary network problem: try again at the next tick */ });
  }
  setInterval(poll, 4000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });

  function send() {
    var text = input.value.trim();
    if (!text) { showError('Please type a message.'); return; }
    if (sending) { return; }
    sending = true; sendBtn.disabled = true; showError('');
    fetch(api, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (res.ok && res.d.ok) { add(res.d.message); input.value = ''; toBottom(); }
        else { showError((res.d && res.d.error) || 'Your message could not be sent.'); }
      })
      .catch(function () { showError('Could not send. Please refresh the page and try again.'); })
      .then(function () { sending = false; sendBtn.disabled = false; input.focus(); });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); send(); });
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
})();
