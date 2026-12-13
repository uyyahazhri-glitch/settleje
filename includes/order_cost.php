<?php
declare(strict_types=1);

/**
 * Actual item cost, entered by the runner INSIDE the order chat (no new page, no new table, no new column).
 *
 *   "Price submitted"  = orders.item_cost > 0   (orders.item_cost is 0.00 until the runner enters it; the entry must be > 0)
 *   "Revision pending" = the NEWEST price-related chat marker of the order is [[sys:revision]]
 *                        (markers are written only by the server: oc_clean() defuses "[[" in anything a user types)
 *   orders.total_amount is the database's generated column (item_cost + delivery_fee) and is NEVER written here.
 *
 * Workflow (Option B1, no "Confirm price" button):
 *   Runner   submit_cost       item cost > 0 -> orders.item_cost; payment row synced; a [[sys:price]] summary goes to the customer.
 *                              Allowed once; again ONLY after the customer asked for a revision. Never after the payment is Paid.
 *   Customer request_revision  writes a [[sys:revision]] marker. While it is the newest marker every payment action is blocked
 *                              (see op_action / op_can). The next runner submission resolves it.
 *
 * Payment consistency: when the runner submits a price that CHANGES the total, an existing unpaid payment row gets the new amount
 * and is reset to Pending without a proof (an old proof is never reused for a different amount). A Cash order whose payment row
 * does not exist yet gets it here, with the final total. Everything happens in one transaction with the order row locked.
 *
 * Order status is never touched (Pending -> In Progress -> Delivered -> Completed stays as it was).
 */

require_once __DIR__ . '/order_chat.php';

/** Statuses in which the price can be entered / revised (the same window in which payment can be arranged). */
const PC_STATUSES = ['Accepted', 'In Progress', 'Delivered'];
const PC_MAX_COST = 9999.99;

/** Validates a typed amount. Returns [normalised "12.00", error]. Only plain decimals are accepted (no sign, exponent, comma, spaces inside). */
function pc_parse($raw): array
{
    if (!is_string($raw) && !is_int($raw) && !is_float($raw)) {
        return ['', 'Please enter the item cost.'];
    }
    $t = trim((string) $raw);
    if ($t === '') {
        return ['', 'Please enter the item cost.'];
    }
    if (!preg_match('/^(?:RM\s?)?(\d{1,4})(?:\.(\d{1,2}))?$/i', $t, $m)) {
        return ['', 'Please enter a valid amount in RM, for example 12.50 (numbers only).'];
    }
    $v = (float) ($m[1] . '.' . ($m[2] ?? '0'));
    if ($v <= 0.0) {
        return ['', 'The item cost must be greater than RM 0.00.'];
    }
    if ($v > PC_MAX_COST) {
        return ['', 'The item cost cannot be more than RM ' . number_format(PC_MAX_COST, 2) . '.'];
    }
    return [number_format($v, 2, '.', ''), ''];
}

/** 'price' | 'revision' | null: the newest price-related marker of this order (read inside the caller's transaction when needed). */
function pc_marker(PDO $pdo, int $orderId): ?string
{
    $stmt = $pdo->prepare(
        "SELECT CASE WHEN message_text LIKE '[[sys:revision]]%' THEN 'revision' ELSE 'price' END
           FROM order_messages
          WHERE order_id = :o AND (message_text LIKE '[[sys:price]]%' OR message_text LIKE '[[sys:revision]]%')
          ORDER BY message_id DESC LIMIT 1"
    );
    $stmt->execute([':o' => $orderId]);
    $v = $stmt->fetchColumn();
    return $v === false || $v === null ? null : (string) $v;
}

/** SQL fragment for oc_find(): the newest marker as a column named cost_marker. */
const PC_MARKER_SQL = "(SELECT CASE WHEN mk.message_text LIKE '[[sys:revision]]%' THEN 'revision' ELSE 'price' END
        FROM order_messages mk WHERE mk.order_id = o.order_id AND (mk.message_text LIKE '[[sys:price]]%' OR mk.message_text LIKE '[[sys:revision]]%')
        ORDER BY mk.message_id DESC LIMIT 1) AS cost_marker";

