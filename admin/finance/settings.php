<?php
defined('IN_FINANCE') or exit;

// Field name => type. Secrets keep their saved value when left empty.
$fields = [
    'alert_email' => 'email', 'alert_phone' => 'text', 'alert_new_order' => 'bool', 'alert_new_message' => 'bool', 'alert_low_stock' => 'bool', 'low_stock_threshold' => 'int',
    'smtp_host' => 'text', 'smtp_port' => 'int', 'smtp_secure' => 'text', 'smtp_user' => 'text', 'smtp_pass' => 'secret', 'from_email' => 'email', 'from_name' => 'text',
    'sms_sid' => 'text', 'sms_token' => 'secret', 'sms_from' => 'text',
    'business_name' => 'text', 'business_address' => 'text', 'business_email' => 'email', 'business_phone' => 'text', 'invoice_footer' => 'text',
    'payment_methods' => 'text', 'target_margin' => 'number',
    'vat_registered' => 'bool', 'vat_number' => 'text', 'vat_rate' => 'number', 'vat_threshold' => 'money',
    'personal_allowance' => 'money', 'basic_rate_limit' => 'money', 'higher_rate_limit' => 'money', 'basic_rate' => 'number', 'higher_rate' => 'number', 'additional_rate' => 'number',
    'ni_lower' => 'money', 'ni_upper' => 'money', 'ni_main_rate' => 'number', 'ni_upper_rate' => 'number', 'other_income' => 'money', 'use_trading_allowance' => 'bool', 'trading_allowance' => 'money',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'test_email') {
        $ok = fin_send_email($s['alert_email'], 'Test email from your website', fin_email_layout('It works!', '<p>Your website can send emails. Order alerts, messages and customer receipts will be delivered like this.</p>'), $error);
        fin_redirect('finance.php?view=settings#email', $ok ? 'Test email sent to ' . $s['alert_email'] . '. Check your inbox (and spam folder).' : 'Test email failed: ' . $error, $ok ? 'success' : 'error');
    }
    if ($action === 'test_sms') {
        $ok = fin_send_sms($s['alert_phone'], 'Test text from your Cakes by Lady website. Alerts are working!', $error);
        fin_redirect('finance.php?view=settings#sms', $ok ? 'Test text sent to ' . $s['alert_phone'] . '.' : 'Test text failed: ' . $error, $ok ? 'success' : 'error');
    }

    $errors = [];
    $new = $s;
    foreach ($fields as $key => $type) {
        $value = $_POST[$key] ?? null;
        switch ($type) {
            case 'bool':   $new[$key] = !empty($value); break;
            case 'int':    $new[$key] = max(0, (int) $value); break;
            case 'number':
            case 'money':  $new[$key] = max(0, round((float) $value, 2)); break;
            case 'secret': if (trim((string) $value) !== '') $new[$key] = trim((string) $value); break;
            case 'email':
                $value = trim((string) $value);
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) $errors[] = "\"$value\" is not a valid email address.";
                $new[$key] = $value;
                break;
            default:       $new[$key] = mb_substr(trim((string) $value), 0, 1000);
        }
    }
    foreach (['alert_phone', 'sms_from'] as $key) {
        $new[$key] = preg_replace('/[^\d+]/', '', $new[$key]);
        if ($new[$key] !== '' && $new[$key][0] !== '+') $errors[] = 'Phone numbers need the country code, e.g. +447700900123 instead of 07700 900123.';
    }
    if (!in_array($new['smtp_secure'], ['tls', 'ssl', 'none'], true)) $new['smtp_secure'] = 'tls';
    if (!empty($_POST['clear_smtp_pass'])) $new['smtp_pass'] = '';
    if (!empty($_POST['clear_sms_token'])) $new['sms_token'] = '';
    if ($new['target_margin'] >= 95) $new['target_margin'] = 95;
    if ($new['low_stock_threshold'] < 1) $new['low_stock_threshold'] = 1;

    if ($errors) fin_redirect('finance.php?view=settings', implode("\n", array_unique($errors)), 'error');
    fin_save_settings($new);
    fin_redirect('finance.php?view=settings', 'Settings saved.');
}

$log = rows('SELECT * FROM fin_notify_log ORDER BY id DESC LIMIT 20');
$check = fn($key) => !empty($s[$key]) ? 'checked' : '';
fin_head('Alerts & settings', 'settings');
?>
<div class="page-head">
    <div><h1>Alerts &amp; settings</h1><p class="muted">Where alerts go, how emails and texts are sent, your business details for invoices, and the tax rates used for the estimates.</p></div>
</div>

