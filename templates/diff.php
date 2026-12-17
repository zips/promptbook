<?php use function Promptbook\e; $added = count(array_filter($lines, fn ($l) => $l[0] === '+')); $removed = count(array_filter($lines, fn ($l) => $l[0] === '-')); ?>
<h1>Changes</h1>
<p>
  <a href="/p/<?= e($prompt['slug']) ?>"><?= e($prompt['title']) ?></a>:
  version <?= $from['version'] ?> to <?= $to['version'] ?> · <?= $added ?> line<?= $added === 1 ? '' : 's' ?> added, <?= $removed ?> removed
  · <a href="/p/<?= e($prompt['slug']) ?>/history">History</a>
</p>
<?php if ($to['note'] !== ''): ?><p class="meta">Note: <?= e($to['note']) ?></p><?php endif ?>
<pre class="diff"><?php foreach ($lines as [$op, $text]): ?><span class="<?= ['+' => 'add', '-' => 'del', ' ' => 'same'][$op] ?>"><?= e($op) . ' ' . e($text) . "\n" ?></span><?php endforeach ?></pre>