/** ['submitted' => bool, 'revision' => bool, 'ready' => bool] from an oc_find() row. ready = price known AND no revision open. */
function pc_state(array $order): array
{
    $submitted = (float) ($order['item_cost'] ?? 0) > 0;
    $revision = ($order['cost_marker'] ?? null) === 'revision';
    return ['submitted' => $submitted, 'revision' => $revision, 'ready' => $submitted && !$revision];
}

/** Runner may type a price now? (first entry, or answering an open revision request; never when Paid). */
function pc_runner_can_submit(array $order, ?array $payment): bool
{
    if (!in_array($order['order_status'], PC_STATUSES, true) || ($payment['payment_status'] ?? null) === 'Paid') {
        return false;
    }
    $s = pc_state($order);
    return !$s['submitted'] || $s['revision'];
}

/** Customer may ask for a revision now? (price known, none open yet, not Paid). */
function pc_customer_can_revise(array $order, ?array $payment): bool
{
    if (!in_array($order['order_status'], PC_STATUSES, true) || ($payment['payment_status'] ?? null) === 'Paid') {
        return false;
    }
    $s = pc_state($order);
    return $s['submitted'] && !$s['revision'];
}

function pc_money($v): string
{
    return 'RM' . number_format((float) $v, 2, '.', '');
}

/** Runner submits (or, after a revision request, re-submits) the actual item cost. Returns ['ok','error','info','message']. */
function pc_submit(PDO $pdo, array $order, int $runnerId, $raw): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'error' => $m, 'info' => '', 'message' => null];
    [$cost, $err] = pc_parse($raw);
    if ($err !== '') {
        return $fail($err);
    }
    $orderId = (int) $order['order_id'];
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT order_id, order_status, item_cost, delivery_fee, total_amount, customer_id, runner_id, payment_preference FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $lock->execute([':o' => $orderId]);
        $o = $lock->fetch();
        if (!$o || (int) $o['runner_id'] !== $runnerId) {
            $pdo->rollBack();
            return $fail('Order conversation not found.');
        }
        if (!in_array($o['order_status'], PC_STATUSES, true)) {
            $pdo->rollBack();
            return $fail($o['order_status'] === 'Pending'
                ? 'Accept the order first, then enter the actual item cost.'
                : 'This order is ' . $o['order_status'] . ', so the item cost can no longer be entered.');
        }
        $pay = $pdo->prepare('SELECT payment_method, payment_status, amount FROM payments WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $pay->execute([':o' => $orderId]);
        $p = $pay->fetch() ?: null;
        $submitted = (float) $o['item_cost'] > 0;
        $revision = pc_marker($pdo, $orderId) === 'revision';
        if (($p['payment_status'] ?? null) === 'Paid') {
            $pdo->rollBack();
            return $fail('This order has already been paid, so the item cost cannot be changed here.');
        }
        if ($submitted && !$revision) {
            $pdo->rollBack();
            return $fail('The item cost (' . pc_money($o['item_cost']) . ') has already been submitted. You can change it only if the customer requests a price revision.');
        }

        $changed = abs((float) $cost - (float) $o['item_cost']) >= 0.005;
        if ($changed) {
            $upd = $pdo->prepare('UPDATE orders SET item_cost = :c WHERE order_id = :o AND runner_id = :r AND order_status IN (\'Accepted\', \'In Progress\', \'Delivered\')');
            $upd->execute([':c' => $cost, ':o' => $orderId, ':r' => $runnerId]);
            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                return $fail('The item cost could not be saved. Please try again.');
            }
        }
        $tot = $pdo->prepare('SELECT item_cost, delivery_fee, total_amount FROM orders WHERE order_id = :o LIMIT 1');
        $tot->execute([':o' => $orderId]);
        $n = $tot->fetch();
        $total = $n['total_amount'];

        // keep the payment row on the FINAL total; an old proof never survives an amount change
        $reset = false;
        if ($p !== null) {
            if (abs((float) $p['amount'] - (float) $total) >= 0.005) {
                $pdo->prepare("UPDATE payments SET amount = :a, payment_status = 'Pending', payment_proof_path = NULL, verified_by_runner_id = NULL, verified_at = NULL
                                WHERE order_id = :o AND payment_status IN ('Pending', 'Awaiting Verification', 'Rejected')")
                    ->execute([':a' => $total, ':o' => $orderId]);
                $reset = in_array($p['payment_status'], ['Awaiting Verification', 'Rejected'], true);
            }
        } elseif (($o['payment_preference'] ?? null) === 'Cash') {
            $pdo->prepare("INSERT INTO payments (order_id, payment_method, amount, payment_status) VALUES (:o, 'Cash', :a, 'Pending')")
                ->execute([':o' => $orderId, ':a' => $total]);
        }

        $text = "[[sys:price]]\nOrder: #" . $orderId . "\nItem cost: " . number_format((float) $n['item_cost'], 2, '.', '')
              . "\nDelivery fee: " . number_format((float) $n['delivery_fee'], 2, '.', '')
              . "\nTotal payment: " . number_format((float) $total, 2, '.', '')
              . "\nRevised: " . ($submitted ? 'yes' : 'no')
              . ($reset ? "\nNote: Any earlier payment proof no longer applies. Please pay the updated total." : '');
        $row = oc_insert($pdo, $o + ['order_id' => $orderId], 'runner', $runnerId, $text);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('SettleJe item cost error: ' . $ex->getMessage());
        return $fail('Something went wrong and nothing was changed. Please try again.');
    }
    return ['ok' => true, 'error' => '', 'message' => $row,
            'info' => ($submitted ? 'Revised item cost submitted' : 'Item cost submitted') . ': ' . pc_money($n['item_cost']) . ' + ' . pc_money($n['delivery_fee']) . ' = ' . pc_money($total) . '. The customer has been sent the updated total.'];
}

