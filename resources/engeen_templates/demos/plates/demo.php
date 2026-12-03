<?php /* Plates: plain PHP; $this->e() escapes. Name: 'framework::demos/plates/demo' */ ?>
<div class="card-body">
    <h5 class="card-title"><?= $this->e($title) ?></h5>
    <ul class="mb-2">
        <?php foreach ($items as $i => $item): ?>
            <li><?= $i + 1 ?>. <?= $this->e($item) ?></li>
        <?php endforeach ?>
    </ul>
    <p class="mb-1">Escaped input: <code><?= $this->e($userInput) ?></code></p>
    <?php if ($showTip): ?><p class="text-muted small mb-0">Tip: <?= $this->e($tip) ?></p><?php endif ?>
</div>
