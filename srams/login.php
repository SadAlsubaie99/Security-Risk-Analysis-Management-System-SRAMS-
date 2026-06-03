<?php
require 'config/auth.php';

$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (login($username, $password)) {
        header("Location: dashboard.php");
        exit;
    } else {
        $error = "Invalid login credentials.";
    }
}
?>
<?php include 'includes/header.php'; ?>
<div class="login-box">
    <h2>Login to SRAMS</h2>
    <form method="POST">
        <input type="text" name="username" placeholder="Username" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Login</button>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    </form>
</div>
<?php include 'includes/footer.php'; ?>