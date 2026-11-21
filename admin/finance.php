<?php
// Cakes by Lady - Finances area. Uses the normal admin login (includes/auth.php).
// Each screen lives in admin/finance/<view>.php and handles its own form posts.
require '../includes/auth.php';
require_admin();
require '../includes/finance_lib.php';
define('IN_FINANCE', true);

$views = ['overview', 'orders', 'order', 'invoices', 'invoice', 'stock', 'costs', 'recipes', 'recipe', 'planner', 'expenses', 'tax', 'export', 'settings'];
$view = $_GET['view'] ?? 'overview';
if (!in_array($view, $views, true)) $view = 'overview';

// Stop with a clear message if the SQL file has not been imported yet.
try {
    db()->query('SELECT 1 FROM fin_order_meta LIMIT 1');
    db()->query('SELECT 1 FROM fin_settings LIMIT 1');
} catch (Throwable $t) {
    admin_head('Finances'); ?>
    <h1>Finances</h1>
    <p class="flash err">The Finances tables are not in the database yet. In phpMyAdmin, open your Cakes by Lady database, choose <strong>Import</strong> and import <code>cakes_by_lady_finances.sql</code>. Then refresh this page.</p>
    <?php admin_foot();
    exit;
}

fin_sync();
$s = fin_settings();
$orders = fin_orders();
$finance = fin_load_finance();
$products = fin_products();
$thisYear = fin_tax_year_of(time());
$taxYear = isset($_GET['year']) ? (int) $_GET['year'] : $thisYear;
if ($taxYear < 2000 || $taxYear > 2100) $taxYear = $thisYear;

/* ---------- helpers used by the screens ---------- */

function fin_redirect(string $url, ?string $message = null, string $type = 'success'): void
{
    if ($message !== null) $_SESSION['fin_flash'] = [$message, $type];
    header("Location: $url");
    exit;
}

function fin_tax_years(): array
{
    global $orders, $finance, $thisYear;
    $years = [$thisYear];
    foreach (fin_paid_orders($orders) as $o) $years[] = fin_tax_year_of($o['paid_at']);
    foreach ($finance['expenses'] as $x) $years[] = fin_tax_year_of($x['date']);
    $years = array_unique($years);
    rsort($years);
    return $years;
}

