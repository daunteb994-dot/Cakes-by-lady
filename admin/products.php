
<?php
require_once __DIR__ . '/../includes/cart_lib.php';
require_admin();
require_once __DIR__ . '/../includes/social_lib.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Cakes by Lady - Product Management
|--------------------------------------------------------------------------
| Add, edit, show/hide products and upload product images.
| Uses the existing products table and admin layout.
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['products_csrf_token'])) {
    $_SESSION['products_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['products_csrf_token'];
$errors = [];
$success = '';

$form = [
    'id'               => 0,
    'name'             => '',
    'description'      => '',
    'price'            => '',
    'image_path'       => '',
    'category'         => '',
    'ingredients'      => '',
    'allergens'        => '',
    'sort_order'       => '0',
    'visible'          => 1,
    'allergen_checked' => 0,
];

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function ck_product_money(int $pence): string
{
    return '£' . number_format($pence / 100, 2);
}

function ck_product_redirect(): void
{
    header('Location: products.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Process submitted forms
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['csrf_token'] ?? '');

    if (
        $submittedToken === '' ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $errors[] = 'Your session has expired. Refresh the page and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        /*
        |------------------------------------------------------------------
        | Show or hide a product
        |------------------------------------------------------------------
        */

        if ($action === 'toggle_visibility') {
            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (!$id) {
                $errors[] = 'Invalid product ID.';
            } else {
                try {
                    $stmt = db()->prepare(
                        'UPDATE products
                         SET visible = CASE
                             WHEN visible = 1 THEN 0
                             ELSE 1
                         END
                         WHERE id = ?'
                    );
                    $stmt->execute([(int)$id]);

                    $check = db()->prepare(
                        'SELECT id FROM products WHERE id = ?'
                    );
                    $check->execute([(int)$id]);

                    if (!$check->fetch(PDO::FETCH_ASSOC)) {
                        $errors[] = 'The product could not be found.';
                    } else {
                        $_SESSION['products_flash'] =
                            'Product visibility updated successfully.';
                        ck_product_redirect();
                    }
                } catch (Throwable $t) {
                    error_log(
                        'Product visibility error: ' . $t->getMessage()
                    );
                    $errors[] =
                        'Could not update product visibility. Please try again.';
                }
            }
        }

        /*
        |------------------------------------------------------------------
        | Add or edit a product
        |------------------------------------------------------------------
        */

        elseif ($action === 'save') {
            $rawId = filter_var(
                $_POST['id'] ?? 0,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0]]
            );

            $form['id'] = $rawId === false ? 0 : (int)$rawId;
            $form['name'] = trim((string)($_POST['name'] ?? ''));
            $form['description'] = trim((string)($_POST['description'] ?? ''));
            $form['price'] = trim((string)($_POST['price'] ?? ''));
            $form['category'] = trim((string)($_POST['category'] ?? ''));
            $form['ingredients'] = trim((string)($_POST['ingredients'] ?? ''));
            $form['allergens'] = trim((string)($_POST['allergens'] ?? ''));
            $form['sort_order'] = trim((string)($_POST['sort_order'] ?? '0'));
            $form['visible'] = isset($_POST['visible']) ? 1 : 0;
            $form['allergen_checked'] =
                isset($_POST['allergen_checked']) ? 1 : 0;

            /*
            |------------------------------------------------------------------
            | Validate the product fields
            |------------------------------------------------------------------
            */

            if ($form['name'] === '') {
                $errors[] = 'Please enter a product name.';
            } elseif (strlen($form['name']) > 150) {
                $errors[] = 'The product name must not exceed 150 characters.';
            }

            if (strlen($form['description']) > 10000) {
                $errors[] = 'The description is too long.';
            }

            if ($form['category'] === '') {
                $errors[] = 'Please enter a product category.';
            } elseif (strlen($form['category']) > 100) {
                $errors[] = 'The category must not exceed 100 characters.';
            }

            if (
                $form['price'] === '' ||
                !preg_match('/^\d{1,7}(?:\.\d{1,2})?$/', $form['price'])
            ) {
                $errors[] = 'Enter a valid price, for example 11.99.';
            }

            $pricePence = 0;

            if (
                $form['price'] !== '' &&
                preg_match('/^\d{1,7}(?:\.\d{1,2})?$/', $form['price'])
            ) {
                $pricePence = (int)round((float)$form['price'] * 100);

                if ($pricePence > 999999999) {
                    $errors[] = 'The product price is too high.';
                }
            }

            if (
                $form['sort_order'] === '' ||
                !preg_match('/^\d{1,6}$/', $form['sort_order'])
            ) {
                $errors[] =
                    'Display order must be a whole number from 0 to 999999.';
            }

            if (strlen($form['ingredients']) > 10000) {
                $errors[] = 'The ingredients field is too long.';
            }

            if (strlen($form['allergens']) > 5000) {
                $errors[] = 'The allergens field is too long.';
            }

            /*
            |------------------------------------------------------------------
            | Load the existing product and retain its current image
            |------------------------------------------------------------------
            */

            $existing = null;

            if ($form['id'] > 0) {
                try {
                    $stmt = db()->prepare(
                        'SELECT id, image_path, ingredients, allergens
                         FROM products
                         WHERE id = ?'
                    );
                    $stmt->execute([$form['id']]);
                    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$existing) {
                        $errors[] =
                            'The product you are editing could not be found.';
                    } else {
                        // Keep the current image unless a replacement is uploaded.
                        $form['image_path'] =
                            (string)($existing['image_path'] ?? '');
                    }
                } catch (Throwable $t) {
                    error_log('Product lookup error: ' . $t->getMessage());
                    $errors[] = 'Could not load the existing product.';
                }
            } else {
                $form['image_path'] = '';
            }

            /*
            |------------------------------------------------------------------
            | Require a new allergen check if the details have changed
            |------------------------------------------------------------------
            */

            if ($existing) {
                if (
                    (string)($existing['ingredients'] ?? '') !==
                        $form['ingredients'] ||
                    (string)($existing['allergens'] ?? '') !==
                        $form['allergens']
                ) {
                    $form['allergen_checked'] = 0;
                }
            }

            /*
            |------------------------------------------------------------------
            | Validate uploaded image
            |------------------------------------------------------------------
            */

            $upload = $_FILES['product_image'] ?? null;
            $hasNewImage = false;
            $mime = '';
            $allowedImages = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];

            if ($upload && (int)$upload['error'] !== UPLOAD_ERR_NO_FILE) {
                if ((int)$upload['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'The image upload failed. Please try again.';
                } elseif ((int)$upload['size'] > 5 * 1024 * 1024) {
                    $errors[] = 'Images must be no larger than 5 MB.';
                } elseif (!is_uploaded_file($upload['tmp_name'])) {
                    $errors[] = 'The uploaded file could not be verified.';
                } else {
                    $imageInfo = @getimagesize($upload['tmp_name']);

                    if (class_exists('finfo')) {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = (string)$finfo->file($upload['tmp_name']);
                    }

                    if (
                        !$imageInfo ||
                        !isset($allowedImages[$mime]) ||
                        (string)($imageInfo['mime'] ?? '') !== $mime
                    ) {
                        $errors[] =
                            'Choose a valid JPG, PNG, WEBP or GIF image.';
                    } else {
                        $hasNewImage = true;
                    }
                }
            }

            /*
            |------------------------------------------------------------------
            | Save the uploaded image into /uploads
            |------------------------------------------------------------------
            */

            $newImageFullPath = null;

            if (!$errors && $hasNewImage) {
                $uploadDirectory = __DIR__ . '/../uploads';

                if (
                    !is_dir($uploadDirectory) &&
                    !@mkdir($uploadDirectory, 0755, true) &&
                    !is_dir($uploadDirectory)
                ) {
                    $errors[] =
                        'The uploads folder could not be created. Check your hosting permissions.';
                } elseif (!is_writable($uploadDirectory)) {
                    $errors[] =
                        'The uploads folder is not writable. Check its permissions in InfinityFree.';
                } else {
                    try {
                        $extension = $allowedImages[$mime];
                        $filename = 'product-' .
                            bin2hex(random_bytes(16)) .
                            '.' . $extension;

                        $newImageFullPath =
                            $uploadDirectory . '/' . $filename;

                        if (
                            move_uploaded_file(
                                $upload['tmp_name'],
                                $newImageFullPath
                            )
                        ) {
                            $form['image_path'] = 'uploads/' . $filename;
                        } else {
                            $newImageFullPath = null;
                            $errors[] =
                                'The image could not be saved. Check the uploads folder permissions.';
                        }
                    } catch (Throwable $t) {
                        error_log('Product image upload error: ' . $t->getMessage());
                        $newImageFullPath = null;
                        $errors[] = 'Could not process the uploaded image.';
                    }
                }
            }

            /*
            |------------------------------------------------------------------
            | Save product details to MySQL
            |------------------------------------------------------------------
            */

            if (!$errors) {
                try {
                    if ($form['id'] > 0) {
                        $stmt = db()->prepare(
                            'UPDATE products
                             SET name = ?,
                                 description = ?,
                                 price_pence = ?,
                                 image_path = ?,
                                 visible = ?,
                                 sort_order = ?,
                                 category = ?,
                                 ingredients = ?,
                                 allergens = ?,
                                 allergen_checked = ?
                             WHERE id = ?'
                        );

                        $stmt->execute([
                            $form['name'],
                            $form['description'],
                            $pricePence,
                            $form['image_path'],
                            $form['visible'],
                            (int)$form['sort_order'],
                            $form['category'],
                            $form['ingredients'],
                            $form['allergens'],
                            $form['allergen_checked'],
                            $form['id'],
                        ]);

                        $_SESSION['products_flash'] =
                            'Product updated successfully.';
                    } else {
                        $stmt = db()->prepare(
                            'INSERT INTO products
                            (
                                name,
                                description,
                                price_pence,
                                image_path,
                                visible,
                                sort_order,
                                category,
                                ingredients,
                                allergens,
                                allergen_checked
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );

                        $stmt->execute([
                            $form['name'],
                            $form['description'],
                            $pricePence,
                            $form['image_path'],
                            $form['visible'],
                            (int)$form['sort_order'],
                            $form['category'],
                            $form['ingredients'],
                            $form['allergens'],
                            $form['allergen_checked'],
                        ]);

                        $soc = '';
                        if (!empty($_POST['share_social']) && (int)$form['visible'] === 1) {
                            $soc = ck_soc_share(
                                'product',
                                $form['name'],
                                trim('New in the shop: ' . $form['name'] . ' · ' . ck_product_money($pricePence) . "\n\n" . $form['description']),
                                'shop.php',
                                (string)$form['image_path']
                            );
                        }
                        $_SESSION['products_flash'] =
                            'Product added successfully.' . ($soc !== '' ? ' ' . $soc : '');
                    }

                    ck_product_redirect();

                } catch (Throwable $t) {
                    error_log('Product save error: ' . $t->getMessage());

                    // Remove a newly uploaded file if the database save failed.
                    if (
                        $newImageFullPath !== null &&
                        is_file($newImageFullPath)
                    ) {
                        @unlink($newImageFullPath);
                    }

                    $errors[] =
                        'The product could not be saved. Please try again.';
                }
            }
        } else {
            $errors[] = 'Unknown form action.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Success message
|--------------------------------------------------------------------------
*/

if (!empty($_SESSION['products_flash'])) {
    $success = (string)$_SESSION['products_flash'];
    unset($_SESSION['products_flash']);
}

/*
|--------------------------------------------------------------------------
| Load product for editing
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $editId = filter_input(
        INPUT_GET,
        'edit',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($editId) {
        try {
            $stmt = db()->prepare(
                'SELECT *
                 FROM products
                 WHERE id = ?'
            );
            $stmt->execute([(int)$editId]);
            $editing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($editing) {
                $form = [
                    'id'               => (int)$editing['id'],
                    'name'             => (string)$editing['name'],
                    'description'      => (string)($editing['description'] ?? ''),
                    'price'            => number_format(
                        ((int)$editing['price_pence']) / 100,
                        2,
                        '.',
                        ''
                    ),
                    'image_path'       => (string)($editing['image_path'] ?? ''),
                    'category'         => (string)($editing['category'] ?? ''),
                    'ingredients'      => (string)($editing['ingredients'] ?? ''),
                    'allergens'        => (string)($editing['allergens'] ?? ''),
                    'sort_order'       => (string)($editing['sort_order'] ?? 0),
                    'visible'          => (int)$editing['visible'],
                    'allergen_checked' => (int)$editing['allergen_checked'],
                ];
            } else {
                $errors[] = 'That product could not be found.';
            }
        } catch (Throwable $t) {
            error_log('Product edit error: ' . $t->getMessage());
            $errors[] = 'Could not load the product for editing.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load all products
|--------------------------------------------------------------------------
*/

try {
    $products = rows(
        'SELECT id, name, description, price_pence, image_path,
                visible, sort_order, category, ingredients,
                allergens, allergen_checked
         FROM products
         ORDER BY sort_order ASC, id DESC'
    );
} catch (Throwable $t) {
    error_log('Product list error: ' . $t->getMessage());
    $products = [];
    $errors[] = 'Products could not be loaded from the database.';
}

/*
|--------------------------------------------------------------------------
| Display page
|--------------------------------------------------------------------------
*/

admin_head('Products');
?>

<h1>Products</h1>
<p>Manage your products, images, prices and allergen information.</p>

<?php if ($success !== ''): ?>
    <div class="card">
        <p><?= e($success) ?></p>
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="card">
        <h2>Please check the following</h2>
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="tiles">
    <div class="tile">
        <b><?= count($products) ?></b>
        <span>Total products</span>
    </div>

    <div class="tile">
        <b><?= count(array_filter(
            $products,
            static function ($p) {
                return (int)$p['visible'] === 1;
            }
        )) ?></b>
        <span>Visible in shop</span>
    </div>

    <div class="tile">
        <b><?= count(array_filter(
            $products,
            static function ($p) {
                return (int)$p['allergen_checked'] !== 1;
            }
        )) ?></b>
        <span>Allergen checks needed</span>
    </div>
</div>

<div class="card" id="product-form">
    <h2><?= $form['id'] > 0 ? 'Edit product' : 'Add a product' ?></h2>

    <form
        method="post"
        action="products.php<?= $form['id'] > 0 ? '?edit=' . (int)$form['id'] : '' ?>"
        enctype="multipart/form-data"
    >
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

        <p>
            <label for="product-name"><strong>Product name *</strong></label><br>
            <input
                type="text"
                id="product-name"
                name="name"
                maxlength="150"
                required
                value="<?= e($form['name']) ?>"
                style="width:100%;max-width:650px"
            >
        </p>

        <p>
            <label for="product-description"><strong>Description</strong></label><br>
            <textarea
                id="product-description"
                name="description"
                rows="4"
                style="width:100%;max-width:850px"
            ><?= e($form['description']) ?></textarea>
        </p>

        <p>
            <label for="product-price"><strong>Price in pounds *</strong></label><br>
            <input
                type="number"
                id="product-price"
                name="price"
                min="0"
                max="9999999.99"
                step="0.01"
                required
                value="<?= e($form['price']) ?>"
                placeholder="11.99"
            >
        </p>

        <p>
            <label for="product-category"><strong>Category *</strong></label><br>
            <input
                type="text"
                id="product-category"
                name="category"
                maxlength="100"
                required
                value="<?= e($form['category']) ?>"
                placeholder="Cupcakes"
                style="width:100%;max-width:450px"
            >
        </p>

        <hr>

        <h3>Product image</h3>

        <?php if ($form['image_path'] !== ''): ?>
            <p>Current saved image:</p>
            <img
                src="../<?= e($form['image_path']) ?>"
                alt="<?= e($form['name'] !== '' ? $form['name'] : 'Product image') ?>"
                style="display:block;width:160px;height:160px;object-fit:cover;border-radius:10px;margin-bottom:12px"
            >
            <p>
                <small>
                    To keep this image, leave the upload field empty.
                    Select another image below to replace it.
                </small>
            </p>
        <?php else: ?>
            <p>No image has been saved for this product yet.</p>
        <?php endif; ?>

        <p>
            <label for="product-image"><strong>Choose a picture from your computer</strong></label><br>
            <input
                type="file"
                id="product-image"
                name="product_image"
                accept="image/jpeg,image/png,image/webp,image/gif"
            ><br>
            <small>
                Accepted formats: JPG, PNG, WEBP and GIF.
                Maximum file size: 5 MB.
            </small>
        </p>

        <div id="image-preview-container" hidden>
            <p><strong>New image preview</strong></p>
            <img
                id="image-preview"
                src=""
                alt="Selected image preview"
                style="width:160px;height:160px;object-fit:cover;border-radius:10px"
            >
        </div>

        <hr>

        <p>
            <label for="product-ingredients"><strong>Ingredients</strong></label><br>
            <textarea
                id="product-ingredients"
                name="ingredients"
                rows="5"
                style="width:100%;max-width:850px"
            ><?= e($form['ingredients']) ?></textarea>
        </p>

        <p>
            <label for="product-allergens"><strong>Allergens</strong></label><br>
            <textarea
                id="product-allergens"
                name="allergens"
                rows="3"
                style="width:100%;max-width:850px"
                placeholder="For example: wheat (gluten), eggs, milk, soya"
            ><?= e($form['allergens']) ?></textarea>
        </p>

        <p>
            <label for="product-sort"><strong>Display order</strong></label><br>
            <input
                type="number"
                id="product-sort"
                name="sort_order"
                min="0"
                max="999999"
                step="1"
                required
                value="<?= e($form['sort_order']) ?>"
            >
        </p>

        <p>
            <label>
                <input
                    type="checkbox"
                    name="visible"
                    value="1"
                    <?= (int)$form['visible'] === 1 ? 'checked' : '' ?>
                >
                Show this product in the shop
            </label>
        </p>

        <p>
            <label>
                <input
                    type="checkbox"
                    name="allergen_checked"
                    value="1"
                    <?= (int)$form['allergen_checked'] === 1 ? 'checked' : '' ?>
                >
                Ingredients and allergen information have been checked
            </label>
        </p>

        <?php if ((int)$form['id'] === 0): ?><p><?= ck_soc_checkbox('products') ?></p><?php endif; ?>

        <p>
            <button type="submit" class="btn">
                <?= $form['id'] > 0 ? 'Save changes' : 'Add product' ?>
            </button>

            <?php if ($form['id'] > 0): ?>
                <a class="btn" href="products.php">Cancel editing</a>
            <?php endif; ?>
        </p>
    </form>
</div>

<div class="card">
    <h2>All products</h2>

    <?php if (!$products): ?>
        <p>No products have been added yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Visibility</th>
                    <th>Allergen check</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($products as $p): ?>
                    <tr>
                        <td>
                            <?php if (!empty($p['image_path'])): ?>
                                <img
                                    src="../<?= e($p['image_path']) ?>"
                                    alt="<?= e($p['name']) ?>"
                                    loading="lazy"
                                    style="width:65px;height:65px;object-fit:cover;border-radius:8px"
                                >
                            <?php else: ?>
                                No image
                            <?php endif; ?>
                        </td>

                        <td>
                            <strong><?= e($p['name']) ?></strong>
                            <?php if (!empty($p['description'])): ?>
                                <br><?= e($p['description']) ?>
                            <?php endif; ?>
                        </td>

                        <td><?= e($p['category'] ?? '') ?></td>

                        <td><?= e(ck_product_money((int)$p['price_pence'])) ?></td>

                        <td>
                            <?= (int)$p['visible'] === 1 ? 'Visible' : 'Hidden' ?>
                        </td>

                        <td>
                            <?= (int)$p['allergen_checked'] === 1
                                ? 'Checked'
                                : 'Needs checking' ?>
                        </td>

                        <td>
                            <a
                                class="btn"
                                href="products.php?edit=<?= (int)$p['id'] ?>#product-form"
                            >Edit</a>

                            <form
                                method="post"
                                action="products.php"
                                style="display:inline"
                                onsubmit="return confirm('Change the visibility of this product?');"
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrfToken) ?>"
                                >
                                <input
                                    type="hidden"
                                    name="action"
                                    value="toggle_visibility"
                                >
                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$p['id'] ?>"
                                >

                                <button type="submit" class="btn">
                                    <?= (int)$p['visible'] === 1 ? 'Hide' : 'Show' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
(function () {
    const input = document.getElementById('product-image');
    const preview = document.getElementById('image-preview');
    const container = document.getElementById('image-preview-container');

    if (!input || !preview || !container) return;

    let currentUrl = null;

    input.addEventListener('change', function () {
        if (currentUrl) {
            URL.revokeObjectURL(currentUrl);
            currentUrl = null;
        }

        const file = input.files && input.files[0];

        if (!file) {
            container.hidden = true;
            preview.removeAttribute('src');
            return;
        }

        const allowed = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif'
        ];

        if (!allowed.includes(file.type) || file.size > 5 * 1024 * 1024) {
            alert('Choose a JPG, PNG, WEBP or GIF image no larger than 5 MB.');
            input.value = '';
            container.hidden = true;
            preview.removeAttribute('src');
            return;
        }

        currentUrl = URL.createObjectURL(file);
        preview.src = currentUrl;
        container.hidden = false;
    });
})();
</script>

<?php admin_foot(); ?>
