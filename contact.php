<?php
session_start();

require_once __DIR__ . '/includes/db.php';

$title = "Contact Us | Cakes by Lady";
$desc = "Contact Cakes by Lady about cake orders, quotes, baking classes and callback requests.";

$pdo = db();
$errors = [];
$success = '';
$old = [];

if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}

// Load editable contact settings from SQL.
$settings = [];
foreach ($pdo->query(
    'SELECT setting_key, setting_value FROM contact_settings'
)->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Load class options from the existing class_types table.
$classes = $pdo->query(
    'SELECT id, title
     FROM class_types
     WHERE visible = 1
     ORDER BY sort_order, id'
)->fetchAll(PDO::FETCH_ASSOC);

$days = [
    'Monday'    => 'opening_monday',
    'Tuesday'   => 'opening_tuesday',
    'Wednesday' => 'opening_wednesday',
    'Thursday'  => 'opening_thursday',
    'Friday'    => 'opening_friday',
    'Saturday'  => 'opening_saturday',
    'Sunday'    => 'opening_sunday',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = $_POST;

    $token = $_POST['csrf_token'] ?? '';
    $type = $_POST['form_type'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['contact_csrf'], $token)
    ) {
        $errors[] = 'Your session has expired. Please refresh and try again.';
    }

    // Honeypot field: real visitors should leave it empty.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        $errors[] = 'Your submission could not be accepted.';
    }

    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if ($name === '' || mb_strlen($name) > 120) {
        $errors[] = 'Please enter your name (maximum 120 characters).';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 254
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (mb_strlen($message) > 5000) {
        $errors[] = 'Your message must be no longer than 5,000 characters.';
    }

    if (strlen($phone) > 40) {
        $errors[] = 'Please check your phone number.';
    }

    if (!$errors && $type === 'general') {
        $enquiryType = trim(
            (string)($_POST['enquiry_type'] ?? 'General enquiry')
        );

        $allowedTypes = [
            'General enquiry',
            'Cake order',
            'Quote request',
            'Other',
        ];

        if (!in_array($enquiryType, $allowedTypes, true)) {
            $errors[] = 'Please select a valid enquiry type.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare(
                'INSERT INTO contact_messages
                    (name, email, phone, enquiry_type, subject, message)
                 VALUES
                    (:name, :email, :phone, :type, :subject, :message)'
            );

            $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                // Empty text, not NULL: these columns are NOT NULL in the database.
                ':phone' => $phone,
                ':type' => $enquiryType,
                ':subject' => '',
                ':message' => $message,
            ]);

            // Finances: email/text alert about the new enquiry (if alerts are set up).
            if (is_file(__DIR__ . '/includes/finance_lib.php')) {
                require_once __DIR__ . '/includes/finance_lib.php';
                fin_notify_owner('message', 'New enquiry: ' . $enquiryType, 'From ' . $name . ' (' . $email . ($phone !== '' ? ', ' . $phone : '') . ")\n\n" . mb_substr($message, 0, 600));
            }

            $success = 'Thank you! Your enquiry has been submitted.';
        }
    } elseif (!$errors && $type === 'class') {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $classId = trim((string)($_POST['class_type_id'] ?? ''));
        $preferredDate = trim((string)($_POST['preferred_date'] ?? ''));
        $preferredTime = trim((string)($_POST['preferred_time'] ?? ''));

        if ($phone === '' || !preg_match('/^[0-9+().\s-]{7,40}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }

        $validClassIds = array_map(
            'strval',
            array_column($classes, 'id')
        );

        if ($classId !== '' && !in_array($classId, $validClassIds, true)) {
            $errors[] = 'Please select a valid class.';
        }

        if ($preferredDate !== '') {
            $date = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $preferredDate
            );

            if (
                !$date ||
                $date->format('Y-m-d') !== $preferredDate ||
                $preferredDate < date('Y-m-d')
            ) {
                $errors[] = 'Please select a valid future date.';
            }
        }

        $allowedTimes = [
            'Morning',
            'Afternoon',
            'Evening',
            'Any time',
        ];

        if (
            $preferredTime !== '' &&
            !in_array($preferredTime, $allowedTimes, true)
        ) {
            $errors[] = 'Please select a valid callback time.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare(
                'INSERT INTO class_callback_requests
                    (name, email, phone, class_type_id,
                     preferred_date, preferred_time, message)
                 VALUES
                    (:name, :email, :phone, :class_id,
                     :preferred_date, :preferred_time, :message)'
            );

            $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':phone' => $phone,
                ':class_id' => $classId !== '' ? (int)$classId : null,
                ':preferred_date' => $preferredDate !== ''
                    ? $preferredDate : null,
                ':preferred_time' => $preferredTime !== ''
                    ? $preferredTime : null,
                ':message' => $message !== '' ? $message : null,
            ]);

            $success = 'Thank you! Your class callback request has been submitted.';
        }
    } elseif (!$errors) {
        $errors[] = 'Please select a valid form.';
    }

    // Rotate the token after a successful submission.
    if ($success !== '') {
        $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
        $old = [];
    }
}