function fin_year_picker(string $view, int $year): void
{ ?>
    <form class="year-picker" method="get">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <label>Tax year
            <select name="year" onchange="this.form.submit()">
                <?php foreach (fin_tax_years() as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= fin_tax_year_label($y) ?> (6 Apr <?= $y ?> – 5 Apr <?= $y + 1 ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <noscript><button class="btn btn-small">Show</button></noscript>
    </form>
<?php }

// Everything the overview and tax screens need for one tax year.
// When VAT registered, turnover and expenses are counted without VAT.
function fin_year_figures(int $year): array
{
    global $orders, $finance, $s, $products;
    $paid = fin_paid_orders($orders, $year);
    $expenses = array_values(array_filter($finance['expenses'], fn($x) => fin_in_tax_year($x['date'], $year)));
    $months = [];
    for ($i = 0; $i < 12; $i++) {
        $t = mktime(0, 0, 0, 4 + $i, 1, $year);
        $months[date('Y-m', $t)] = ['label' => date('M y', $t), 'sales' => 0.0, 'expenses' => 0.0];
    }
    $gross = $vatOut = 0.0;
    foreach ($paid as $o) {
        $gross += $o['total'];
        $vatOut += $o['vat'];
        $m = substr($o['paid_at'], 0, 7);
        if (isset($months[$m])) $months[$m]['sales'] += $o['total'] - $o['vat'];
    }
    $spent = $vatIn = 0.0;
    $byCategory = [];
    foreach ($expenses as $x) {
        $spent += $x['amount'];
        $vatIn += $x['vat'];
        $net = $x['amount'] - $x['vat'];
        $byCategory[$x['category']] = ($byCategory[$x['category']] ?? 0) + $net;
        $m = substr($x['date'], 0, 7);
        if (isset($months[$m])) $months[$m]['expenses'] += $net;
    }
    arsort($byCategory);
    $turnover = $gross - $vatOut;
    $netExpenses = $spent - $vatIn;
    return [
        'paid' => $paid, 'expenses' => $expenses, 'gross' => $gross, 'vat_out' => $vatOut, 'vat_in' => $vatIn,
        'turnover' => $turnover, 'net_expenses' => $netExpenses, 'by_category' => $byCategory, 'months' => $months,
        'cogs' => fin_cost_of_goods($paid, $products, $finance, $s),
        'tax' => fin_tax_estimate($turnover, $netExpenses, $s),
    ];
}

// Sales over the last 12 months, for the VAT registration threshold.
function fin_rolling_turnover(): float
{
    global $orders;
    $from = date('Y-m-d', strtotime('-12 months'));
    return array_sum(array_map(fn($o) => $o['total'] - $o['vat'], array_filter(fin_paid_orders($orders), fn($o) => substr($o['paid_at'], 0, 10) >= $from)));
}

function fin_status_badge(array $o): string
{
    $html = '<span class="pill pill-' . e($o['status']) . '">' . e(FIN_STATUSES[$o['status']] ?? $o['status']) . '</span>';
    if ($o['status'] !== 'cancelled') {
        $html .= $o['paid_at'] ? ' <span class="pill pill-paid">Paid</span>' : ' <span class="pill pill-unpaid">Unpaid</span>';
    }
    return $html;
}

function fin_payment_methods(): array
{
    global $s;
    return array_values(array_filter(array_map('trim', explode(',', $s['payment_methods'])))) ?: ['Cash'];
}

/* ---------- layout ---------- */

function fin_head(string $title, string $active): void
{
    global $orders, $products, $s;
    $newOrders = count(array_filter($orders, fn($o) => $o['status'] === 'new' && $o['paid_at']));
    $badge = fn($n) => $n ? ' <b class="badge">' . (int) $n . '</b>' : '';
    $items = [
        'overview' => ['📊', 'Overview'],
        'orders'   => ['🧾', 'Orders' . $badge($newOrders)],
        'invoices' => ['📄', 'Invoices &amp; receipts'],
        'stock'    => ['📦', 'Stock'],
        'costs'    => ['🥚', 'Ingredients &amp; packaging'],
        'recipes'  => ['🧮', 'Product costing &amp; prices'],
        'planner'  => ['📝', 'Production planner'],
        'expenses' => ['💳', 'Expenses'],
        'tax'      => ['🏛️', 'Tax &amp; VAT'],
        'settings' => ['🔔', 'Alerts &amp; settings'],
    ];
    $flash = $_SESSION['fin_flash'] ?? null;
    unset($_SESSION['fin_flash']);
    $logo = is_file(dirname(__DIR__) . '/assets/img/logo.png');
    $css = dirname(__DIR__) . '/assets/finance.css';
    ?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title) ?> | Cakes by Lady Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/finance.css?v=<?= is_file($css) ? filemtime($css) : 1 ?>">
</head>
<body class="fin">
<div class="fin-admin">
    <aside class="sidebar">
        <a class="sb-brand" href="dashboard.php">
            <?php if ($logo): ?><img src="../assets/img/logo.png" alt=""><?php endif; ?>
            <span>Cakes by Lady<small>Admin</small></span>
        </a>
        <nav>
            <a href="finance.php" class="sb-group open"><span>💷</span>Finances</a>
            <div class="sb-sub">
                <?php foreach ($items as $key => [$icon, $label]): ?>
                    <a href="finance.php<?= $key === 'overview' ? '' : '?view=' . $key ?>" class="<?= $active === $key ? 'active' : '' ?>"><span><?= $icon ?></span><?= $label ?></a>
                <?php endforeach; ?>
            </div>
        </nav>
        <div class="sb-foot">
            <a href="dashboard.php">← Main admin</a>
            <a href="../index.php" target="_blank">↗ View website</a>
            <form method="post" action="logout.php"><?= csrf_field() ?><button>⏻ Log out</button></form>
        </div>
    </aside>
    <main class="content">
        <?php if ($flash): ?><div class="alert alert-<?= e($flash[1]) ?>" role="status"><?= nl2br(e($flash[0])) ?></div><?php endif; ?>
<?php
}

function fin_foot(): void
{ ?>
    </main>
</div>
</body>
</html>
<?php }

require __DIR__ . "/finance/$view.php";
fin_foot();
