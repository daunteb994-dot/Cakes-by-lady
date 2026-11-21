<?php
/**
 * Cakes by Lady - Finances.
 * Money maths, orders, stock, costings, expenses, the UK tax-year estimate, and
 * email/text alerts. Everything is stored in the fin_* tables
 * (see cakes_by_lady_finances.sql); your existing tables are only read, apart
 * from order status/fulfilled, product prices and manual sales, which are
 * written the same way the existing admin writes them.
 *
 * All function names start with fin_ so nothing clashes with the rest of the site.
 */
require_once __DIR__ . '/db.php';

const FIN_SITE_NAME = 'Cakes by Lady';
const FIN_UNITS = ['g' => 'g', 'ml' => 'ml', 'each' => 'each'];
const FIN_EXPENSE_CATEGORIES = [
    'Ingredients', 'Packaging', 'Cake boards & decorations', 'Equipment', 'Kitchen hire / rent', 'Utilities',
    'Travel & fuel', 'Marketing', 'Website & software', 'Insurance', 'Licences & training',
    'Class & event costs', 'Bank & card fees (incl. Stripe)', 'Other',
];
const FIN_STATUSES = ['new' => 'New', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

/* ---------------------------------------------------------------------
   Settings
   --------------------------------------------------------------------- */

function fin_default_settings(): array
{
    return [
        'alert_email' => '', 'alert_phone' => '',
        'alert_new_order' => true, 'alert_new_message' => true, 'alert_low_stock' => true,
        'low_stock_threshold' => 3,

        // Email sending through an email account (SMTP). InfinityFree blocks PHP mail().
        'smtp_host' => '', 'smtp_port' => 587, 'smtp_secure' => 'tls', 'smtp_user' => '', 'smtp_pass' => '',
        'from_email' => '', 'from_name' => '',

        // Text messages (Twilio)
        'sms_sid' => '', 'sms_token' => '', 'sms_from' => '',

        // Invoices and receipts
        'business_name' => '', 'business_address' => '', 'business_email' => '', 'business_phone' => '',
        'invoice_footer' => 'Thank you for your order!',
        'payment_methods' => 'Cash, Card, Bank transfer',
        'target_margin' => 60,

        // VAT
        'vat_registered' => false, 'vat_number' => '', 'vat_rate' => 20, 'vat_threshold' => 90000,

        // Income Tax and Class 4 NI (England, Wales & NI). Edit if they change or you live in Scotland.
        'personal_allowance' => 12570, 'basic_rate_limit' => 50270, 'higher_rate_limit' => 125140,
        'basic_rate' => 20, 'higher_rate' => 40, 'additional_rate' => 45,
        'ni_lower' => 12570, 'ni_upper' => 50270, 'ni_main_rate' => 6, 'ni_upper_rate' => 2,
        'other_income' => 0, 'use_trading_allowance' => true, 'trading_allowance' => 1000,
    ];
}

function fin_settings(bool $fresh = false): array
{
    static $s;
    if ($s !== null && !$fresh) return $s;
    $saved = [];
    try { $saved = db()->query('SELECT k, v FROM fin_settings')->fetchAll(PDO::FETCH_KEY_PAIR); } catch (Throwable $t) {}
    $s = fin_default_settings();
    foreach ($s as $k => $default) {
        if (!array_key_exists($k, $saved)) continue;
        $v = $saved[$k];
        $s[$k] = is_bool($default) ? $v === '1' : (is_int($default) || is_float($default) ? (float) $v : (string) $v);
    }
    return $s;
}

function fin_save_settings(array $new): void
{
    $st = db()->prepare('INSERT INTO fin_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    foreach (fin_default_settings() as $k => $default) {
        if (!array_key_exists($k, $new)) continue;
        $v = $new[$k];
        $st->execute([$k, is_bool($default) ? ($v ? '1' : '0') : (string) $v]);
    }
    fin_settings(true);
}

/* ---------------------------------------------------------------------
   Formatting and dates
   --------------------------------------------------------------------- */

function fin_money($amount): string
{
    return ($amount < 0 ? '-£' : '£') . number_format(abs((float) $amount), 2);
}

function fin_num($n, int $dp = 2): string
{
    // No thousands separator: these values also go into <input type="number">.
    return rtrim(rtrim(number_format((float) $n, $dp, '.', ''), '0'), '.');
}

function fin_order_number(int $id): string
{
    return 'CK' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
}

function fin_invoice_number($n): string
{
    return 'INV-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}

// UK tax years run 6 April to 5 April. Returns the starting year, e.g. 2026 for 2026/27.
function fin_tax_year_of($date): int
{
    $t = is_numeric($date) ? (int) $date : strtotime((string) $date);
    $y = (int) date('Y', $t);
    return date('Y-m-d', $t) >= "$y-04-06" ? $y : $y - 1;
}

function fin_tax_year_label(int $year): string
{
    return $year . '/' . substr((string) ($year + 1), -2);
}

function fin_in_tax_year($date, int $year): bool
{
    return $date && fin_tax_year_of($date) === $year;
}

function fin_vat_in(float $gross, float $rate): float
{
    return $rate > 0 ? $gross * $rate / (100 + $rate) : 0.0;
}

function fin_current_vat_rate(): float
{
    $s = fin_settings();
    return $s['vat_registered'] ? (float) $s['vat_rate'] : 0.0;
}

/* ---------------------------------------------------------------------
   Products and stock (products come from your existing products table)
   --------------------------------------------------------------------- */

function fin_products(): array
{
    $rows = rows('SELECT p.id, p.name, p.price_pence, p.category, p.visible, s.stock, s.low_alert_sent
                  FROM products p LEFT JOIN fin_stock s ON s.product_id = p.id
                  ORDER BY p.visible DESC, p.sort_order, p.name');
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'price' => (int) $r['price_pence'] / 100,
            'category' => (string) $r['category'], 'visible' => (int) $r['visible'] === 1,
            'stock' => $r['stock'] === null ? null : (int) $r['stock'], 'low_alert_sent' => (int) $r['low_alert_sent'] === 1,
        ];
    }
    return $out;
}

function fin_tracked(array $p): bool
{
    return $p['stock'] !== null;
}

/** Pieces left for one product, or null if it isn't stock-tracked (used by the basket). */
function fin_stock_of(int $productId): ?int
{
    try {
        $st = db()->prepare('SELECT stock FROM fin_stock WHERE product_id = ?');
        $st->execute([$productId]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? null : (int) $v;
    } catch (Throwable $t) {
        return null;
    }
}

/** $direction -1 takes stock (sale), +1 puts it back (cancelled order). */
function fin_adjust_stock(array $items, int $direction): void
{
    $st = db()->prepare('UPDATE fin_stock SET stock = GREATEST(0, stock + ?) WHERE product_id = ? AND stock IS NOT NULL');
    foreach ($items as $i) {
        if ($i['kind'] === 'product' && $i['product_id']) $st->execute([$direction * (int) $i['qty'], (int) $i['product_id']]);
    }
    fin_check_low_stock();
}

/** Sends one alert for products that just dropped below the low-stock level. Returns the names. */
function fin_check_low_stock(): array
{
    $s = fin_settings();
    $threshold = (int) $s['low_stock_threshold'];
    $low = [];
    foreach (fin_products() as $p) {
        if (!fin_tracked($p)) continue;
        if ($p['stock'] < $threshold) {
            if (!$p['low_alert_sent']) {
                $low[] = $p['name'] . ': ' . $p['stock'] . ' left';
                db()->prepare('UPDATE fin_stock SET low_alert_sent = 1 WHERE product_id = ?')->execute([$p['id']]);
            }
        } elseif ($p['low_alert_sent']) {
            db()->prepare('UPDATE fin_stock SET low_alert_sent = 0 WHERE product_id = ?')->execute([$p['id']]);
        }
    }
    if ($low) fin_notify_owner('stock', 'Low stock alert', "These products are under $threshold pieces:\n" . implode("\n", $low));
    return $low;
}

/* ---------------------------------------------------------------------
   Orders (your existing orders + order_items, plus fin_order_meta)
   --------------------------------------------------------------------- */

/**
 * Makes sure every paid order has a finance record and an invoice number.
 * Orders paid before the Finances section was installed get one too, dated
 * when the order was placed. It never changes stock.
 */
function fin_sync(): void
{
    $pdo = db();
    $pdo->prepare("INSERT IGNORE INTO fin_order_meta (order_id, source, paid_at, payment_method, vat_rate, stock_taken)
                   SELECT id, 'website', created, 'Card (Stripe)', ?, 0 FROM orders WHERE status = 'paid'")
        ->execute([fin_current_vat_rate()]);
    $ids = $pdo->query("SELECT m.order_id FROM fin_order_meta m JOIN orders o ON o.id = m.order_id
                        WHERE o.status = 'paid' AND m.invoice_no IS NULL ORDER BY m.paid_at, m.order_id")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) fin_assign_invoice((int) $id);
}

/** Gives a paid order the next invoice number (once). */
function fin_assign_invoice(int $orderId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("INSERT IGNORE INTO fin_settings (k, v) VALUES ('next_invoice_no', '1')");
        $n = (int) $pdo->query("SELECT v FROM fin_settings WHERE k = 'next_invoice_no' FOR UPDATE")->fetchColumn();
        $st = $pdo->prepare('UPDATE fin_order_meta SET invoice_no = ? WHERE order_id = ? AND invoice_no IS NULL');
        $st->execute([max(1, $n), $orderId]);
        if ($st->rowCount() === 1) {
            $pdo->prepare("UPDATE fin_settings SET v = ? WHERE k = 'next_invoice_no'")->execute([(string) (max(1, $n) + 1)]);
        }
        $pdo->commit();
    } catch (Throwable $t) {
        $pdo->rollBack();
        throw $t;
    }
}

/** Called from includes/stripe.php the moment Stripe confirms a website payment. */
function fin_order_paid(int $orderId): void
{
    db()->prepare("INSERT IGNORE INTO fin_order_meta (order_id, source, paid_at, payment_method, vat_rate, stock_taken)
                   VALUES (?, 'website', NOW(), 'Card (Stripe)', ?, 0)")->execute([$orderId, fin_current_vat_rate()]);
    fin_assign_invoice($orderId);
    $o = fin_order($orderId);
    if (!$o) return;
    if (!$o['stock_taken']) {
        db()->prepare('UPDATE fin_order_meta SET stock_taken = 1 WHERE order_id = ?')->execute([$orderId]);
        fin_adjust_stock($o['items'], -1);
    }
    $lines = implode("\n", array_map(fn($i) => $i['qty'] . ' x ' . $i['name'], $o['items']));
    fin_notify_owner('order', 'New paid order ' . $o['number'] . ' - ' . fin_money($o['total']),
        ($o['customer']['name'] ?: 'A customer') . " paid online.\n" . $lines);
}

/** Loads orders in the shape the finance screens use. Newest first. */
function fin_orders(?int $onlyId = null): array
{
    $where = $onlyId ? 'WHERE o.id = ' . (int) $onlyId : '';
    $rows = rows("SELECT o.*, m.order_id AS has_meta, m.source, m.workflow, m.fulfilment, m.paid_at, m.payment_method,
                         m.invoice_no, m.vat_rate, m.receipt_sent_at, m.receipt_error, m.admin_note, m.stock_taken
                  FROM orders o LEFT JOIN fin_order_meta m ON m.order_id = o.id $where ORDER BY o.id DESC");
    if (!$rows) return [];
    $items = [];
    $ids = implode(',', array_map(fn($r) => (int) $r['id'], $rows));
    foreach (rows("SELECT * FROM order_items WHERE order_id IN ($ids) ORDER BY id") as $i) {
        $items[(int) $i['order_id']][] = [
            'kind' => (string) $i['kind'], 'product_id' => $i['kind'] === 'product' ? (int) $i['ref_id'] : null,
            'name' => (string) $i['title'], 'price' => (int) $i['unit_pence'] / 100, 'qty' => (int) $i['qty'],
        ];
    }
    $out = [];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        $raw = (string) $r['status'];
        $paid = $raw === 'paid';
        $status = $raw === 'cancelled' ? 'cancelled' : ((int) $r['fulfilled'] === 1 ? 'completed' : (($r['workflow'] ?? '') === 'confirmed' ? 'confirmed' : 'new'));
        $lines = $items[$id] ?? [];
        $total = (int) $r['total_pence'] / 100;
        $rate = $r['has_meta'] ? (float) $r['vat_rate'] : fin_current_vat_rate();
        $out[] = [
            'id' => $id, 'number' => fin_order_number($id), 'created' => (string) $r['created'],
            'source' => $r['source'] ?: 'website', 'status' => $status, 'raw_status' => $raw,
            'customer' => ['name' => (string) $r['customer_name'], 'email' => (string) $r['customer_email'], 'phone' => (string) $r['phone']],
            'fulfilment' => $r['fulfilment'] ?: ($r['source'] === 'manual' ? 'in person' : 'online'),
            'notes' => (string) ($r['notes'] ?? ''),
            'items' => array_values(array_filter($lines, fn($i) => $i['kind'] !== 'delivery')),
            'delivery_fee' => array_sum(array_map(fn($i) => $i['kind'] === 'delivery' ? $i['price'] * $i['qty'] : 0, $lines)),
            'total' => $total, 'vat_rate' => $rate, 'vat' => round(fin_vat_in($total, $rate), 2),
            'paid_at' => $paid ? ($r['paid_at'] ?: (string) $r['created']) : null,
            'payment_method' => $paid ? ($r['payment_method'] ?: 'Card (Stripe)') : '',
            'invoice_no' => $r['invoice_no'] !== null ? (int) $r['invoice_no'] : null,
            'receipt_sent_at' => $r['receipt_sent_at'] ?? null, 'receipt_error' => $r['receipt_error'] ?? null,
            'admin_note' => (string) ($r['admin_note'] ?? ''), 'stock_taken' => (int) ($r['stock_taken'] ?? 0) === 1,
            'stripe' => (string) ($r['stripe_session'] ?? '') !== '',
        ];
    }
    return $out;
}

function fin_order(int $id): ?array
{
    return fin_orders($id)[0] ?? null;
}

function fin_paid_orders(array $orders, ?int $year = null): array
{
    return array_values(array_filter($orders, fn($o) => $o['paid_at'] && $o['status'] !== 'cancelled' && ($year === null || fin_in_tax_year($o['paid_at'], $year))));
}

function fin_meta_set(int $orderId, array $fields): void
{
    db()->prepare("INSERT IGNORE INTO fin_order_meta (order_id, vat_rate) VALUES (?, ?)")->execute([$orderId, fin_current_vat_rate()]);
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fields)));
    db()->prepare("UPDATE fin_order_meta SET $sets WHERE order_id = ?")->execute([...array_values($fields), $orderId]);
}

/**
 * Records a payment taken outside Stripe (cash, bank transfer...): marks the order paid,
 * gives it an invoice number, takes stock and emails the receipt if there is an email.
 */
function fin_mark_paid(int $id, string $method, string $paidAt): ?array
{
    $o = fin_order($id);
    if (!$o || $o['status'] === 'cancelled') return $o;
    db()->prepare("UPDATE orders SET status = 'paid' WHERE id = ? AND status = 'pending'")->execute([$id]);
    $fields = ['payment_method' => $method, 'paid_at' => $paidAt, 'vat_rate' => fin_current_vat_rate()];
    if ($o['status'] === 'new') $fields['workflow'] = 'confirmed';
    fin_meta_set($id, $fields);
    fin_assign_invoice($id);
    if (!$o['stock_taken']) {
        fin_meta_set($id, ['stock_taken' => 1]);
        fin_adjust_stock($o['items'], -1);
    }
    $o = fin_order($id);
    if ($o['customer']['email'] !== '') fin_send_receipt($o);
    return fin_order($id);
}

/* ---------------------------------------------------------------------
   Ingredients, packaging, costings, expenses
   --------------------------------------------------------------------- */

function fin_load_finance(): array
{
    $f = ['ingredients' => [], 'packaging' => [], 'recipes' => [], 'expenses' => []];
    foreach (rows('SELECT * FROM fin_items ORDER BY name') as $r) {
        $f[$r['kind'] === 'packaging' ? 'packaging' : 'ingredients'][] = [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'unit' => (string) $r['unit'],
            'pack_size' => (float) $r['pack_size'], 'pack_price' => (float) $r['pack_price'],
            'on_hand' => (float) $r['on_hand'], 'supplier' => (string) $r['supplier'],
        ];
    }
    $kindOf = [];
    foreach ($f['ingredients'] as $i) $kindOf[$i['id']] = 'ingredients';
    foreach ($f['packaging'] as $i) $kindOf[$i['id']] = 'packaging';
    foreach (rows('SELECT * FROM fin_recipes') as $r) {
        $f['recipes'][(int) $r['product_id']] = ['yield' => max(1, (int) $r['yield_qty']), 'ingredients' => [], 'packaging' => [], 'other_cost' => (float) $r['other_cost']];
    }
    foreach (rows('SELECT * FROM fin_recipe_lines ORDER BY id') as $r) {
        $pid = (int) $r['product_id'];
        $kind = $kindOf[(int) $r['item_id']] ?? null;
        if (!$kind || !isset($f['recipes'][$pid])) continue;
        $f['recipes'][$pid][$kind][] = ['id' => (int) $r['item_id'], 'qty' => (float) $r['qty']];
    }
    foreach (rows('SELECT * FROM fin_expenses ORDER BY spent_on DESC, id DESC') as $r) {
        $f['expenses'][] = [
            'id' => (int) $r['id'], 'date' => (string) $r['spent_on'], 'category' => (string) $r['category'],
            'description' => (string) $r['description'], 'supplier' => (string) $r['supplier'],
            'amount' => (float) $r['amount'], 'vat' => (float) $r['vat'],
        ];
    }
    return $f;
}

function fin_find(array $list, $id): ?array
{
    foreach ($list as $item) if ($item['id'] === (int) $id) return $item;
    return null;
}

// Cost of one g / ml / item of an ingredient or packaging item.
function fin_unit_cost(array $item): float
{
    return $item['pack_size'] > 0 ? $item['pack_price'] / $item['pack_size'] : 0.0;
}

// Full cost breakdown for one product, per item sold.
function fin_costing(array $product, array $finance, array $s): array
{
    $recipe = $finance['recipes'][$product['id']] ?? ['yield' => 1, 'ingredients' => [], 'packaging' => [], 'other_cost' => 0];
    $yield = max(1, (int) $recipe['yield']);
    $lines = [];
    $batch = $pack = 0.0;
    foreach ($recipe['ingredients'] as $row) {
        $ing = fin_find($finance['ingredients'], $row['id']);
        if (!$ing) continue;
        $cost = fin_unit_cost($ing) * $row['qty'];
        $batch += $cost;
        $lines[] = ['type' => 'Ingredient', 'name' => $ing['name'], 'qty' => $row['qty'], 'unit' => $ing['unit'], 'cost' => $cost / $yield];
    }
    foreach ($recipe['packaging'] as $row) {
        $p = fin_find($finance['packaging'], $row['id']);
        if (!$p) continue;
        $cost = fin_unit_cost($p) * $row['qty'];
        $pack += $cost;
        $lines[] = ['type' => 'Packaging', 'name' => $p['name'], 'qty' => $row['qty'], 'unit' => $p['unit'], 'cost' => $cost];
    }
    $ingItem = $batch / $yield;
    $other = (float) $recipe['other_cost'];
    $cost = $ingItem + $pack + $other;
    $price = (float) $product['price'];
    $rate = $s['vat_registered'] ? (float) $s['vat_rate'] : 0.0;
    $vat = fin_vat_in($price, $rate);
    $net = $price - $vat;
    $profit = $net - $cost;
    $target = min(95, max(0, (float) $s['target_margin'])) / 100;
    $suggestedNet = $cost / (1 - $target);
    return [
        'recipe' => ['yield' => $yield] + $recipe, 'lines' => $lines,
        'has_recipe' => (bool) ($recipe['ingredients'] || $recipe['packaging'] || $other > 0),
        'ingredients' => $ingItem, 'packaging' => $pack, 'other' => $other, 'cost' => $cost,
        'price' => $price, 'vat' => $vat, 'net' => $net, 'profit' => $profit,
        'margin' => $net > 0 ? $profit / $net * 100 : 0,
        'suggested' => $rate > 0 ? $suggestedNet * (1 + $rate / 100) : $suggestedNet,
    ];
}

// What the products in a set of orders cost to make, using the current costings.
function fin_cost_of_goods(array $orders, array $products, array $finance, array $s): float
{
    $costs = [];
    foreach ($products as $p) $costs[$p['id']] = fin_costing($p, $finance, $s)['cost'];
    $total = 0.0;
    foreach ($orders as $o) foreach ($o['items'] as $i) $total += ($costs[$i['product_id']] ?? 0) * $i['qty'];
    return $total;
}

/* ---------------------------------------------------------------------
   Tax estimate (an estimate only, not tax advice)
   --------------------------------------------------------------------- */

function fin_income_tax(float $income, array $s): float
{
    $pa = (float) $s['personal_allowance'];
    if ($income > 100000) $pa = max(0, $pa - ($income - 100000) / 2);
    $taxable = max(0, $income - $pa);
    $basicBand = (float) $s['basic_rate_limit'] - (float) $s['personal_allowance'];
    $additionalFrom = (float) $s['higher_rate_limit'];
    $basic = min($taxable, $basicBand);
    $higher = max(0, min($taxable, $additionalFrom) - $basicBand);
    $additional = max(0, $taxable - $additionalFrom);
    return $basic * $s['basic_rate'] / 100 + $higher * $s['higher_rate'] / 100 + $additional * $s['additional_rate'] / 100;
}

// Self-employed estimate: profit, Income Tax and Class 4 National Insurance for the business.
function fin_tax_estimate(float $turnover, float $expenses, array $s): array
{
    $actual = $turnover - $expenses;
    $withAllowance = $turnover - (float) $s['trading_allowance'];
    $useAllowance = $s['use_trading_allowance'] && $withAllowance < $actual;
    $profit = max(0, $useAllowance ? $withAllowance : $actual);
    $other = (float) $s['other_income'];
    $incomeTax = max(0, fin_income_tax($profit + $other, $s) - fin_income_tax($other, $s));
    $ni = max(0, min($profit, (float) $s['ni_upper']) - (float) $s['ni_lower']) * $s['ni_main_rate'] / 100
        + max(0, $profit - (float) $s['ni_upper']) * $s['ni_upper_rate'] / 100;
    return [
        'turnover' => $turnover, 'expenses' => $expenses, 'actual_profit' => $actual, 'use_allowance' => $useAllowance,
        'taxable' => $profit, 'income_tax' => $incomeTax, 'ni' => $ni, 'total_tax' => $incomeTax + $ni,
        'keep' => $actual - $incomeTax - $ni,
    ];
}

/* ---------------------------------------------------------------------
   Receipts, alerts, email (SMTP) and texts (Twilio)
   --------------------------------------------------------------------- */

function fin_clean_header($v): string
{
    return trim(str_replace(["\r", "\n"], ' ', (string) $v));
}

function fin_site_detail(string $key): string
{
    return setting($key);
}

function fin_order_table_html(array $o): string
{
    $rows = '';
    foreach ($o['items'] as $i) {
        $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #eee">' . (int) $i['qty'] . ' × ' . e($i['name']) . '</td>'
            . '<td style="padding:8px 0;border-bottom:1px solid #eee;text-align:right">' . fin_money($i['price'] * $i['qty']) . '</td></tr>';
    }
    if ($o['delivery_fee'] > 0) {
        $rows .= '<tr><td style="padding:8px 0">Delivery</td><td style="padding:8px 0;text-align:right">' . fin_money($o['delivery_fee']) . '</td></tr>';
    }
    $rows .= '<tr><td style="padding:12px 0 4px;font-weight:bold;font-size:17px">Total</td><td style="padding:12px 0 4px;text-align:right;font-weight:bold;font-size:17px">' . fin_money($o['total']) . '</td></tr>';
    if ($o['vat'] > 0) {
        $rows .= '<tr><td style="color:#8a7a55;font-size:13px">Includes VAT at ' . fin_num($o['vat_rate']) . '%</td><td style="color:#8a7a55;font-size:13px;text-align:right">' . fin_money($o['vat']) . '</td></tr>';
    }
    return '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:15px">' . $rows . '</table>';
}

function fin_email_layout(string $title, string $bodyHtml): string
{
    $footer = implode(' · ', array_filter([FIN_SITE_NAME, fin_site_detail('email'), fin_site_detail('phone')]));
    return '<!DOCTYPE html><html><body style="margin:0;background:#f4ecd8;font-family:Arial,Helvetica,sans-serif;color:#141210">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4ecd8;padding:24px 12px"><tr><td align="center">'
        . '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #e2d3a8">'
        . '<tr><td style="background:#050505;color:#d4af37;padding:22px 28px;font-size:22px;font-family:Georgia,serif;letter-spacing:.04em">' . e(FIN_SITE_NAME) . '</td></tr>'
        . '<tr><td style="padding:28px"><h2 style="margin:0 0 16px;font-family:Georgia,serif;font-size:22px">' . e($title) . '</h2>'
        . '<div style="font-size:15px;line-height:1.6">' . $bodyHtml . '</div></td></tr>'
        . '<tr><td style="padding:18px 28px;background:#faf6ec;color:#8a7a55;font-size:12px">' . e($footer) . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function fin_send_receipt(array $o): bool
{
    if ($o['customer']['email'] === '' || !$o['invoice_no']) return false;
    $s = fin_settings();
    $body = '<p>Hi ' . e($o['customer']['name'] ?: 'there') . ',</p><p>Thank you for your order. Here is your receipt.</p>'
        . '<p><strong>Receipt ' . e(fin_invoice_number($o['invoice_no'])) . '</strong><br>Order ' . e($o['number']) . ' · Paid ' . e(date('j M Y', strtotime($o['paid_at']))) . ' by ' . e($o['payment_method']) . '</p>'
        . fin_order_table_html($o)
        . ($s['vat_registered'] && $s['vat_number'] !== '' ? '<p style="color:#8a7a55;font-size:13px">VAT number: ' . e($s['vat_number']) . '</p>' : '')
        . ($s['invoice_footer'] !== '' ? '<p style="margin-top:20px">' . nl2br(e($s['invoice_footer'])) . '</p>' : '');
    $ok = fin_send_email($o['customer']['email'], 'Your receipt from ' . FIN_SITE_NAME . ' - ' . fin_invoice_number($o['invoice_no']),
        fin_email_layout('Your receipt - ' . fin_invoice_number($o['invoice_no']), $body), $error);
    fin_meta_set($o['id'], $ok ? ['receipt_sent_at' => date('Y-m-d H:i:s'), 'receipt_error' => null] : ['receipt_error' => mb_substr((string) $error, 0, 250)]);
    return $ok;
}

/** Alerts to you by email and text. $kind: order, message or stock. Never throws. */
function fin_notify_owner(string $kind, string $subject, string $text): void
{
    try {
        $s = fin_settings();
        $switch = ['order' => 'alert_new_order', 'message' => 'alert_new_message', 'stock' => 'alert_low_stock'][$kind] ?? '';
        if ($switch !== '' && empty($s[$switch])) return;
        if ($s['alert_email'] !== '') fin_send_email($s['alert_email'], $subject, fin_email_layout($subject, nl2br(e($text))));
        if ($s['alert_phone'] !== '') fin_send_sms($s['alert_phone'], $subject . "\n" . $text);
    } catch (Throwable $t) {
        error_log('Finance alert failed: ' . $t->getMessage());
    }
}

function fin_log(string $channel, string $to, string $subject, bool $ok, ?string $error): void
{
    try {
        db()->prepare('INSERT INTO fin_notify_log (sent_at, channel, recipient, subject, ok, error) VALUES (NOW(), ?, ?, ?, ?, ?)')
            ->execute([$channel, mb_substr($to, 0, 160), mb_substr($subject, 0, 200), $ok ? 1 : 0, $error === null ? null : mb_substr($error, 0, 250)]);
    } catch (Throwable $t) {}
}

// Sends an email. Returns true on success; on failure $error says why.
function fin_send_email(string $to, string $subject, string $html, &$error = null): bool
{
    $s = fin_settings();
    $to = fin_clean_header($to);
    $subject = fin_clean_header($subject);
    $error = null;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif ($s['smtp_host'] === '') {
        $error = 'Email sending is not set up yet (Finances > Alerts & settings > Email sending). InfinityFree does not allow PHP mail().';
    } else {
        $text = preg_replace('/<\/td>/i', '   ', preg_replace('/<(br|\/p|\/tr|\/h\d|\/div)[^>]*>/i', "\n", $html));
        $text = preg_replace("/\n\s*\n\s*\n+/", "\n\n", trim(html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));
        fin_smtp_send($s, $to, $subject, $html, $text, $error);
    }
    fin_log('email', $to, $subject, $error === null, $error);
    return $error === null;
}

function fin_smtp_send(array $s, string $to, string $subject, string $html, string $text, &$error): bool
{
    $host = $s['smtp_host'];
    $port = (int) $s['smtp_port'];
    $secure = $s['smtp_secure'];
    $from = fin_clean_header($s['from_email'] ?: $s['smtp_user']);
    $fromName = fin_clean_header($s['from_name'] ?: ($s['business_name'] ?: FIN_SITE_NAME));
    $helo = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        $error = "Could not connect to $host:$port" . ($errstr ? " ($errstr)" : '') . '. Your host may block outgoing email connections.';
        return false;
    }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) {
        $reply = '';
        while (($line = fgets($fp, 515)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $reply;
    };
    $cmd = function ($command, $expect) use ($fp, $read, &$error) {
        if ($command !== null) fwrite($fp, $command . "\r\n");
        $reply = $read();
        if (!in_array((int) substr($reply, 0, 3), (array) $expect, true)) {
            $error = 'Mail server said: ' . (trim($reply) ?: 'nothing (connection closed)');
            return false;
        }
        return true;
    };
    $ok = $cmd(null, 220) && $cmd("EHLO $helo", 250);
    if ($ok && $secure === 'tls') {
        $ok = $cmd('STARTTLS', 220);
        if ($ok && !stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $error = 'Could not start a secure (TLS) connection with the mail server.';
            $ok = false;
        }
        $ok = $ok && $cmd("EHLO $helo", 250);
    }
    if ($ok && $s['smtp_user'] !== '') {
        $ok = $cmd('AUTH LOGIN', 334) && $cmd(base64_encode($s['smtp_user']), 334) && $cmd(base64_encode($s['smtp_pass']), 235);
        if (!$ok) $error .= ' - check the username and password (Gmail needs an "app password").';
    }
    $ok = $ok && $cmd("MAIL FROM:<$from>", 250) && $cmd("RCPT TO:<$to>", [250, 251]) && $cmd('DATA', 354);
    if ($ok) {
        $b = 'b' . bin2hex(random_bytes(10));
        $msg = implode("\r\n", [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <$from>",
            "To: <$to>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $helo . '>',
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$b\"",
            '', "--$b", 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64', '',
            rtrim(chunk_split(base64_encode($text))),
            "--$b", 'Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: base64', '',
            rtrim(chunk_split(base64_encode($html))),
            "--$b--",
        ]);
        fwrite($fp, preg_replace('/^\./m', '..', $msg) . "\r\n");
        $ok = $cmd('.', 250);
    }
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

// Sends a text through Twilio. Numbers need the country code, e.g. +447700900123.
function fin_send_sms(string $to, string $text, &$error = null): bool
{
    $s = fin_settings();
    $error = null;
    $to = preg_replace('/[^\d+]/', '', $to);
    if ($s['sms_sid'] === '' || $s['sms_token'] === '' || $s['sms_from'] === '') {
        $error = 'Text messages are not set up yet (Finances > Alerts & settings > Text messages).';
    } elseif (!preg_match('/^\+\d{8,15}$/', $to)) {
        $error = 'Phone numbers must start with the country code, for example +447700900123.';
    } elseif (!function_exists('curl_init')) {
        $error = 'This host does not support sending web requests (cURL).';
    } else {
        $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($s['sms_sid']) . '/Messages.json');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['From' => $s['sms_from'], 'To' => $to, 'Body' => mb_substr($text, 0, 1500)]),
            CURLOPT_USERPWD => $s['sms_sid'] . ':' . $s['sms_token'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        ]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($res === false) $error = 'Could not reach Twilio: ' . $cerr;
        elseif ($code >= 300) $error = 'Twilio said: ' . (json_decode((string) $res, true)['message'] ?? "error $code");
    }
    fin_log('sms', $to, mb_substr($text, 0, 60), $error === null, $error);
    return $error === null;
}
