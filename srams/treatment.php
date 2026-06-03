<?php
require 'config.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_treatment'])) {
    if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'analyst') die('Unauthorized');
    $stmt = $pdo->prepare("INSERT INTO treatment_plans (risk_assessment_id, control_description, control_type, responsible_person, due_date) VALUES (?,?,?,?,?)");
    $stmt->execute([$_POST['risk_id'], $_POST['control_description'], $_POST['control_type'], $_POST['responsible_person'], $_POST['due_date']]);
    header('Location: treatment.php');
    exit;
}
$treatments = $pdo->query("
    SELECT t.*, a.name as asset_name, r.risk_score 
    FROM treatment_plans t
    JOIN risk_assessments r ON t.risk_assessment_id = r.id
    JOIN assets a ON r.asset_id = a.id
    ORDER BY t.due_date
")->fetchAll();

$risk_id = isset($_GET['risk_id']) ? (int)$_GET['risk_id'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>SRAMS - Treatment Plans</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">🔒 SRAMS - Treatment Plans</span>
        <div class="d-flex">
            <span class="text-white me-3"><?= $_SESSION['username'] ?></span>
            <a href="dashboard.php" class="btn btn-outline-secondary btn-sm me-2">Dashboard</a>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
    </div>
</nav>
<div class="container mt-4">
    <div class="card mb-4">
        <div class="card-header">Add Treatment Plan</div>
        <div class="card-body">
            <form method="post">
                <input type="hidden" name="risk_id" value="<?= $risk_id ?>">
                <div class="mb-2"><label>Risk Assessment ID</label><input type="number" name="risk_id" class="form-control" value="<?= $risk_id ?>" required></div>
                <div class="mb-2"><label>Control Description</label><textarea name="control_description" class="form-control" required></textarea></div>
                <div class="mb-2"><label>Control Type</label><select name="control_type" class="form-select"><option>preventive</option><option>detective</option><option>corrective</option><option>compensating</option></select></div>
                <div class="mb-2"><label>Responsible Person</label><input type="text" name="responsible_person" class="form-control"></div>
                <div class="mb-2"><label>Due Date</label><input type="date" name="due_date" class="form-control"></div>
                <button type="submit" name="add_treatment" class="btn btn-primary">Create Plan</button>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-header">Existing Treatment Plans</div>
        <div class="card-body">
            <table class="table">
                <thead><tr><th>Asset</th><th>Risk Score</th><th>Control</th><th>Type</th><th>Responsible</th><th>Due Date</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach($treatments as $t): ?>
                <tr><td><?= htmlspecialchars($t['asset_name']) ?></td><td><?= $t['risk_score'] ?></td><td><?= htmlspecialchars($t['control_description']) ?></td><td><?= $t['control_type'] ?></td><td><?= htmlspecialchars($t['responsible_person']) ?></td><td><?= $t['due_date'] ?></td><td><?= $t['status'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>