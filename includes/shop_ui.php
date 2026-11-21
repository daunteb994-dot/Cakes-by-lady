<?php
/** Shop cards with allergen and ingredient information. */

const ALLERGENS = [
    'celery' => 'Celery',
    'gluten' => 'Cereals containing gluten',
    'crustaceans' => 'Crustaceans',
    'eggs' => 'Eggs',
    'fish' => 'Fish',
    'lupin' => 'Lupin',
    'milk' => 'Milk',
    'molluscs' => 'Molluscs',
    'mustard' => 'Mustard',
    'nuts' => 'Tree nuts',
    'peanuts' => 'Peanuts',
    'sesame' => 'Sesame',
    'soya' => 'Soya',
    'sulphites' => 'Sulphur dioxide / sulphites',
];

function shop_css(): void
{
?>
<style>
.pgrid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
    gap: 1.5rem;
    margin: 2rem 0;
    text-align: left;
}

.pcard {
    border: 2px solid var(--pink);
    border-radius: 24px;
    padding: 1rem 1.1rem 1.3rem;
    background: #fff;
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.pcard img,
.pcard .ph {
    width: 100%;
    aspect-ratio: 4 / 3;
    object-fit: cover;
    border-radius: 18px;
    background: var(--pink);
}

.ptag {
    align-self: flex-start;
    background: var(--ice);
    border-radius: 999px;
    padding: .05rem .75rem;
    font-size: .8rem;
    margin: .8rem 0 0;
}

.pcard h3 {
    font: 600 1.25rem Lora, serif;
    margin: .5rem 0 .2rem;
}

.pdesc {
    font-size: .95rem;
    margin: .2rem 0;
}

.pprice {
    font-size: 1.3rem;
    font-weight: 600;
    margin: .4rem 0;
}

.pinfo {
    background: #fcf6fb;
    border-radius: 14px;
    padding: .7rem .9rem;
    margin: .6rem 0;
    font-size: .88rem;
    line-height: 1.5;
}

.pinfo p {
    margin: .25rem 0;
}

.pinfo strong {
    font-weight: 600;
}

.chip {
    display: inline-block;
    background: #fff;
    border: 1px solid #e6cfe0;
    border-radius: 999px;
    padding: 0 .6rem;
    margin: .1rem .2rem .1rem 0;
    font-size: .8rem;
}

.chip.al {
    background: #fff3cd;
    border-color: #e8c766;
}

.pbuy {
    margin-top: auto;
    display: flex;
    flex-direction: column;
    gap: .7rem;
    align-items: stretch;
}

.pbuy .btn {
    margin: 0;
    width: 100%;
    box-sizing: border-box;
    padding: .65rem 1rem;
    cursor: pointer;
    text-align: center;
}

.quantity-label {
    display: flex;
    flex-direction: column;
    gap: .35rem;
    width: 100%;
    font-weight: 600;
}

.quantity-label select {
    width: 100%;
    box-sizing: border-box;
    padding: .65rem .8rem;
    border: 1px solid #d9c4d3;
    border-radius: 12px;
    background: #fff;
    color: var(--ink);
    font: inherit;
}

.masonry {
    columns: 3 260px;
    column-gap: 1.5rem;
    margin: 2rem 0;
}

.masonry img {
    width: 100%;
    border-radius: 28px;
    margin-bottom: 1.5rem;
    break-inside: avoid;
    height: auto;
}

.sec-title {
    text-align: center;
    font: italic 700 2rem 'Lobster Two', cursive;
    margin: 3rem 0 0;
}

.tiles {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 1.5rem;
    text-align: left;
    margin: 2rem 0;
}

.tile {
    text-decoration: none;
    border: 2px solid var(--pink);
    border-radius: 24px;
    overflow: hidden;
    background: #fff;
    color: inherit;
    transition: transform .2s;
}

.tile:hover {
    transform: translateY(-4px);
}

.tile img,
.tile .ph {
    aspect-ratio: 4 / 3;
    width: 100%;
    object-fit: cover;
    background: var(--pink);
    display: block;
}

.tile .t {
    padding: 1rem 1.2rem;
}

.tile h3 {
    font: italic 700 1.6rem 'Lobster Two', cursive;
    margin: 0;
}

.tile p {
    margin: .3rem 0 0;
    font-size: 1rem;
}

.detail {
    text-align: center;
    max-width: 760px;
    margin: 2rem auto;
}

.note {
    text-align: center;
    max-width: 640px;
    margin: 1.5rem auto;
}

.pick {
    display: flex;
    gap: 1rem;
    justify-content: center;
    align-items: flex-end;
    flex-wrap: wrap;
    margin: 1.5rem 0;
}

.pick label {
    font-weight: 600;
    text-align: left;
}

.pick select {
    display: block;
    font: inherit;
    padding: .6rem 1rem;
    border: 2px solid var(--ink);
    border-radius: 999px;
    background: #fff;
    min-width: 260px;
    margin-top: .3rem;
}

.flash {
    background: var(--ice);
    border: 2px solid var(--ink);
    border-radius: 12px;
    padding: .7rem 1rem;
}

@media (max-width: 600px) {
    .pgrid {
        grid-template-columns: 1fr;
        gap: 1rem;
    }

    .pcard {
        padding: .85rem;
    }

    .pick {
        align-items: stretch;
    }

    .pick label,
    .pick select,
    .pick > .btn {
        width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }
}
</style>
<?php
}

