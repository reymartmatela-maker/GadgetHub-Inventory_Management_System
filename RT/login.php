<?php
require_once 'config/auth.php';
auth_start();

if (is_logged_in()) {
    header('Location: index.php'); exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password =      $_POST['password'] ?? '';
    $remember = !empty($_POST['remember_me']);

    if (attempt_login($username, $password, $remember)) {
        header('Location: index.php'); exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — GadgetHub IMS</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-header">
      <div class="login-icon">&#9707;</div>
      <h2>GadgetHub IMS</h2>
      <p>Inventory Management System</p>
    </div>
    <div class="login-body">

      <?php if ($error): ?>
      <div class="error-box">
        <span>&#9888;</span>
        <?= htmlspecialchars($error) ?>
      </div>
      <?php endif; ?>

      <form method="POST" autocomplete="on">
        <div class="form-group">
          <label class="form-label">Username</label>
          <div class="input-wrap">
            <span class="input-icon">&#128100;</span>
            <input type="text" name="username" class="form-input"
                   placeholder="Enter username" required autofocus
                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Password</label>
          <div class="input-wrap">
            <span class="input-icon">&#128274;</span>
            <input type="password" name="password" class="form-input"
                   placeholder="Enter password" required>
          </div>
        </div>

        <div class="check-row">
          <input type="checkbox" name="remember_me" id="rem"
                 <?= !empty($_POST['remember_me']) ? 'checked' : '' ?>>
          <label for="rem">Keep me signed in for <?= REMEMBER_ME_DAYS ?> days</label>
        </div>

        <button type="submit" class="btn-login">&#8594;&nbsp; Sign In</button>
      </form>

      <p class="hint">
        Default credentials &mdash; <code>admin</code> / <code>password</code>
      </p>
    </div>
  </div>
</div>
</body>
</html>