/** Customer asks the runner to review the price. Payment stays paused until the runner submits again. */
function pc_request_revision(PDO $pdo, array $order, int $customerId): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'error' => $m, 'info' => '', 'message' => null];
    $orderId = (int) $order['order_id'];
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT order_id, order_status, item_cost, customer_id, runner_id FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $lock->execute([':o' => $orderId]);
        $o = $lock->fetch();
        if (!$o || (int) $o['customer_id'] !== $customerId) {
            $pdo->rollBack();
            return $fail('Order conversation not found.');
        }
        if (!in_array($o['order_status'], PC_STATUSES, true)) {
            $pdo->rollBack();
            return $fail('This order is ' . $o['order_status'] . ', so a price revision can no longer be requested.');
        }
        if ((float) $o['item_cost'] <= 0) {
            $pdo->rollBack();
            return $fail('The runner has not entered the item cost yet.');
        }
        $pay = $pdo->prepare('SELECT payment_status FROM payments WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $pay->execute([':o' => $orderId]);
        if ($pay->fetchColumn() === 'Paid') {
            $pdo->rollBack();
            return $fail('This order has already been paid, so the price can no longer be revised here. Please talk to the runner in the chat.');
        }
        if (pc_marker($pdo, $orderId) === 'revision') {
            $pdo->rollBack();
            return ['ok' => true, 'error' => '', 'message' => null, 'info' => 'A price revision has already been requested. Waiting for the runner to update the item cost.'];
        }
        $row = oc_insert($pdo, $o + ['order_id' => $orderId], 'customer', $customerId,
            "[[sys:revision]]\nPrice revision requested. Payment is paused until the runner submits the item cost again. You can discuss the price here.");
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('SettleJe price revision error: ' . $ex->getMessage());
        return $fail('Something went wrong and nothing was changed. Please try again.');
    }
    return ['ok' => true, 'error' => '', 'message' => $row, 'info' => 'Price revision requested. The runner has been notified in this chat.'];
}
