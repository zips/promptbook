<?php use function Promptbook\e; ?>
<form method="post" action="/login" class="login">
  <h1>Sign in</h1>
  <?php if ($error !== ''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif ?>
  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <label>Password <input type="password" name="password" required autofocus autocomplete="current-password"></label>
  <button class="primary">Sign in</button>
</form>
