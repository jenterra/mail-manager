<?php
session_start();

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/imap_helpers.php';

if (!empty($_SESSION['email'])) {
    header('Location: rules.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Login failed. Please check your credentials.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Login failed. Please check your credentials.';
    } else {
        $login = discoverAndConnectImap($email, $password);

        if ($login) {
            imap_close($login['connection']);
            $_SESSION['email'] = $email;
            $_SESSION['password'] = $password;
            $_SESSION['imap_host'] = $login['host'];
            $_SESSION['imap_mailbox'] = $login['mailbox'];
            header('Location: rules.php');
            exit;
        }

        clearImapErrors();
        $error = 'Login failed. Please check your credentials.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Rule Engine - Login</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Email Rule Engine</h1>
            <p class="subtitle">Log in with your IMAP email credentials to manage inbox rules.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="post" action="index.php">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                           placeholder="you@example.com" autocomplete="username">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required
                           placeholder="Your email password" autocomplete="current-password">
                </div>

                <button type="submit" class="btn btn-block">Log In</button>
            </form>
        </div>
    </div>
</body>
</html>
