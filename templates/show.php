<?php use function Promptbook\e; $old = $version['version'] !== $prompt['latest']; ?>
<article class="prompt">
  <div class="title-row">
    <div>
      <h1><?= e($prompt['title']) ?></h1>
      <?php if ($prompt['description'] !== ''): ?><p class="muted"><?= e($prompt['description']) ?></p><?php endif ?>
      <p class="meta">
        <?php foreach ($prompt['tags'] as $t): ?><a class="tag" href="/?tag=<?= e($t) ?>"><?= e($t) ?></a><?php endforeach ?>
        Version <?= $version['version'] ?> of <?= $prompt['latest'] ?> · <?= e($version['version_created_at']) ?> UTC
      </p>
    </div>
    <div class="actions">
      <a class="button" href="/p/<?= e($prompt['slug']) ?>/edit">Edit</a>
      <a class="button" href="/p/<?= e($prompt['slug']) ?>/history">History</a>
    </div>
  </div>
  <?php if ($old): ?>
    <div class="notice">
      This is an older version.
      <a href="/p/<?= e($prompt['slug']) ?>">See the current one</a>
      <form method="post" action="/p/<?= e($prompt['slug']) ?>/restore/<?= $version['version'] ?>">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button>Restore this version</button>
      </form>
    </div>
  <?php endif ?>

  <div class="fill">
    <?php if ($version['variables']): ?>
      <form class="vars" method="get" action="" id="vars">
        <h2>Fill in</h2>
        <?php foreach ($version['variables'] as $name): ?>
          <label><?= e($name) ?>
            <textarea name="v[<?= e($name) ?>]" data-var="<?= e($name) ?>" rows="3"><?= e($values[$name] ?? '') ?></textarea>
          </label>
        <?php endforeach ?>
        <noscript><button>Show the filled-in prompt</button></noscript>
      </form>
    <?php endif ?>
    <section class="preview">
      <div class="preview-head">
        <h2><?= $version['variables'] ? 'Prompt' : 'Prompt text' ?></h2>
        <span class="muted" id="missing"><?= $rendered['missing'] ? count($rendered['missing']) . ' left to fill in' : '' ?></span>
        <button type="button" class="primary" id="copy">Copy</button>
      </div>
      <pre id="preview"><?= e($rendered['text']) ?></pre>
      <script type="application/json" id="template"><?= json_encode($version['body'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    </section>
  </div>
  <?php if ($version['note'] !== ''): ?><p class="meta">Note for this version: <?= e($version['note']) ?></p><?php endif ?>
</article>