// Optional general contact email, using your existing helper.
$contactEmail = '';
try {
    $contactEmail = (string)setting('email');
} catch (Throwable $t) {
    $contactEmail = '';
}

require __DIR__ . '/includes/header.php';
?>

<style>
/* Contact page - black & gold, forms side by side on desktop, stacked on phones */
.cx{max-width:1200px;margin:0 auto;padding:3rem 4vw 4rem;color:var(--ivory,#f4ecd8)}
.cx-hero{display:grid;grid-template-columns:1.1fr .9fr;gap:3rem;align-items:center;margin-bottom:3rem}
.cx-eyebrow{font:500 .85rem var(--sans,'Jost',sans-serif);letter-spacing:.2em;text-transform:uppercase;color:var(--gold,#d4af37);margin:0 0 .8rem}
.cx-hero h1{margin:0 0 1rem}
.cx-lede{font-size:1.15rem;color:var(--mute,#b8ad92);max-width:34em}
.cx-actions{display:flex;gap:.8rem;flex-wrap:wrap}
.cx-photo{margin:0;justify-self:center;width:100%;max-width:420px;border-radius:999px 999px 20px 20px;overflow:hidden;border:1px solid var(--gold-lo,#9c7a22);padding:7px;background:var(--char,#0f0e0c)}
.cx-photo img{display:block;width:100%;aspect-ratio:4/5;object-fit:cover;object-position:center 30%;border-radius:999px 999px 14px 14px}
.cx-msg{border-radius:14px;padding:1rem 1.2rem;margin:0 0 2rem}
.cx-msg.ok{background:rgba(212,175,55,.1);border:1px solid var(--gold-lo,#9c7a22)}
.cx-msg.err{background:rgba(160,40,40,.25);border:1px solid #a55}
.cx-msg ul{margin:.4rem 0 0;padding-left:1.2rem}
.cx-grid{display:grid;grid-template-columns:1fr 1fr;gap:1.8rem;align-items:start}
.cx-card{background:var(--card,#161410);border:1px solid var(--line,#3a3120);border-radius:20px;padding:2rem;scroll-margin-top:110px}
.cx-card h2{font-size:clamp(1.8rem,3vw,2.4rem);margin:0 0 .4rem;color:var(--gold-hi,#f3dc8f)}
.cx-card>p{color:var(--mute,#b8ad92);margin:0 0 1.2rem}
.cx-fields{display:grid;grid-template-columns:1fr 1fr;gap:0 1rem}
.cx-fields label{display:block;margin:.6rem 0;font-size:.95rem;color:var(--ivory,#f4ecd8)}
.cx-fields .full{grid-column:1/-1}
.cx-opt{color:var(--mute,#b8ad92);font-size:.85rem}
.cx input,.cx select,.cx textarea{display:block;width:100%;margin-top:.35rem;padding:.7rem .85rem;font:inherit;font-size:1rem;color:var(--ivory,#f4ecd8);background:var(--char,#0f0e0c);border:1px solid var(--line,#3a3120);border-radius:12px;box-sizing:border-box;color-scheme:dark}
.cx select{appearance:auto}
.cx option{background:#0f0e0c;color:#f4ecd8}
.cx input:focus,.cx select:focus,.cx textarea:focus{outline:none;border-color:var(--gold,#d4af37);box-shadow:0 0 0 3px rgba(212,175,55,.18)}
.cx textarea{resize:vertical;min-height:7rem}
.cx-trap{position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden}
.cx-card .btn{width:100%;margin-top:1rem}
.cx-details{display:grid;grid-template-columns:1fr 1fr;gap:1.8rem;margin-top:3rem}
.cx-details>div{background:var(--card,#161410);border:1px solid var(--line,#3a3120);border-radius:20px;padding:2rem}
.cx-details h2{font-size:clamp(1.6rem,3vw,2.1rem);margin:0 0 .6rem}
.cx-hours{list-style:none;margin:0;padding:0}
.cx-hours li{display:flex;justify-content:space-between;gap:1rem;padding:.55rem 0;border-bottom:1px solid var(--line,#3a3120)}
.cx-hours strong{color:var(--gold-hi,#f3dc8f);font-weight:500}
@media(max-width:900px){
  .cx-hero,.cx-grid,.cx-details{grid-template-columns:1fr}
  .cx-hero{text-align:center;gap:2rem}
  .cx-lede{margin-left:auto;margin-right:auto}
  .cx-actions{justify-content:center}
  .cx-photo{max-width:340px}
}
@media(max-width:520px){
  .cx-fields{grid-template-columns:1fr}
  .cx-card,.cx-details>div{padding:1.4rem}
}
</style>

<section class="cx">

    <div class="cx-hero">
        <div>
            <p class="cx-eyebrow">Cakes by Lady</p>
            <h1>Let's Talk Cake!</h1>
            <p class="cx-lede">
                From celebration cakes and bespoke orders to hands-on baking
                classes, we're here to help make something special.
            </p>
            <div class="cx-actions">
                <a class="btn" href="#general-enquiry">Make an enquiry</a>
                <a class="btn ghost" href="#class-callback">Ask about classes</a>
            </div>
        </div>
        <figure class="cx-photo">
            <img src="uploads/the-face-behind-the-name.jpg" alt="Lady, the face behind Cakes by Lady">
        </figure>
    </div>

    <?php if ($success !== ''): ?>
        <div class="cx-msg ok" role="status"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="cx-msg err" role="alert">
            <strong>Please check the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="cx-grid">

        <!-- General enquiries -->
        <section class="cx-card" id="general-enquiry">
            <h2>General enquiries</h2>
            <p>Ask about cake orders, bespoke designs, pricing, availability or anything else.</p>

            <form method="post" action="contact.php#general-enquiry">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['contact_csrf']) ?>">
                <input type="hidden" name="form_type" value="general">

                <div class="cx-trap" aria-hidden="true">
                    <label>Leave this field empty
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </label>
                </div>

                <div class="cx-fields">
                    <label>Your name *
                        <input id="general-name" name="name" required maxlength="120" autocomplete="name"
                               value="<?= e((string)($old['name'] ?? '')) ?>">
                    </label>

                    <label>Email address *
                        <input id="general-email" type="email" name="email" required maxlength="254" autocomplete="email"
                               value="<?= e((string)($old['email'] ?? '')) ?>">
                    </label>

                    <label>Phone number <span class="cx-opt">(optional)</span>
                        <input id="general-phone" type="tel" name="phone" maxlength="40" autocomplete="tel"
                               value="<?= e((string)($old['phone'] ?? '')) ?>">
                    </label>

                    <label>What can we help with? *
                        <select id="enquiry-type" name="enquiry_type" required>
                            <option value="">Choose an enquiry type</option>
                            <?php foreach (['Cake order', 'Quote request', 'General enquiry', 'Other'] as $option): ?>
                                <option value="<?= e($option) ?>" <?= ($old['enquiry_type'] ?? '') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="full">Your message *
                        <textarea id="general-message" name="message" rows="5" maxlength="5000" required
                                  placeholder="Tell us a little about what you need..."><?= e((string)($old['message'] ?? '')) ?></textarea>
                    </label>
                </div>

                <button class="btn" type="submit">Send enquiry</button>
            </form>
        </section>

        <!-- Class callback -->
        <section class="cx-card" id="class-callback">
            <h2>Class callback requests</h2>
            <p>Interested in a baking workshop? Leave your details and preferred time for us to contact you.</p>

            <form method="post" action="contact.php#class-callback">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['contact_csrf']) ?>">
                <input type="hidden" name="form_type" value="class">

                <div class="cx-trap" aria-hidden="true">
                    <label>Leave this field empty
                        <input type="text" name="website" tabindex="-1" autocomplete="off">
                    </label>
                </div>

                <div class="cx-fields">
                    <label>Your name *
                        <input id="class-name" name="name" required maxlength="120" autocomplete="name"
                               value="<?= e((string)($old['name'] ?? '')) ?>">
                    </label>

                    <label>Email address *
                        <input id="class-email" type="email" name="email" required maxlength="254" autocomplete="email"
                               value="<?= e((string)($old['email'] ?? '')) ?>">
                    </label>

                    <label>Phone number *
                        <input id="class-phone" type="tel" name="phone" required maxlength="40" autocomplete="tel"
                               value="<?= e((string)($old['phone'] ?? '')) ?>">
                    </label>

                    <label>Which class interests you?
                        <select id="class-type" name="class_type_id">
                            <option value="">Not sure yet</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?= (int)$class['id'] ?>" <?= (string)($old['class_type_id'] ?? '') === (string)$class['id'] ? 'selected' : '' ?>><?= e($class['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>Preferred date
                        <input id="callback-date" type="date" name="preferred_date" min="<?= e(date('Y-m-d')) ?>"
                               value="<?= e((string)($old['preferred_date'] ?? '')) ?>">
                    </label>

                    <label>Best time to call
                        <select id="callback-time" name="preferred_time">
                            <option value="">Choose a time</option>
                            <?php foreach (['Morning', 'Afternoon', 'Evening', 'Any time'] as $time): ?>
                                <option value="<?= e($time) ?>" <?= ($old['preferred_time'] ?? '') === $time ? 'selected' : '' ?>><?= e($time) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="full">Anything else?
                        <textarea id="class-message" name="message" rows="4" maxlength="5000"
                                  placeholder="Group size, ages or questions..."><?= e((string)($old['message'] ?? '')) ?></textarea>
                    </label>
                </div>

                <button class="btn" type="submit">Request a callback</button>
            </form>
        </section>

    </div>

    <div class="cx-details">
        <div>
            <h2>Get in touch</h2>
            <p>Have a question? We'd love to hear from you.</p>
            <?php if ($contactEmail !== '' && filter_var($contactEmail, FILTER_VALIDATE_EMAIL)): ?>
                <p><strong>Email:</strong> <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
            <?php endif; ?>
        </div>

        <div>
            <h2>Opening hours</h2>
            <ul class="cx-hours">
                <?php foreach ($days as $day => $key): ?>
                    <li><span><?= e($day) ?></span><strong><?= e($settings[$key] ?? 'Please confirm') ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
