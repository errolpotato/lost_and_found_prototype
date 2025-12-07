<?php
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/auth.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user'] = $user;
        header('Location: admin.php');
        exit;
    } else {
        $err = 'Invalid credentials.';
    }
}

// Set theme class from cookie or default to light-mode
$theme_class = $_COOKIE['theme_mode'] ?? 'light-mode';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Admin Login</title>

<link rel="stylesheet" href="../styles/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css " integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<script src="../js/theme-toggle.js" defer></script>
</head>

<body class="<?= htmlspecialchars($theme_class) ?>">
<header class="navbar">
    <div class="header-main-row">
        <h1 class="logo">Lost & Found Central</h1>
        <div class="header-utility">
            <a href="index.php" class="btn-secondary">Back to Listings</a>
            <button id="theme-toggle" class="btn-toggle icon-button" type="button" aria-label="Toggle Dark Mode">
                <i class="fas fa-sun theme-icon"></i>
            </button>
        </div>
    </div>
</header>

<!--  CENTERED LOGIN WRAPPER  -->
<main class="login-center">
  <div class="login-box card">
    <h2>Admin Login</h2>

    <?php if ($err): ?><p class="error-message"><?= htmlspecialchars($err) ?></p><?php endif; ?>

    <form method="post" class="report-form">
      <label>Username
        <input name="username" required>
      </label>
      <label>Password
        <input type="password" name="password" required>
      </label>
      <button type="submit" class="btn-primary">Login</button>
    </form>
  </div>
</main>
</body>
</html>