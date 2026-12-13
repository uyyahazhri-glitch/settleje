<?php
declare(strict_types=1);

/**
 * Customer > Feedback about ONE completed order (optional). Uses the existing `feedback` table and its existing fields only:
 *   submitted_by_role 'Customer', customer_id = the logged-in customer, order_id = the completed order (the one nullable column
 *   added by add_feedback_order.sql), rating (optional 1-5), comments (required text), status 'Pending' (existing default).
 * feedback.runner_id stays NULL for a customer's feedback (existing chk_feedback_submitter); the runner of the feedback is
 * always read through orders.runner_id, so it can never be forged from the browser. One customer feedback per order
 * (UNIQUE order_id + submitted_by_role). Nothing is written unless the customer submits the form: no default / empty rows.
 * The order's status is never touched here.
 */

require_once __DIR__ . '/customer_history.php';   // ct_id(), ct_time(), ch_* helpers

const CF_MAX_COMMENT = 1000;
const CF_MIN_COMMENT = 3;
const CF_PER_PAGE = 10;

/** A COMPLETED order of THIS customer with its runner, or null (missing / not theirs / not completed look the same). */
function cf_order(PDO $pdo, int $customerId, int $orderId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.order_datetime, o.completed_at, o.order_status, r.runner_id, r.name AS runner_name,
                (SELECT x.item_name FROM order_items x WHERE x.order_id = o.order_id ORDER BY x.order_item_id ASC LIMIT 1) AS item_name
           FROM orders o JOIN runners r ON r.runner_id = o.runner_id
          WHERE o.order_id = :o AND o.customer_id = :c AND o.order_status = 'Completed' LIMIT 1"
    );
    $stmt->execute([':o' => $orderId, ':c' => $customerId]);
    return $stmt->fetch() ?: null;
}

/** The feedback this customer already sent for this order, or null. */
function cf_existing(PDO $pdo, int $customerId, int $orderId): ?array
{
    $stmt = $pdo->prepare("SELECT feedback_id, rating, comments, created_at FROM feedback WHERE order_id = :o AND customer_id = :c AND submitted_by_role = 'Customer' LIMIT 1");
    $stmt->execute([':o' => $orderId, ':c' => $customerId]);
    return $stmt->fetch() ?: null;
}

/** Cleans the form. Returns [rating|null, comment, errors[]]. */
function cf_clean(array $in): array
{
    $err = [];
    $rating = null;
    $r = $in['rating'] ?? '';
    if (!is_string($r)) {
        $err['rating'] = 'Please choose a rating from 1 to 5, or leave it empty.';
    } elseif ($r !== '') {
        if (!preg_match('/^[1-5]$/', $r)) { $err['rating'] = 'Please choose a rating from 1 to 5, or leave it empty.'; } else { $rating = (int) $r; }
    }
    $c = $in['comments'] ?? null;
    $comment = '';
    if (!is_string($c)) {
        $err['comments'] = 'Please write your feedback.';
    } else {
        $comment = str_replace(["\r\n", "\r"], "\n", $c);
        $comment = preg_replace('/[^\P{C}\n\t]/u', '', $comment) ?? '';
        $comment = trim(preg_replace("/\n{3,}/", "\n\n", $comment) ?? '');
        if (mb_strlen($comment) < CF_MIN_COMMENT) { $err['comments'] = 'Please write a few words about your order (at least ' . CF_MIN_COMMENT . ' characters).'; }
        elseif (mb_strlen($comment) > CF_MAX_COMMENT) { $err['comments'] = 'Your feedback is too long (maximum ' . CF_MAX_COMMENT . ' characters).'; }
    }
    return [$rating, $comment, $err];
}

/**
 * Stores the feedback for a completed order of this customer. Returns ['ok' => bool, 'type' => success|info|error, 'message' => string].
 * Ownership and the Completed status are re-checked inside the transaction; a second submit never adds a second row.
 */
function cf_submit(PDO $pdo, int $customerId, int $orderId, ?int $rating, string $comment): array
{
    $fail = static fn (string $m): array => ['ok' => false, 'type' => 'error', 'message' => $m];
    $already = ['ok' => true, 'type' => 'info', 'message' => 'You have already sent feedback for order #' . $orderId . '. No changes were made.'];
    try {
        $pdo->beginTransaction();
        $sel = $pdo->prepare('SELECT order_id, customer_id, order_status FROM orders WHERE order_id = :o LIMIT 1 FOR UPDATE');
        $sel->execute([':o' => $orderId]);
        $o = $sel->fetch();
        if (!$o || (int) $o['customer_id'] !== $customerId || $o['order_status'] !== 'Completed') {
            $pdo->rollBack();
            return $fail('Feedback can only be sent for your own completed orders.');
        }
        if (cf_existing($pdo, $customerId, $orderId) !== null) {
            $pdo->rollBack();
            return $already;
        }
        $pdo->prepare("INSERT INTO feedback (submitted_by_role, customer_id, order_id, rating, comments) VALUES ('Customer', :c, :o, :r, :t)")
            ->execute([':c' => $customerId, ':o' => $orderId, ':r' => $rating, ':t' => $comment]);
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if ($ex->getCode() === '23000') {                       // the unique key won a race: same as "already sent"
            return $already;
        }
        error_log('SettleJe feedback error: ' . $ex->getMessage());
        return $fail('Something went wrong and your feedback was not saved. Please try again.');
    }
    return ['ok' => true, 'type' => 'success', 'message' => 'Thank you! Your feedback for order #' . $orderId . ' has been sent.'];
}

/**
 * This customer's COMPLETED orders (newest completion first) with their feedback, if any. Read-only.
 * Returns [rows, total, page, pages]. Rows: order_id, order_datetime, completed_at, runner_id, runner_name, item_name, item_count,
 * feedback_id (NULL = no feedback yet), rating.
 */
function cf_list(PDO $pdo, int $customerId, int $page): array
{
    $count = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE customer_id = :c AND order_status = 'Completed'");
    $count->execute([':c' => $customerId]);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / CF_PER_PAGE));
    $page  = max(1, min($page, $pages));
    $stmt = $pdo->prepare(
        "SELECT o.order_id, o.order_datetime, o.completed_at, r.runner_id, r.name AS runner_name,
                (SELECT x.item_name FROM order_items x WHERE x.order_id = o.order_id ORDER BY x.order_item_id ASC LIMIT 1) AS item_name,
                (SELECT COUNT(*) FROM order_items n WHERE n.order_id = o.order_id) AS item_count,
                f.feedback_id, f.rating
           FROM orders o
           JOIN runners r ON r.runner_id = o.runner_id
           LEFT JOIN feedback f ON f.order_id = o.order_id AND f.customer_id = o.customer_id AND f.submitted_by_role = 'Customer'
          WHERE o.customer_id = :c AND o.order_status = 'Completed'
          ORDER BY COALESCE(o.completed_at, o.order_datetime) DESC, o.order_id DESC
          LIMIT " . CF_PER_PAGE . ' OFFSET ' . (($page - 1) * CF_PER_PAGE)
    );
    $stmt->execute([':c' => $customerId]);
    return [$stmt->fetchAll(), $total, $page, $pages];
}
