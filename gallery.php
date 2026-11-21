<?php
$title = "Gallery | Cakes by Lady";

require_once __DIR__ . '/includes/header.php';

$cat = trim($_GET['cat'] ?? '');

$cats = db()->query(
    'SELECT DISTINCT category
     FROM gallery
     WHERE visible = 1
     ORDER BY category'
)->fetchAll(PDO::FETCH_COLUMN);

$st = db()->prepare(
    'SELECT title, image_path
     FROM gallery
     WHERE visible = 1
       AND (:c1 = "" OR category = :c2)
     ORDER BY sort_order, id DESC'
);

$st->execute([
    ':c1' => $cat,
    ':c2' => $cat
]);

/*
 * Build the image URL.
 * This assumes gallery.php is in the website root
 * and uploaded images are in the root /uploads folder.
 */
function galleryImageUrl($path)
{
    $path = trim((string) $path);

    if ($path === '') {
        return '';
    }

    // Keep externally hosted image URLs unchanged.
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    // Remove leading slashes and normalise stored paths.
    $path = ltrim(str_replace('\\', '/', $path), '/');

    // Prevent directory traversal.
    $parts = explode('/', $path);

    if (in_array('..', $parts, true)) {
        return '';
    }

    // Avoid adding uploads/ twice.
    if (strpos($path, 'uploads/') !== 0) {
        $path = 'uploads/' . $path;
    }

    return $path;
}
?>

<section class="gallery-sec">
    <h1>Gallery</h1>

    <p class="filters">
        <a href="gallery.php"
           <?= $cat === '' ? 'aria-current="true"' : '' ?>>
            All
        </a>

        <?php foreach ($cats as $c): ?>
            <a href="?cat=<?= urlencode($c) ?>"
               <?= $cat === $c ? 'aria-current="true"' : '' ?>>
                <?= e($c) ?>
            </a>
        <?php endforeach; ?>
    </p>

    <div class="masonry">
        <?php foreach ($st as $g): ?>
            <?php $imageUrl = galleryImageUrl($g['image_path']); ?>

            <?php if ($imageUrl !== ''): ?>
                <img
                    src="<?= e($imageUrl) ?>"
                    alt="<?= e($g['title']) ?>"
                    loading="lazy"
                    onerror="this.style.display='none';"
                >
            <?php else: ?>
                <p>Image unavailable: <?= e($g['title']) ?></p>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
```