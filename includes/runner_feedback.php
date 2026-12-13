<?php
declare(strict_types=1);

/**
 * Runner > Feedback. READ ONLY. Uses the EXISTING `feedback` table (nothing is added, changed or deleted here):
 *   feedback.feedback_id, order_id, customer_id, rating, comments, created_at, submitted_by_role.
 * A customer's feedback row has runner_id = NULL (chk_feedback_submitter), so the runner of a feedback is ALWAYS read through
 * orders.runner_id = the logged-in runner (from the session). The customer's name comes from customers.name; no phone, e-mail
 * or student id is read. The feedback table has no category column, so none is shown. Only SELECT statements live in this file.
 */

const RF_PER_PAGE = 10;

/** Positive integer from a request value, or null. */
function rf_id($raw): ?int
{
    if (!is_string($raw) || !ctype_digit($raw) || strlen($raw) > 12 || (int) $raw < 1) {
        return null;
    }
    return (int) $raw;
}

function rf_code(int $id): string
{
    return 'FB-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

function rf_when(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '—' : date('d M Y, g:i A', $t);
}

/** "★★★★☆" (stars only) or "Not rated". */
function rf_rating(?int $r): string
{
    if ($r === null || $r < 1 || $r > 5) {
        return 'Not rated';
    }
    return str_repeat('★', $r) . str_repeat('☆', 5 - $r);
}

const RF_FROM = " FROM feedback f
    JOIN orders o ON o.order_id = f.order_id
    JOIN customers c ON c.customer_id = f.customer_id
   WHERE o.runner_id = :runner AND f.submitted_by_role = 'Customer'";

/** [rows, total, page, pages] of the logged-in runner's customer feedback, newest first. */
function rf_list(PDO $pdo, int $runnerId, int $page): array
{
    $cnt = $pdo->prepare('SELECT COUNT(*)' . RF_FROM);
    $cnt->execute([':runner' => $runnerId]);
    $total = (int) $cnt->fetchColumn();
    $pages = max(1, (int) ceil($total / RF_PER_PAGE));
    $page  = min(max(1, $page), $pages);
    $stmt  = $pdo->prepare(
        'SELECT f.feedback_id, f.order_id, f.rating, f.comments, f.created_at, c.name AS customer_name' . RF_FROM . '
         ORDER BY f.created_at DESC, f.feedback_id DESC LIMIT ' . RF_PER_PAGE . ' OFFSET ' . (($page - 1) * RF_PER_PAGE)
    );
    $stmt->execute([':runner' => $runnerId]);
    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** One feedback of THIS runner's order, or null (missing and "someone else's" look exactly the same). */
function rf_find(PDO $pdo, int $runnerId, int $feedbackId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT f.feedback_id, f.order_id, f.rating, f.comments, f.created_at, c.name AS customer_name,
                o.order_datetime, o.completed_at, o.order_status, o.delivery_category, o.delivery_location,
                (SELECT x.item_name FROM order_items x WHERE x.order_id = o.order_id ORDER BY x.order_item_id ASC LIMIT 1) AS item_name' . RF_FROM . '
           AND f.feedback_id = :fb LIMIT 1'
    );
    $stmt->execute([':runner' => $runnerId, ':fb' => $feedbackId]);
    return $stmt->fetch() ?: null;
}
