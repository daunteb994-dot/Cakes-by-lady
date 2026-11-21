<?php
// Lesson planning: each plan links to class_types.id using lesson_plans.id.

require '../includes/auth.php';
require_admin();

$labels = [
    'class_description'  => 'Class overview',
    'learning_objectives' => 'Learning outcomes',
    'preparation'        => 'Preparation checklist',
    'equipment'          => 'Equipment and materials',
    'ingredients'        => 'Ingredients and allergens',
    'lesson_steps'       => 'Session timeline and teaching steps',
    'safety_allergens'   => 'Safety, hygiene and allergens',
    'adaptations'        => 'Inclusion and differentiation',
    'assessment'         => 'Success criteria and feedback',
    'take_home'          => 'Take-home and extension ideas'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $cid = (int)($_POST['class_id'] ?? 0);

    if ($cid <= 0) {
        flash('Please select a valid class.');
        header('Location: lessons.php');
        exit;
    }

    try {
        // Confirm that the selected class exists.
        $classRows = rows(
            'SELECT id, title, audience, ages, duration
             FROM class_types
             WHERE id = ' . $cid . '
             LIMIT 1'
        );

        if (!$classRows) {
            throw new RuntimeException('The selected class could not be found.');
        }

        $class = $classRows[0];

        $fields = [];
        $values = [];

        foreach ($labels as $column => $label) {
            $fields[$column] = trim(
                (string)($_POST['f'][$column] ?? '')
            );
        }

        // Check whether a lesson plan already exists for this class.
        $existing = rows(
            'SELECT plan_id
             FROM lesson_plans
             WHERE id = ' . $cid . '
             LIMIT 1'
        );

        if ($existing) {
            // Update the existing plan without creating duplicates.
            $sets = [];
            $params = [];

            foreach ($fields as $column => $value) {
                $sets[] = "`$column` = ?";
                $params[] = $value;
            }

            $params[] = $cid;

            $sql = 'UPDATE lesson_plans
                    SET ' . implode(', ', $sets) . '
                    WHERE id = ?';

            db()->prepare($sql)->execute($params);
        } else {
            // Create a new plan using the existing table structure.
            $slug = strtolower(trim($class['title']));
            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
            $slug = trim($slug, '-');

            $sql = 'INSERT INTO lesson_plans
                (
                    id,
                    class_name,
                    slug,
                    audience,
                    age_range,
                    duration_minutes,
                    class_description,
                    learning_objectives,
                    preparation,
                    equipment,
                    ingredients,
                    lesson_steps,
                    safety_allergens,
                    adaptations,
                    assessment,
                    take_home,
                    published,
                    sort_order
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0
                )';

            $params = [
                $cid,
                $class['title'],
                $slug,
                $class['audience'] ?? '',
                $class['ages'] ?? '',
                (int)($class['duration'] ?? 0),
                $fields['class_description'],
                $fields['learning_objectives'],
                $fields['preparation'],
                $fields['equipment'],
                $fields['ingredients'],
                $fields['lesson_steps'],
                $fields['safety_allergens'],
                $fields['adaptations'],
                $fields['assessment'],
                $fields['take_home']
            ];

            db()->prepare($sql)->execute($params);
        }

        flash('Lesson plan saved successfully.');

    } catch (Throwable $t) {
        error_log((string)$t);
        flash('Could not save the lesson plan. Check the database columns and required fields.');
    }

    header('Location: lessons.php?class=' . $cid);
    exit;
}

function lp_render(string $text): void
{
    $text = trim($text);

    if ($text === '') {
        echo '<p><em>Not written yet.</em></p>';
        return;
    }

    $mode = '';

    $close = function () use (&$mode) {
        if ($mode !== '') {
            echo '</' . $mode . '>';
        }
        $mode = '';
    };

    foreach (preg_split('/\R/', $text) as $line) {
        $line = rtrim($line);

        if ($line === '') {
            $close();
            continue;
        }

        if (preg_match('/^\s*-\s+(.*)$/', $line, $m)) {
            if ($mode !== 'ul') {
                $close();
                echo '<ul>';
                $mode = 'ul';
            }

            echo '<li>' . e($m[1]) . '</li>';

        } elseif (preg_match('/^\s*\d+[.)]\s+(.*)$/', $line, $m)) {
            if ($mode !== 'ol') {
                $close();
                echo '<ol>';
                $mode = 'ol';
            }

            echo '<li>' . e($m[1]) . '</li>';

        } elseif (preg_match('/^[^.!?]{3,80}:$/', $line)) {
            $close();
            echo '<h4>' . e(rtrim($line, ':')) . '</h4>';

        } else {
            $close();
            echo '<p>' . e($line) . '</p>';
        }
    }

    $close();
}

$classes = rows(
    'SELECT id, title, audience, ages, duration, group_size
     FROM class_types
     ORDER BY sort_order, id'
);

$cid = isset($_GET['class'])
    ? (int)$_GET['class']
    : (int)($classes[0]['id'] ?? 0);

$edit = !empty($_GET['edit']);

$cur = null;

foreach ($classes as $class) {
    if ((int)$class['id'] === $cid) {
        $cur = $class;
        break;
    }
}

$plan = [];

