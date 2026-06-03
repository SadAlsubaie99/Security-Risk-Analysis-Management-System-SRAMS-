<?php
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf($token) {
    if (!isset($_SESSION['csrf']) || $_SESSION['csrf'] !== $token) {
        die("CSRF Failed");
    }
}

function require_role($roles) {
    if (!in_array($_SESSION['role'], $roles)) {
        die("Access Denied");
    }
}

function audit($pdo, $user_id, $action, $table, $record_id = null) {
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, table_name, record_id) VALUES (?,?,?,?)");
    $stmt->execute([$user_id, $action, $table, $record_id]);
}
?>