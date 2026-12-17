<?php use function Promptbook\e; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · promptbook</title>
<link rel="stylesheet" href="/app.css">
<link rel="icon" href="data:,">
</head>
<body>
<header class="top">
  <a class="brand" href="/">promptbook</a>
  <form class="search" action="/" method="get" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search prompts" aria-label="Search prompts">
  </form>
  <nav>
    <a class="button primary" href="/new">New prompt</a>
    <?php if ($signedIn): ?>
      <form method="post" action="/logout"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="link">Sign out</button></form>
    <?php endif ?>
  </nav>
</header>
<main>
<?php if ($flash !== ''): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif ?>
<?= $content ?>
</main>
<script src="/app.js"></script>
</body>
</html>
