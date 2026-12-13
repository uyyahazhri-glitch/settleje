<?php
declare(strict_types=1);

/**
 * Admin > Feedback Management. STRICTLY READ ONLY: this file contains SELECT statements only.
 * Uses the EXISTING `feedback` table; nothing is added, changed or deleted.
 *
 * A customer's feedback row has runner_id = NULL (chk_feedback_submitter), so the runner is read through the order:
 *   feedback.order_id -> orders.order_id -> orders.runner_id -> runners.runner_id   (name = runners.name)
 *   feedback.customer_id -> customers.customer_id                                    (name = customers.name)
 * Only submitted_by_role = 'Customer' rows are listed (runner feedback to admin is never shown). Every join is on a
 * primary key, so one feedback row can never become two result rows.
 */

const AF_PER_PAGE = 10;
const AF_SORTS = ['newest' => 'Newest first', 'oldest' => 'Oldest first'];

const AF_FROM = " FROM feedback f
    JOIN orders o    ON o.order_id    = f.order_id
    JOIN customers c ON c.customer_id = f.customer_id
    JOIN runners r   ON r.runner_id   = o.runner_id";
const AF_BASE = "f.submitted_by_role = 'Customer'";

function af_id($raw): ?int
{
    if (!is_string($raw) || !ctype_digit($raw) || strlen($raw) > 12 || (int) $raw < 1) {
        return null;
    }
    return (int) $raw;
}

function af_code(int $id): string
{
    return 'FB-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

function af_when(?string $ts): string
{
    $t = $ts ? strtotime($ts) : false;
    return $t === false ? '—' : date('d M Y, g:i A', $t);
}

/** Request values -> safe filters. rating: '' = all, '1'..'5', or 'none'. */
function af_filters(array $src): array
{
    $q = trim((string) ($src['q'] ?? ''));
    $q = mb_check_encoding($q, 'UTF-8') ? mb_substr(preg_replace('/\s+/u', ' ', $q) ?? '', 0, 100) : '';
    $rating = (string) ($src['rating'] ?? '');
    $sort   = (string) ($src['sort'] ?? '');
    return [
        'q'      => $q,
        'rating' => (in_array($rating, ['1', '2', '3', '4', '5'], true) || $rating === 'none') ? $rating : '',
        'sort'   => isset(AF_SORTS[$sort]) ? $sort : 'newest',
        'page'   => max(1, (int) ($src['page'] ?? 1)),
    ];
}

function af_query(array $f, array $override = []): string
{
    $f = array_merge($f, $override);
    $p = [];
    foreach (['q', 'rating'] as $k) {
        if ($f[$k] !== '') {
            $p[$k] = $f[$k];
        }
    }
    if ($f['sort'] !== 'newest') {
        $p['sort'] = $f['sort'];
    }
    if ((int) $f['page'] > 1) {
        $p['page'] = (int) $f['page'];
    }
    return $p ? '?' . http_build_query($p) : '';
}

/** [where, params]. Search: order ID (digits only, optional #) or customer / runner name. */
function af_where(array $f): array
{
    $where = [AF_BASE];
    $params = [];
    if ($f['q'] !== '') {
        if (preg_match('/^#?\s*(\d{1,12})$/', $f['q'], $m)) {
            // '|' is the LIKE escape character (same as the other admin lists), so typed % and _ stay literal.
            // digits only (optionally "#12") = an order ID, not a name
            $or = ['f.order_id = :qo'];
            $params[':qo'] = (int) $m[1];
        } else {
            $like = '%' . preg_replace('/[|%_]/', '|$0', $f['q']) . '%';
            $or = ["c.name LIKE :qc ESCAPE '|'", "r.name LIKE :qr ESCAPE '|'"];
            $params[':qc'] = $like;
            $params[':qr'] = $like;
        }
        $where[] = '(' . implode(' OR ', $or) . ')';
    }
    if ($f['rating'] === 'none') {
        $where[] = 'f.rating IS NULL';
    } elseif ($f['rating'] !== '') {
        $where[] = 'f.rating = :rt';
        $params[':rt'] = (int) $f['rating'];
    }
    return ['WHERE ' . implode(' AND ', $where), $params];
}

/** [rows, total, page, pages]. */
function af_list(PDO $pdo, array $f): array
{
    [$where, $params] = af_where($f);
    $cnt = $pdo->prepare('SELECT COUNT(*)' . AF_FROM . " {$where}");
    $cnt->execute($params);
    $total = (int) $cnt->fetchColumn();
    $pages = max(1, (int) ceil($total / AF_PER_PAGE));
    $page  = min((int) $f['page'], $pages);
    $dir   = $f['sort'] === 'oldest' ? 'ASC' : 'DESC';
    $stmt  = $pdo->prepare(
        'SELECT f.feedback_id, f.order_id, f.rating, f.comments, f.created_at, c.name AS customer_name, r.name AS runner_name'
        . AF_FROM . " {$where} ORDER BY f.created_at {$dir}, f.feedback_id {$dir} LIMIT " . AF_PER_PAGE . ' OFFSET ' . (($page - 1) * AF_PER_PAGE)
    );
    $stmt->execute($params);
    return [$stmt->fetchAll(), $total, $page, $pages];
}

/** Summary numbers for the cards: [total, average rating|null, rated count]. */
function af_stats(PDO $pdo): array
{
    $row = $pdo->query('SELECT COUNT(*) AS n, COUNT(f.rating) AS rated, AVG(f.rating) AS avg_rating' . AF_FROM . ' WHERE ' . AF_BASE)->fetch();
    return [(int) $row['n'], $row['avg_rating'] === null ? null : (float) $row['avg_rating'], (int) $row['rated']];
}

/** One customer feedback with order, customer and runner information, or null. */
function af_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(
        'SELECT f.feedback_id, f.order_id, f.rating, f.comments, f.created_at,
                c.customer_id, c.name AS customer_name, c.student_id AS customer_student_id,
                r.runner_id, r.name AS runner_name, r.student_id AS runner_student_id,
                o.order_datetime, o.completed_at, o.order_status, o.delivery_category, o.delivery_location'
        . AF_FROM . ' WHERE ' . AF_BASE . ' AND f.feedback_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

/** HTML: five stars only (filled = rating); the number is in the aria-label for screen readers. */
function af_stars(?int $r): string
{
    if ($r === null || $r < 1 || $r > 5) {
        return '<span class="fb-none">Not rated</span>';
    }
    return '<span class="fb-stars" role="img" aria-label="' . $r . ' out of 5"><span class="on">' . str_repeat('★', $r) . '</span><span class="off">'
        . str_repeat('★', 5 - $r) . '</span></span>';
}

/** Backend read-only guard: these pages answer GET/HEAD only. */
function af_require_read_only(): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit('Feedback Management is read-only.');
    }
}
