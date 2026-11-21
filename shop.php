<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/includes/cart_lib.php';
require_once __DIR__ . '/includes/cakes_lib.php';
require_once __DIR__ . '/includes/shop_ui.php';

$title = "Shop | Cakes by Lady";
$desc = "Browse cake designs by occasion and customise your own cake.";

require_once __DIR__ . '/includes/header.php';

$cats = rows(
    'SELECT * FROM shop_categories
     WHERE visible = 1
     ORDER BY sort_order, id'
);

function pics(string $name): array
{
    $s = db()->prepare(
        'SELECT title, image_path
         FROM gallery
         WHERE visible = 1 AND category = ?
         ORDER BY sort_order, id DESC'
    );

    $s->execute([$name]);

    return $s->fetchAll();
}

$cur = null;

foreach ($cats as $c) {
    if ($c['slug'] === ($_GET['type'] ?? '')) {
        $cur = $c;
        break;
    }
}
?>

<section class="gallery-sec">
    <h1>Shop</h1>

    <?php if ($fm = flash()): ?>
        <p class="flash" role="status">
            <?= e($fm) ?>
            <a href="cart.php">View basket</a>
        </p>
    <?php endif; ?>

    <?php if (!$cats): ?>

        <p>Our cake menu is coming soon.</p>

    <?php else: ?>

        <form method="get" class="pick">
            <label>
                Choose a cake type

                <select name="type" onchange="this.form.submit()">
                    <option value="">All cake types</option>

                    <?php foreach ($cats as $c): ?>
                        <option
                            value="<?= e($c['slug']) ?>"
                            <?= $cur && $cur['id'] == $c['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <noscript>
                <button class="btn">Show</button>
            </noscript>

            <a class="btn"
               href="customise.php<?= $cur
                   ? '?type=' . urlencode($cur['slug'])
                   : '' ?>">
                Customise a cake
            </a>
        </form>

        <?php if ($cur): ?>

            <?php $p = pics($cur['name']); ?>

            <article class="detail">
                <h2><?= e($cur['name']) ?></h2>

                <p class="lede">
                    <strong><?= e($cur['intro']) ?></strong>
                </p>

                <?php paras($cur['details']); ?>
            </article>

            <?php if ($p): ?>

                <div class="masonry">
                    <?php foreach ($p as $g): ?>
                        <img
                            src="<?= e($g['image_path']) ?>"
                            alt="<?= e($g['title']) ?>"
                            loading="lazy"
                        >
                    <?php endforeach; ?>
                </div>

            <?php else: ?>

                <p>
                    Photos for this range are coming soon.
                    Ask us about a bespoke design.
                </p>

            <?php endif; ?>

            <p>
                <a class="btn"
                   href="customise.php?type=<?= urlencode($cur['slug']) ?>">
                    Customise this cake
                </a>

                <a class="btn pink" href="page.php?slug=contact">
                    Ask for a quote
                </a>
            </p>

        <?php endif; ?>

    <?php endif; ?>
</section>

<?php
$prods = rows(
    'SELECT * FROM products
     WHERE visible = 1 AND price_pence > 0
     ORDER BY sort_order, id'
);
?>

<?php if ($prods): ?>

    <?php shop_css(); ?>

    <section class="gallery-sec" id="products">
        <h2>Order online</h2>

        <p class="lede">
            Add treats to your basket and pay securely by card,
            Apple Pay or Google Pay.
        </p>

        <div class="pgrid">
            <?php foreach ($prods as $pr): ?>
                <?php product_card($pr, 'shop.php#products'); ?>
            <?php endforeach; ?>
        </div>
    </section>

<?php endif; ?>

<?php
$cg = rows(
    "SELECT title, body FROM pages WHERE slug = 'catering'"
)[0] ?? [
    'title' => 'Catering',
    'body' => 'For catering or bulk orders, please contact us for a quote'
];
?>

<section class="catering">
    <h2><?= e($cg['title']) ?></h2>

    <?php paras($cg['body']); ?>

    <a class="btn" href="page.php?slug=contact">
        Contact us
    </a>

    <?php if (is_file(__DIR__ . '/uploads/catering-cupcakes.jpg')): ?>
        <img
            src="uploads/catering-cupcakes.jpg"
            alt="Trays of mini cupcakes prepared for a catering order"
            loading="lazy"
        >
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>