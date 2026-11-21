
<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';

$title = "Terms & Conditions | Cakes by Lady";
$desc = "Read the terms and conditions for cake orders and baking workshops at Cakes by Lady.";
$currentPage = 'terms';

$stmt = db()->prepare(
    'SELECT heading, body
     FROM terms_conditions
     WHERE is_active = 1
     ORDER BY sort_order ASC, id ASC'
);

$stmt->execute();
$terms = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<section class="terms-page">
    <div class="terms-container">
        <header class="terms-header">
            <p class="eyebrow rv">Cakes by Lady</p>
            <h1 class="rv">Terms &amp; Conditions</h1>
            <p class="terms-intro rv">
                Please read our terms before placing an order or booking a baking workshop.
                These terms help explain what to expect when using our services.
            </p>
        </header>

        <?php if (!$terms): ?>
            <div class="terms-empty rv" role="status">
                <h2>Our terms are being updated</h2>
                <p>
                    Our terms and conditions are currently being updated.
                    Please contact us if you have any questions before placing an order
                    or booking a class.
                </p>
                <a class="terms-contact-link" href="contact.php">Contact us</a>
            </div>
        <?php else: ?>
            <div class="terms-content">
                <?php foreach ($terms as $term): ?>
                    <section class="terms-section rv-l">
                        <h2><?= e($term['heading']) ?></h2>
                        <div class="terms-body">
                            <?php paras($term['body']); ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
