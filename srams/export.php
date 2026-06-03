<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
require_role(['admin','analyst']);

global $pdo;
header("Content-Type: text/csv");
header("Content-Disposition: attachment; filename=risks.csv");

$out = fopen("php://output", "w");
fputcsv($out, ["Risk Score", "Priority", "Asset", "Date"]);

$stmt = $pdo->query("
    SELECT r.risk_score, r.priority, a.name, r.assessed_date
    FROM risk_assessments r
    JOIN assets a ON r.asset_id = a.id
");
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    fputcsv($out, $row);
}
fclose($out);
exit;
?>