<form method="post" class="form settings-form">
    <?= csrf_field() ?>
    <button class="default-submit" name="action" value="save" tabindex="-1" aria-hidden="true">Save</button>

    <section class="panel" id="alerts">
        <h2>🔔 Alerts</h2>
        <p class="muted">New paid orders, contact-form enquiries and low stock are sent here. Everything also stays in the admin.</p>
        <div class="two-col">
            <label>Alert email<input name="alert_email" type="email" value="<?= e($s['alert_email']) ?>" placeholder="you@example.com"></label>
            <label>Alert mobile number <small>with country code, e.g. +447700900123</small><input name="alert_phone" value="<?= e($s['alert_phone']) ?>" placeholder="+44…"></label>
        </div>
        <div class="checks">
            <label class="check"><input type="checkbox" name="alert_new_order" value="1" <?= $check('alert_new_order') ?>> New paid orders</label>
            <label class="check"><input type="checkbox" name="alert_new_message" value="1" <?= $check('alert_new_message') ?>> Contact form enquiries</label>
            <label class="check"><input type="checkbox" name="alert_low_stock" value="1" <?= $check('alert_low_stock') ?>> Low stock, when a product drops below
                <input class="mini" name="low_stock_threshold" type="number" min="1" value="<?= (int) $s['low_stock_threshold'] ?>" aria-label="Low stock level"> pieces</label>
        </div>
    </section>

    <section class="panel" id="email">
        <h2>✉️ Email sending</h2>
        <p class="muted">InfinityFree doesn't let websites send email directly, so the site sends through an email account. With Gmail: turn on 2-step verification, create an <strong>app password</strong> at myaccount.google.com/apppasswords, then use <code>smtp.gmail.com</code>, port <code>587</code>, TLS, your Gmail address and the app password.</p>
        <div class="three-col">
            <label>SMTP server<input name="smtp_host" value="<?= e($s['smtp_host']) ?>" placeholder="smtp.gmail.com"></label>
            <label>Port<input name="smtp_port" type="number" value="<?= (int) $s['smtp_port'] ?>"></label>
            <label>Security
                <select name="smtp_secure">
                    <?php foreach (['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None'] as $v => $l): ?><option value="<?= $v ?>" <?= $s['smtp_secure'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="two-col">
            <label>Username <small>usually your email address</small><input name="smtp_user" value="<?= e($s['smtp_user']) ?>" autocomplete="off"></label>
            <label>Password <small><?= $s['smtp_pass'] !== '' ? 'saved, leave empty to keep it' : 'not set' ?></small><input name="smtp_pass" type="password" autocomplete="new-password">
                <?php if ($s['smtp_pass'] !== ''): ?><span class="check"><input type="checkbox" name="clear_smtp_pass" value="1"> Remove saved password</span><?php endif; ?>
            </label>
        </div>
        <div class="two-col">
            <label>Send from email <small>defaults to the username</small><input name="from_email" type="email" value="<?= e($s['from_email']) ?>"></label>
            <label>Send from name<input name="from_name" value="<?= e($s['from_name']) ?>" placeholder="Cakes by Lady"></label>
        </div>
        <button class="btn btn-small btn-light" name="action" value="test_email" <?= $s['alert_email'] === '' ? 'disabled title="Save an alert email first"' : '' ?>>Send a test email to the alert email</button>
        <small>Save your changes first, then test.</small>
    </section>

    <section class="panel" id="sms">
        <h2>📱 Text messages</h2>
        <p class="muted">Texts are sent through <strong>Twilio</strong> (twilio.com), which charges a few pence per text. Create an account, buy a phone number, then copy the Account SID, Auth Token and your Twilio number here. Optional: email alerts work without it.</p>
        <div class="three-col">
            <label>Account SID<input name="sms_sid" value="<?= e($s['sms_sid']) ?>" autocomplete="off"></label>
            <label>Auth token <small><?= $s['sms_token'] !== '' ? 'saved, leave empty to keep it' : 'not set' ?></small><input name="sms_token" type="password" autocomplete="new-password">
                <?php if ($s['sms_token'] !== ''): ?><span class="check"><input type="checkbox" name="clear_sms_token" value="1"> Remove saved token</span><?php endif; ?>
            </label>
            <label>Twilio phone number<input name="sms_from" value="<?= e($s['sms_from']) ?>" placeholder="+44…"></label>
        </div>
        <button class="btn btn-small btn-light" name="action" value="test_sms" <?= $s['alert_phone'] === '' ? 'disabled title="Save an alert mobile number first"' : '' ?>>Send a test text to the alert number</button>
    </section>

    <section class="panel" id="business">
        <h2>🧾 Invoices &amp; receipts</h2>
        <div class="two-col">
            <label>Business / trading name <small>defaults to Cakes by Lady</small><input name="business_name" value="<?= e($s['business_name']) ?>" placeholder="Cakes by Lady"></label>
            <label>Business email <small>defaults to the email on your Pages &amp; details</small><input name="business_email" type="email" value="<?= e($s['business_email']) ?>" placeholder="<?= e(setting('email')) ?>"></label>
        </div>
        <div class="two-col">
            <label>Business address<textarea name="business_address" rows="3"><?= e($s['business_address']) ?></textarea></label>
            <label>Business phone<input name="business_phone" value="<?= e($s['business_phone']) ?>" placeholder="<?= e(setting('phone')) ?>"></label>
        </div>
        <label>Message at the bottom of receipts<input name="invoice_footer" value="<?= e($s['invoice_footer']) ?>"></label>
    </section>

    <section class="panel" id="ordering">
        <h2>🛍 Sales &amp; pricing</h2>
        <div class="two-col">
            <label>Payment methods for sales you record <small>separated by commas</small><input name="payment_methods" value="<?= e($s['payment_methods']) ?>"></label>
            <label>Target profit margin (%) <small>for suggested prices</small><input name="target_margin" type="number" step="1" min="0" max="95" value="<?= e(fin_num($s['target_margin'])) ?>"></label>
        </div>
    </section>

    <section class="panel" id="tax">
        <h2>🏛️ VAT &amp; tax rates</h2>
        <p class="muted small">Used only for the estimates on the Tax &amp; VAT page. They are not tax advice.</p>
        <div class="checks"><label class="check"><input type="checkbox" name="vat_registered" value="1" <?= $check('vat_registered') ?>> I am VAT registered <small>(website prices then include VAT)</small></label></div>
        <div class="three-col">
            <label>VAT number<input name="vat_number" value="<?= e($s['vat_number']) ?>"></label>
            <label>VAT rate (%)<input name="vat_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['vat_rate'])) ?>"></label>
            <label>VAT registration threshold (£)<input name="vat_threshold" type="number" min="0" value="<?= e(fin_num($s['vat_threshold'])) ?>"></label>
        </div>
        <p class="muted small">Income Tax and National Insurance rates for England, Wales and Northern Ireland. Update them if HMRC changes them, or if you live in Scotland (Scottish Income Tax bands are different).</p>
        <div class="three-col">
            <label>Personal allowance (£)<input name="personal_allowance" type="number" min="0" value="<?= e(fin_num($s['personal_allowance'])) ?>"></label>
            <label>Basic rate up to (£)<input name="basic_rate_limit" type="number" min="0" value="<?= e(fin_num($s['basic_rate_limit'])) ?>"></label>
            <label>Additional rate from (£)<input name="higher_rate_limit" type="number" min="0" value="<?= e(fin_num($s['higher_rate_limit'])) ?>"></label>
        </div>
        <div class="three-col">
            <label>Basic rate (%)<input name="basic_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['basic_rate'])) ?>"></label>
            <label>Higher rate (%)<input name="higher_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['higher_rate'])) ?>"></label>
            <label>Additional rate (%)<input name="additional_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['additional_rate'])) ?>"></label>
        </div>
        <div class="three-col">
            <label>Class 4 NI from (£)<input name="ni_lower" type="number" min="0" value="<?= e(fin_num($s['ni_lower'])) ?>"></label>
            <label>Class 4 NI main rate (%)<input name="ni_main_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['ni_main_rate'])) ?>"></label>
            <label>Class 4 NI rate above upper limit (%)<input name="ni_upper_rate" type="number" step="0.01" min="0" value="<?= e(fin_num($s['ni_upper_rate'])) ?>"></label>
        </div>
        <div class="three-col">
            <label>Class 4 NI upper limit (£)<input name="ni_upper" type="number" min="0" value="<?= e(fin_num($s['ni_upper'])) ?>"></label>
            <label>Other taxable income this year (£) <small>e.g. wages from a job</small><input name="other_income" type="number" min="0" value="<?= e(fin_num($s['other_income'])) ?>"></label>
            <label>Trading allowance (£)<input name="trading_allowance" type="number" min="0" value="<?= e(fin_num($s['trading_allowance'])) ?>"></label>
        </div>
        <div class="checks"><label class="check"><input type="checkbox" name="use_trading_allowance" value="1" <?= $check('use_trading_allowance') ?>> Use the trading allowance when it gives a lower estimate than claiming expenses</label></div>
    </section>

    <div class="save-bar sticky-save"><button class="btn" name="action" value="save">Save settings</button></div>
</form>

<section class="panel">
    <h2>Recent emails &amp; texts</h2>
    <?php if ($log): ?>
        <div class="table-scroll"><table class="table">
            <thead><tr><th>When</th><th>Type</th><th>To</th><th>Subject</th><th>Result</th></tr></thead>
            <tbody>
            <?php foreach ($log as $l): ?>
                <tr>
                    <td><?= e(date('j M, H:i', strtotime($l['sent_at']))) ?></td>
                    <td><?= $l['channel'] === 'sms' ? 'Text' : 'Email' ?></td>
                    <td><?= e($l['recipient']) ?></td>
                    <td><?= e($l['subject']) ?></td>
                    <td><?= $l['ok'] ? '<span class="pill pill-paid">Sent</span>' : '<span class="text-error small">' . e((string) $l['error']) . '</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <p class="muted empty">Nothing sent yet.</p>
    <?php endif; ?>
</section>
