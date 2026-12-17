<?php use function Promptbook\e; ?>
<div class="list-head">
  <h1><?= $q !== '' || $tag !== '' ? count($prompts) . ' found' : 'Prompts' ?></h1>
  <?php if ($tags): ?>
    <div class="tags">
      <?php foreach ($tags as $name => $count): ?>
        <a class="tag<?= $name === $tag ? ' on' : '' ?>" href="/?tag=<?= e($name === $tag ? '' : $name) ?>"><?= e($name) ?> <span><?= $count ?></span></a>
      <?php endforeach ?>
    </div>
  <?php endif ?>
</div>
<?php if (!$prompts): ?>
  <p class="empty"><?= $q !== '' || $tag !== '' ? 'No prompts match.' : 'No prompts yet. Make the first one with New prompt.' ?></p>
<?php endif ?>
<ul class="cards">
  <?php foreach ($prompts as $p): ?>
    <li>
      <a href="/p/<?= e($p['slug']) ?>">
        <strong><?= e($p['title']) ?></strong>
        <?php if ($p['description'] !== ''): ?><span class="muted"><?= e($p['description']) ?></span><?php endif ?>
        <span class="meta">
          <?= $p['variables'] ? e(implode(', ', $p['variables'])) . ' · ' : '' ?>version <?= $p['version'] ?> · <?= e(substr($p['updated_at'], 0, 10)) ?>
        </span>
      </a>
    </li>
  <?php endforeach ?>
</ul>
<footer class="tools">
  <a href="/export">Export all</a>
  <form method="post" action="/import" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label>Import <input type="file" name="file" accept=".json,application/json" required></label>
    <button>Import</button>
  </form>
</footer>
