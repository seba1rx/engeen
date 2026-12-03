<?php /* Piston (built into exhaust): plain PHP, the context keys become variables. It does NOT escape: use htmlspecialchars(). Not recommended for production. */ ?>
<?php $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); ?>
<div class="card-body">
    <h5 class="card-title"><?= $e($title) ?></h5>
    <ul class="mb-2">
        <?php foreach ($items as $i => $item): ?>
            <li><?= $i + 1 ?>. <?= $e($item) ?></li>
        <?php endforeach ?>
    </ul>
    <p class="mb-1">Escaped input: <code><?= $e($userInput) ?></code></p>
    <?php if ($showTip): ?><p class="text-muted small mb-0">Tip: <?= $e($tip) ?></p><?php endif ?>
</div>
