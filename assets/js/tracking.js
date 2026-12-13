/* Order Tracking: refreshes order progress from the database every 10 seconds (no full page reload).
   All text is inserted with textContent, never as HTML. */
(function () {
  var list = document.getElementById('track-list'), detail = document.getElementById('track-detail');
  var root = list || detail;
  if (!root) { return; }
  var api = root.dataset.api;

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
  function steps(data, compact) {
    var ol = el('ol', 'track-steps' + (compact ? ' compact' : ''));
    data.forEach(function (s) {
      var li = el('li', 'track-step is-' + s.state); li.appendChild(el('span', 'track-dot')); li.lastChild.setAttribute('aria-hidden', 'true');
      var t = el('div', 'track-text'); t.appendChild(el('strong', '', s.label));
      if (!compact) { if (s.time) { t.appendChild(el('small', '', s.time)); } if (s.note) { t.appendChild(el('small', 'track-note', s.note)); } }
      li.appendChild(t); ol.appendChild(li);
    });
    return ol;
  }
  function badge(o) { var b = el('span', 'status-badge ' + o.badge, o.status); return b; }
  function put(node, child) { if (!node) { return; } while (node.firstChild) { node.removeChild(node.firstChild); } node.appendChild(child); }
  function setText(node, text) { if (node) { node.textContent = text; } }

  function applyTo(container, o, compact) {
    put(container.querySelector('[data-badge]'), badge(o));
    setText(container.querySelector('[data-summary]'), o.summary);
    put(container.querySelector('[data-steps]'), steps(o.steps, compact));
    setText(container.querySelector('[data-total]'), o.total);
    setText(container.querySelector('[data-item-cost]'), o.item_cost);
    var pay = container.querySelector('[data-payment]'), row = container.querySelector('[data-payment-row]');
    if (pay && o.payment) { pay.textContent = o.payment; if (row) { row.hidden = false; } }
    container.dataset.status = o.status;
    // the Confirm Received button + notice exist only while Delivered: when that changes, redraw the page from the server
    var want = o.can_confirm ? '1' : '0';
    if (container.dataset.canConfirm !== undefined && container.dataset.canConfirm !== want) { needReload = true; }
  }
  var needReload = false;

  function poll() {
    if (document.hidden) { return; }
    needReload = false;
    var url = detail ? api + '?order=' + encodeURIComponent(detail.dataset.order) : api + '?view=' + encodeURIComponent(list.dataset.view) + '&page=' + encodeURIComponent(list.dataset.page);
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) { return; }
        if (detail) {
          var o = d.orders[0], reload = o.status !== detail.dataset.status && (o.closed !== detail.querySelector('.track-hero').classList.contains('is-closed'));
          applyTo(detail, o, false);
          put(document.querySelector('h1 [data-badge]'), badge(o));   // the heading badge sits outside #track-detail
          if (reload || needReload) { location.reload(); }          // e.g. the order was rejected / cancelled: show the matching buttons
        } else {
          var known = {}, changed = false, ids = d.orders.map(function (o) { return String(o.id); });
          Array.prototype.forEach.call(list.querySelectorAll('.track-card'), function (c) { known[c.dataset.order] = c; });
          if (ids.length !== Object.keys(known).length) { changed = true; }
          d.orders.forEach(function (o) {
            var c = known[o.id]; if (!c) { changed = true; return; }
            applyTo(c, o, true);
          });
          // tab numbers follow the database; the Rejected / Cancelled tab appears by reload the first time it is needed
          if (d.counts) {
            Array.prototype.forEach.call(document.querySelectorAll('.track-tab'), function (t) {
              var n = t.querySelector('[data-count]'); if (n && d.counts[t.dataset.view] !== undefined) { n.textContent = d.counts[t.dataset.view]; }
            });
            if (d.counts.closed > 0 && !document.querySelector('.track-tab[data-view="closed"]')) { changed = true; }
          }
          if (changed || needReload) { location.reload(); }          // a new order appeared, one moved out of this filter, or a Confirm Received button must show / hide
        }
      }).catch(function () { /* temporary network problem: try again at the next tick */ });
  }
  setInterval(poll, 10000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
})();
