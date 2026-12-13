<?php
declare(strict_types=1);

/** Chat screen shared by the customer and runner pages (each page supplies its own sidebar / header). */

require_once __DIR__ . '/order_chat.php';
require_once __DIR__ . '/order_payment.php';
require_once __DIR__ . '/runner_admin.php';   // runner_availability_badge()

/** One chat message as HTML (chat.js builds the same markup for messages that arrive while the page is open). */
function oc_render_message(array $m, string $peerName, string $api, int $orderId): void
{
    $kind = $m['kind'];
    if ($kind === 'price') { ?>
      <div class="msg notice tone-price" data-id="<?= (int) $m['id'] ?>">
        <div class="price-card">
          <strong class="price-title">Order Payment Update</strong>
          <span class="price-order">Order ID: #<?= (int) $m['order'] ?></span>
          <dl class="price-lines">
            <div><dt>Item Cost</dt><dd>RM<?= e($m['item']) ?></dd></div>
            <div><dt>Delivery Fee</dt><dd>RM<?= e($m['fee']) ?></dd></div>
            <div class="price-total"><dt>Total Payment</dt><dd>RM<?= e($m['total']) ?></dd></div>
          </dl>
          <span class="status-badge status-progress price-badge">PRICE UPDATED</span>
          <span class="price-text"><?= $m['mine'] ? 'You updated the actual item cost. The customer has been sent this total.' : 'Your runner has updated the actual item cost. Please review the updated total amount before proceeding with payment.' ?></span>
          <?php if ($m['note'] !== ''): ?><span class="price-note"><?= e($m['note']) ?></span><?php endif; ?>
        </div>
        <time class="msg-time" title="<?= e($m['full']) ?>"><?= e($m['time']) ?></time>
      </div>
<?php return; }
    if ($kind === 'notice') { ?>
      <div class="msg notice tone-<?= e($m['tone']) ?>" data-id="<?= (int) $m['id'] ?>">
        <?php if ($m['tone'] === 'pref'): ?>
        <div class="pref-card"><strong class="pref-title">Order Payment Preference</strong><span class="pref-line"><?= e($m['text']) ?></span></div>
        <?php else: ?>
        <div class="notice-text"><?= e($m['text']) ?></div>
        <?php endif; ?>
        <time class="msg-time" title="<?= e($m['full']) ?>"><?= e($m['time']) ?></time>
      </div>
<?php return; } ?>
      <div class="msg <?= $m['mine'] ? 'mine' : 'theirs' ?>" data-id="<?= (int) $m['id'] ?>">
        <span class="msg-who"><?= $m['mine'] ? 'You' : e($peerName) ?></span>
        <?php if ($kind === 'image'): $src = url($api) . '?order=' . $orderId . '&file=' . $m['file']; ?>
        <div class="bubble bubble-image"><a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="<?= e($m['label']) ?>" loading="lazy"></a><span class="img-label"><?= e($m['label']) ?></span></div>
        <?php elseif ($kind === 'bank'): ?>
        <div class="bubble bubble-bank"><strong>Bank details</strong><dl>
          <?php foreach ($m['lines'] as [$label, $value]): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach; ?>
        </dl></div>
        <?php else: ?>
        <div class="bubble"><?= e($m['text']) ?></div>
        <?php endif; ?>
        <time class="msg-time" title="<?= e($m['full']) ?>"><?= e($m['time']) ?></time>
      </div>
<?php
}

/**
 * $o = ['role' => 'customer'|'runner', 'page' => chatbox page path, 'api' => api path,
 *       'order' => row|null, 'list' => rows, 'messages' => view rows]
 */
