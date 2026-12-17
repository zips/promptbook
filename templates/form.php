<?php use function Promptbook\e; ?>
<h1><?= $prompt ? 'Edit prompt' : 'New prompt' ?></h1>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
<form method="post" class="edit" action="<?= $prompt ? '/p/' . e($prompt['slug']) . '/edit' : '/new' ?>">
  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <label>Title <input name="title" value="<?= e($values['title']) ?>" required maxlength="200" autofocus></label>
  <label>Description <span class="muted">optional</span> <input name="description" value="<?= e($values['description']) ?>" maxlength="1000"></label>
  <label>Tags <span class="muted">separated by commas</span> <input name="tags" value="<?= e($values['tags']) ?>"></label>
  <label>Prompt
    <span class="muted">Write {{ name }} where a value goes; promptbook makes a field for each one.</span>
    <textarea name="body" rows="18" required spellcheck="true"><?= e($values['body']) ?></textarea>
  </label>
  <label>What changed <span class="muted">optional, saved with the version</span> <input name="note" value="<?= e($values['note']) ?>" maxlength="200"></label>
  <div class="actions">
    <button class="primary">Save</button>
    <a class="button" href="<?= $prompt ? '/p/' . e($prompt['slug']) : '/' ?>">Cancel</a>
  </div>
</form>
<?php if ($prompt): ?>
  <form method="post" action="/p/<?= e($prompt['slug']) ?>/delete" class="danger" data-confirm="Delete &quot;<?= e($prompt['title']) ?>&quot; and all its versions? This cannot be undone.">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button>Delete this prompt</button>
  </form>
<?php endif ?>