if ($cur) {
    $result = rows(
        'SELECT *
         FROM lesson_plans
         WHERE id = ' . $cid . '
         LIMIT 1'
    );

    $plan = $result[0] ?? [];
}

admin_head('Lesson planning');
?>

<style>
.lp-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem;
    margin: .6rem 0 1.2rem;
}
.lp-tabs a {
    border: 2px solid var(--pink);
    border-radius: 999px;
    padding: .3rem .95rem;
    text-decoration: none;
    color: var(--ink);
    font-size: .88rem;
    background: #fff;
}
.lp-tabs a.on {
    background: var(--aqua);
    border-color: var(--ink);
    font-weight: 600;
}
.lp-meta {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem;
    margin: .4rem 0 .8rem;
}
.lp-sec h4 {
    font: 600 1.02rem Lora, serif;
    margin: 1rem 0 .2rem;
}
.lp-sec ul, .lp-sec ol {
    margin: .3rem 0 .6rem 1.3rem;
    padding: 0;
}
.lp-sec li {
    margin: .2rem 0;
}
.lp-toc {
    columns: 2;
    font-size: .9rem;
    margin: .5rem 0 0;
    padding-left: 1.1rem;
}
.adm textarea.lp {
    min-height: 11rem;
    line-height: 1.5;
}
@media print {
    .adm-side, .no-print, .adm-foot, .lp-tabs {
        display: none !important;
    }
    .adm-wrap {
        display: block;
    }
    .adm-main {
        padding: 0;
        max-width: none;
    }
    .adm .card {
        break-inside: avoid;
        border: 1px solid #bbb;
    }
    body.adm {
        background: #fff;
    }
}
</style>

<h1>Lesson planning</h1>

<p class="no-print">
    Create and maintain a detailed lesson plan for each class,
    including preparation, equipment, ingredients and allergens,
    teaching steps, inclusion, assessment and take-home activities.
</p>

<div class="lp-tabs no-print">
    <?php foreach ($classes as $class): ?>
        <a
            href="lessons.php?class=<?= (int)$class['id'] ?>"
            <?= (int)$class['id'] === $cid ? 'class="on"' : '' ?>
        ><?= e($class['title']) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$cur): ?>

    <p>No classes found. Add a class in the class management area first.</p>

<?php elseif (!$plan && !$edit): ?>

    <div class="card">
        <h2><?= e($cur['title']) ?></h2>
        <p>There is no lesson plan for this class yet.</p>
        <a class="btn"
           href="lessons.php?class=<?= $cid ?>&amp;edit=1">
            Write a plan
        </a>
    </div>

<?php elseif ($edit): ?>

    <form method="post" class="card">
        <?= csrf_field() ?>

        <input type="hidden" name="class_id" value="<?= $cid ?>">

        <h2>Editing: <?= e($cur['title']) ?></h2>

        <p>
            Plain text is supported. Start a line with "- " for a bullet,
            or "1. " for a numbered step. A short line ending in a colon
            becomes a subheading. Leave a blank line between paragraphs.
        </p>

        <?php foreach ($labels as $key => $label): ?>
            <label>
                <?= e($label) ?>
                <textarea
                    class="lp"
                    name="f[<?= e($key) ?>]"
                    rows="10"
                ><?= e((string)($plan[$key] ?? '')) ?></textarea>
            </label>
        <?php endforeach; ?>

        <button class="btn" type="submit">Save lesson plan</button>

        <a class="btn sm"
           href="lessons.php?class=<?= $cid ?>">
            Cancel
        </a>
    </form>

<?php else: ?>

    <div class="card">
        <h2><?= e($cur['title']) ?></h2>

        <div class="lp-meta">
            <?php
            $meta = [
                'audience' => 'For',
                'ages' => 'Ages',
                'duration' => 'Duration',
                'group_size' => 'Group size'
            ];

            foreach ($meta as $key => $label):
                if (!empty($cur[$key])):
            ?>
                <span class="pill">
                    <?= e($label) ?>: <?= e((string)$cur[$key]) ?>
                </span>
            <?php
                endif;
            endforeach;
            ?>
        </div>

        <p class="no-print">
            <a class="btn sm"
               href="lessons.php?class=<?= $cid ?>&amp;edit=1">
                Edit this plan
            </a>

            <button type="button" class="btn sm"
                    onclick="window.print()">
                Print or save as PDF
            </button>

            <?php if (!empty($plan['updated_at'])): ?>
                <small>
                    Last saved <?= e((string)$plan['updated_at']) ?>
                </small>
            <?php endif; ?>
        </p>

        <ol class="lp-toc no-print">
            <?php foreach ($labels as $key => $label): ?>
                <li>
                    <a href="#lp-<?= e($key) ?>">
                        <?= e($label) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </div>

    <?php $number = 0; ?>

    <?php foreach ($labels as $key => $label): ?>
        <?php $number++; ?>

        <div class="card lp-sec" id="lp-<?= e($key) ?>">
            <h2><?= $number ?>. <?= e($label) ?></h2>
            <?php lp_render((string)($plan[$key] ?? '')); ?>
        </div>
    <?php endforeach; ?>

<?php endif; ?>

<?php admin_foot(); ?>
```