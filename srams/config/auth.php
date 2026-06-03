<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

function isLoggedIn() {
    return isset($_SESSION['user']);
}

function login($username, $password) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        audit($pdo, $user['id'], 'login', 'users', $user['id']);
        return true;
    }
    return false;
}

function logout() {
    session_destroy();
}
?>