/**
 * Displays one product card with one quantity selector
 * and one Add to basket button.
 */
function product_card(array $pr, string $back): void
{
    $has = !empty($pr['image_path'])
        && is_file(dirname(__DIR__) . '/' . $pr['image_path']);

    $names = [];

    foreach (
        array_filter(explode(',', (string)($pr['allergens'] ?? '')))
        as $k
    ) {
        $k = trim($k);

        if (isset(ALLERGENS[$k])) {
            $names[] = ALLERGENS[$k];
        }
    }

    $ing = trim((string)($pr['ingredients'] ?? ''));
    $checked = !empty($pr['allergen_checked']);
    $unit = (int)$pr['price_pence'];
?>
    <article class="pcard cr">

        <?php if ($has): ?>
            <img
                src="<?= e($pr['image_path']) ?>"
                alt="<?= e($pr['name']) ?>"
                loading="lazy"
            >
        <?php else: ?>
            <div class="ph" aria-hidden="true"></div>
        <?php endif; ?>

        <?php if (!empty($pr['category'])): ?>
            <span class="ptag">
                <?= e($pr['category']) ?>
            </span>
        <?php endif; ?>

        <h3><?= e($pr['name']) ?></h3>

        <?php if (!empty($pr['description'])): ?>
            <p class="pdesc">
                <?= e($pr['description']) ?>
            </p>
        <?php endif; ?>

        <div class="pinfo">
            <?php if ($checked): ?>

                <?php if ($ing !== ''): ?>
                    <p>
                        <strong>Ingredients:</strong>
                        <?= e($ing) ?>
                    </p>
                <?php endif; ?>

                <p>
                    <strong>Allergens:</strong>

                    <?php if ($names): ?>
                        <?php foreach ($names as $n): ?>
                            <span class="chip al">
                                <?= e($n) ?>
                            </span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        none of the 14 main allergens
                    <?php endif; ?>
                </p>

            <?php else: ?>

                <p>
                    <strong>Ingredients and allergens:</strong>
                    available on request. Please ask us before ordering.
                </p>

            <?php endif; ?>

            <p>
                Made in a kitchen that handles allergens.
                See our <a href="terms.php#allergies">allergy terms</a>.
            </p>
        </div>

        <p class="pprice">
            <?= e(money($unit)) ?>
        </p>

        <!-- The single purchase form for this product -->
        <form method="post" action="cart.php" class="pbuy">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="add">

            <input type="hidden" name="kind" value="p">

            <input
                type="hidden"
                name="id"
                value="<?= (int)$pr['id'] ?>"
            >

            <input
                type="hidden"
                name="back"
                value="<?= e($back) ?>"
            >

            <label class="quantity-label">
                Quantity

                <select name="qty" aria-label="Quantity">
                    <?php for ($i = 1; $i <= 10; $i++): ?>
                        <option value="<?= $i ?>">
                            <?= $i ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </label>

            <button type="submit" class="btn pink">
                Add to basket
            </button>

        </form>

    </article>
<?php
}

