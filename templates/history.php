<?php use function Promptbook\e; ?>
<h1>History</h1>
<p><a href="/p/<?= e($prompt['slug']) ?>"><?= e($prompt['title']) ?></a> · <?= count($versions) ?> version<?= count($versions) === 1 ? '' : 's' ?></p>
<table class="history">
  <thead><tr><th>Version</th><th>Saved (UTC)</th><th>Note</th><th>Length</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($versions as $v): ?>
    <tr>
      <td><a href="/p/<?= e($prompt['slug']) ?>/v/<?= $v['number'] ?>"><?= $v['number'] ?></a></td>
      <td><?= e($v['created_at']) ?></td>
      <td><?= e($v['note']) ?></td>
      <td><?= number_format($v['length']) ?> characters</td>
      <td><?php if ($v['number'] > 1): ?><a href="/p/<?= e($prompt['slug']) ?>/diff?from=<?= $v['number'] - 1 ?>&amp;to=<?= $v['number'] ?>">Changes</a><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