function oc_render(array $o): void
{
    $role = $o['role']; $order = $o['order']; $page = $o['page'];
    $isCustomer = $role === 'customer';
    ?>
<div class="chat-shell">
  <aside class="panel chat-list" aria-label="Order conversations">
    <h2 class="chat-list-title">Your orders</h2>
    <?php if ($o['list']): ?>
    <ul>
      <?php foreach ($o['list'] as $c):
          $name = $isCustomer ? $c['runner_name'] : $c['customer_name'];
          $active = $order && (int) $c['order_id'] === (int) $order['order_id']; ?>
      <li>
        <a class="chat-item<?= $active ? ' is-active' : '' ?>" href="<?= e(url($page) . '?order=' . (int) $c['order_id']) ?>"<?= $active ? ' aria-current="true"' : '' ?>>
          <span class="chat-avatar sm" aria-hidden="true"><?= e(admin_initials($name)) ?></span>
          <span class="chat-item-body">
            <strong>Order #<?= (int) $c['order_id'] ?></strong>
            <small><?= e($name) ?> · <?= $c['last_text'] !== null ? e(mb_strimwidth(oc_preview((string) $c['last_text']), 0, 30, '…')) : e(mb_strimwidth((string) ($c['item_name'] ?? 'No messages yet'), 0, 30, '…')) ?></small>
          </span>
          <span class="chat-item-meta"><?= order_status_badge($c['order_status']) ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="muted chat-list-empty"><?= $isCustomer ? 'No orders yet.' : 'No orders have been assigned to you yet.' ?></p>
    <?php endif; ?>
  </aside>

  <section class="panel chat-main" aria-label="Chat">
  <?php if ($order):
      $peerName = $isCustomer ? $order['runner_name'] : $order['customer_name'];
      $d = co_unpack_details($order['item_details']);
      $open = oc_is_open($order); ?>
    <header class="chat-head">
      <span class="chat-avatar" aria-hidden="true"><?= e(admin_initials($peerName)) ?></span>
      <div class="chat-head-text">
        <h2><?= e($peerName) ?></h2>
        <p class="muted">
          Order #<?= (int) $order['order_id'] ?> · <span data-order-status><?= order_status_badge($order['order_status']) ?></span>
          <?php if ($isCustomer): ?> · <span data-peer-status><?= runner_availability_badge($order['runner_availability']) ?></span><?php else: ?> · Customer<?php endif; ?>
        </p>
      </div>
    </header>
    <details class="order-card" open>
      <summary>Order details</summary>
      <dl class="summary compact">
        <div><dt>Item</dt><dd><?= e((string) $order['item_name']) ?> × <?= (int) $order['quantity'] ?></dd></div>
        <?php if ($d['details'] !== ''): ?><div><dt>Description</dt><dd><?= e($d['details']) ?></dd></div><?php endif; ?>
        <div><dt>Category</dt><dd><?= e($order['delivery_category']) ?></dd></div>
        <div><dt>Pickup</dt><dd><?= $d['pickup'] !== '' ? e($d['pickup']) : '—' ?></dd></div>
        <div><dt>Deliver to</dt><dd><?= e($order['delivery_location']) ?></dd></div>
        <?php if ($d['instructions'] !== ''): ?><div><dt>Instructions</dt><dd><?= e($d['instructions']) ?></dd></div><?php endif; ?>
        <div><dt>Delivery fee</dt><dd data-cost-fee><?= e(order_money($order['delivery_fee'])) ?></dd></div>
        <div><dt>Item cost</dt><dd data-cost-item><?= (float) $order['item_cost'] > 0 ? e(order_money($order['item_cost'])) : 'Not entered yet' ?></dd></div>
        <div><dt>Total</dt><dd><strong data-cost-total><?= e(order_money($order['total_amount'])) ?></strong></dd></div>
        <?php if (!$isCustomer): ?><div><dt>Customer phone</dt><dd><?= e($order['customer_phone']) ?></dd></div><?php endif; ?>
        <div><dt>Placed</dt><dd><?= e(oc_time_full($order['order_datetime'])) ?></dd></div>
      </dl>
    </details>
    <?php try { $payRow = op_get(db(), (int) $order['order_id']); } catch (PDOException $ex) { error_log('SettleJe chat payment read error: ' . $ex->getMessage()); $payRow = null; }
          $pay = op_view($payRow, $order, $role); ?>
    <section class="pay-strip" id="pay-strip" aria-label="Payment" data-payment="<?= e(json_encode($pay, JSON_UNESCAPED_UNICODE)) ?>">
      <p class="pay-line"><strong>Payment</strong>
        <?php if ($pay['exists']): ?><span class="status-badge <?= e($pay['badge']) ?>"><?= e($pay['status']) ?></span> <span class="muted"><?= e($pay['method']) ?> · <?= e($pay['amount']) ?></span>
        <?php else: ?><span class="muted"><?= $isCustomer ? 'The runner has not sent payment instructions yet.' : 'No payment instructions sent yet.' ?></span><?php endif; ?></p>
    </section>
    <div id="chat-messages" class="chat-messages" role="log" aria-live="polite" tabindex="0"
         data-api="<?= e(url($o['api'])) ?>" data-order="<?= (int) $order['order_id'] ?>" data-peer="<?= e($peerName) ?>">
      <p class="chat-empty"<?= $o['messages'] ? ' hidden' : '' ?>>No messages yet. <?= $open ? 'Say hello to ' . e($peerName) . ' below.' : '' ?></p>
      <?php foreach ($o['messages'] as $m) { oc_render_message($m, $peerName, $o['api'], (int) $order['order_id']); } ?>
    </div>
    <p class="chat-error" id="chat-error" role="alert" hidden></p>
    <p class="chat-closed muted" id="chat-closed"<?= $open ? ' hidden' : '' ?>>This order is <?= e($order['order_status']) ?>, so the chat is read-only.</p>
    <form class="chat-form" id="chat-form" method="post" action="<?= e(url($o['api'])) ?>"<?= $open ? '' : ' hidden' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
      <label for="chat-input" class="sr-only">Type your message</label>
      <textarea id="chat-input" name="message" rows="2" maxlength="<?= OC_MAX_LENGTH ?>" placeholder="Type a message…" title="Enter to send, Shift+Enter for a new line" required></textarea>
      <button type="submit" class="btn btn-primary" id="chat-send">Send</button>
    </form>
  <?php else: ?>
    <div class="empty-state chat-none">
      <p><strong><?= $isCustomer ? 'No order conversation yet.' : 'Select an order to read and reply.' ?></strong></p>
      <?php if ($isCustomer): ?>
        <p class="muted">Each confirmed order gets its own chat with the runner. Place an order to start.</p>
        <a class="btn btn-primary btn-sm" href="<?= e(url('customer/select_runner.php')) ?>">Select Runner</a>
      <?php else: ?>
        <p class="muted">When a customer confirms an order with you, its chat appears here.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  </section>
</div>
<?php
}
