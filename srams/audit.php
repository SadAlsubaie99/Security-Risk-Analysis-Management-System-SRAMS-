<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
require_role(['admin']);

global $pdo;
$logs = $pdo->query("
    SELECT a.*, u.username
    FROM audit_logs a
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
")->fetchAll();
?>
<?php include 'includes/header.php'; ?>
<h2>System Audit Trail</h2>
<table border="1">
    <tr><th>User</th><th>Action</th><th>Table</th><th>Record ID</th><th>Timestamp</th></tr>
    <?php foreach($logs as $log): ?>
    <tr>
        <td><?= htmlspecialchars($log['username']) ?></td>
        <td><?= htmlspecialchars($log['action']) ?></td>
        <td><?= htmlspecialchars($log['table_name']) ?></td>
        <td><?= $log['record_id'] ?></td>
        <td><?= $log['created_at'] ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php include 'includes/footer.php'; ?>