<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
global $pdo;

// ---------- KPI QUERIES ----------
$totalAssets = $pdo->query("SELECT COUNT(*) FROM assets")->fetchColumn();
$totalRisks = $pdo->query("SELECT COUNT(*) FROM risk_assessments")->fetchColumn();
$criticalRisks = $pdo->query("SELECT COUNT(*) FROM risk_assessments WHERE risk_score >= 20")->fetchColumn();
$openIncidents = $pdo->query("SELECT COUNT(*) FROM incidents WHERE status = 'open'")->fetchColumn();

// ---------- Risk Priority Distribution ----------
$priorityData = $pdo->query("
    SELECT priority, COUNT(*) as count 
    FROM risk_assessments 
    GROUP BY priority
")->fetchAll(PDO::FETCH_KEY_PAIR);
$priorities = ['Low', 'Medium', 'High', 'Critical'];
$priorityCounts = [];
foreach ($priorities as $p) {
    $priorityCounts[] = $priorityData[$p] ?? 0;
}

// ---------- Risk Trend (last 30 days) ----------
$trendData = $pdo->query("
    SELECT DATE(assessed_date) as day, COUNT(*) as total
    FROM risk_assessments
    WHERE assessed_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DATE(assessed_date)
    ORDER BY day ASC
")->fetchAll();
$trendLabels = [];
$trendValues = [];
foreach ($trendData as $row) {
    $trendLabels[] = $row['day'];
    $trendValues[] = $row['total'];
}

// ---------- Incident Severity Distribution ----------
$incidentSeverity = $pdo->query("
    SELECT severity, COUNT(*) as count
    FROM incidents
    GROUP BY severity
")->fetchAll(PDO::FETCH_KEY_PAIR);
$incidentLabels = array_keys($incidentSeverity);
$incidentValues = array_values($incidentSeverity);

// ---------- Asset Criticality Distribution ----------
$assetCriticality = $pdo->query("
    SELECT criticality, COUNT(*) as count
    FROM assets
    GROUP BY criticality
")->fetchAll(PDO::FETCH_KEY_PAIR);
$assetCritLabels = array_keys($assetCriticality);
$assetCritValues = array_values($assetCriticality);

// ---------- Risk Score Distribution (buckets) ----------
$riskBuckets = $pdo->query("
    SELECT 
        CASE
            WHEN risk_score BETWEEN 0 AND 5 THEN '0-5'
            WHEN risk_score BETWEEN 6 AND 10 THEN '6-10'
            WHEN risk_score BETWEEN 11 AND 15 THEN '11-15'
            WHEN risk_score BETWEEN 16 AND 20 THEN '16-20'
            ELSE '20+'
        END AS bucket,
        COUNT(*) as count
    FROM risk_assessments
    GROUP BY bucket
")->fetchAll(PDO::FETCH_KEY_PAIR);
$riskBucketLabels = array_keys($riskBuckets);
$riskBucketValues = array_values($riskBuckets);

// ---------- Risk Exposure Index (REI) ----------
$riskExposureIndex = $pdo->query("
    SELECT AVG(r.risk_score * a.criticality) as index_score
    FROM risk_assessments r
    JOIN assets a ON a.id = r.asset_id
")->fetchColumn();
if ($riskExposureIndex === false) $riskExposureIndex = 0;

// ---------- Top 5 High-Risk Assets ----------
$topRisks = $pdo->query("
    SELECT a.name AS asset_name, t.name AS threat_name, r.risk_score, r.priority
    FROM risk_assessments r
    JOIN assets a ON a.id = r.asset_id
    JOIN threats t ON t.id = r.threat_id
    ORDER BY r.risk_score DESC
    LIMIT 5
")->fetchAll();

// ---------- Full Risk Register ----------
$riskRegister = $pdo->query("
    SELECT a.name AS asset_name, t.name AS threat_name, v.description AS vuln_desc,
           r.likelihood, r.impact, r.risk_score, r.priority, r.assessed_date
    FROM risk_assessments r
    JOIN assets a ON a.id = r.asset_id
    JOIN threats t ON t.id = r.threat_id
    JOIN vulnerabilities v ON v.id = r.vulnerability_id
    ORDER BY r.risk_score DESC
    LIMIT 15
")->fetchAll();

// ---------- Open Incidents List ----------
$openIncidentsList = $pdo->query("
    SELECT title, severity, status, incident_date
    FROM incidents
    WHERE status = 'open'
    ORDER BY incident_date DESC
    LIMIT 5
")->fetchAll();

// ---------- Audit Snapshot ----------
$auditSnapshot = $pdo->query("
    SELECT u.username, a.action, a.table_name, a.created_at
    FROM audit_logs a
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 5
")->fetchAll();

// ---------- Quick Insights ----------
$highRiskAssets = $pdo->query("
    SELECT a.name, COUNT(r.id) as risk_count, AVG(r.risk_score) as avg_score
    FROM risk_assessments r
    JOIN assets a ON a.id = r.asset_id
    GROUP BY a.id
    ORDER BY avg_score DESC
    LIMIT 3
")->fetchAll();

$topThreats = $pdo->query("
    SELECT t.name, COUNT(r.id) as occurrence
    FROM risk_assessments r
    JOIN threats t ON t.id = r.threat_id
    GROUP BY t.id
    ORDER BY occurrence DESC
    LIMIT 3
")->fetchAll();

$vulnHotspots = $pdo->query("
    SELECT v.description, COUNT(r.id) as usage_count
    FROM risk_assessments r
    JOIN vulnerabilities v ON v.id = r.vulnerability_id
    GROUP BY v.id
    ORDER BY usage_count DESC
    LIMIT 3
")->fetchAll();

$weightedExposure = $pdo->query("
    SELECT AVG(risk_score * (SELECT criticality FROM assets WHERE assets.id = risk_assessments.asset_id)/5) as weighted
    FROM risk_assessments
")->fetchColumn();
if ($weightedExposure === false) $weightedExposure = 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SRAMS v2 - BI Dashboard</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 20px; transition: 0.2s; }
        .card h3 { margin-top: 0; border-left: 4px solid #4CAF50; padding-left: 12px; }
        .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-bottom: 30px; }
        .kpi-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 16px; padding: 20px; text-align: center; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .kpi-card .number { font-size: 2.5rem; font-weight: bold; }
        .kpi-card .label { font-size: 1rem; opacity: 0.9; }
        .chart-container { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 30px; }
        .full-width { grid-column: span 2; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        .insight-box { background: #f9f9ff; border-left: 4px solid #ff9800; padding: 12px; margin-bottom: 15px; }
        @media (max-width: 768px) {
            .kpi-grid { grid-template-columns: 1fr 1fr; }
            .chart-container { grid-template-columns: 1fr; }
            .full-width { grid-column: span 1; }
        }
        .navbar { display: flex; justify-content: space-between; align-items: center; background: #2c3e50; color: white; padding: 10px 20px; border-radius: 8px; margin-bottom: 20px; }
        .navbar a { color: white; text-decoration: none; margin-left: 15px; }
        .navbar a:hover { text-decoration: underline; }
        .user-info { font-weight: bold; }
        
        .action-buttons {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 15px;
            margin: 30px 0 20px;
        }
        .action-btn {
            background: linear-gradient(135deg, #4CAF50, #2e7d32);
            color: white;
            padding: 12px 24px;
            border-radius: 40px;
            text-decoration: none;
            font-weight: bold;
            transition: all 0.3s ease;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
        }
        .action-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
            background: linear-gradient(135deg, #3e8e41, #1b5e20);
        }
        .footer-note {
            text-align: center;
            color: #666;
            margin-top: 20px;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Navbar -->
    <div class="navbar">
        <div><strong>🔐 SRAMS v2</strong> - Security Risk Analysis Management System (BI Edition)</div>
        <div class="user-info">
            Welcome, <?= htmlspecialchars($_SESSION['role'] ?? 'User') ?> 
            (<a href="logout.php" style="color:#ffaa00;">Logout</a>)
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="kpi-grid">
        <div class="kpi-card"><div class="number"><?= $totalAssets ?></div><div class="label">📦 Assets</div></div>
        <div class="kpi-card"><div class="number"><?= $totalRisks ?></div><div class="label">⚠️ Risk Assessments</div></div>
        <div class="kpi-card"><div class="number"><?= $criticalRisks ?></div><div class="label">🔥 Critical Risks</div></div>
        <div class="kpi-card"><div class="number"><?= $openIncidents ?></div><div class="label">📢 Open Incidents</div></div>
    </div>

    <!-- Charts Row -->
    <div class="chart-container">
        <div class="card"><h3>📊 Risk Priority Distribution</h3><canvas id="priorityChart" width="400" height="250"></canvas></div>
        <div class="card"><h3>📈 Risk Trend (Last 30 Days)</h3><canvas id="trendChart" width="400" height="250"></canvas></div>
        <div class="card"><h3>🚨 Incident Severity Distribution</h3><canvas id="incidentChart" width="400" height="250"></canvas></div>
        <div class="card"><h3>🏢 Asset Criticality Breakdown</h3><canvas id="assetCritChart" width="400" height="250"></canvas></div>
        <div class="card full-width"><h3>📉 Risk Score Distribution (BI Histogram)</h3><canvas id="riskDistChart" width="800" height="250"></canvas></div>
    </div>

    <!-- Top 5 High-Risk Assets -->
    <div class="card">
        <h3>🔥 Top High‑Risk Assets</h3>
        <table>
            <thead><tr><th>Asset Name</th><th>Threat</th><th>Risk Score</th><th>Priority</th></tr></thead>
            <tbody>
                <?php if (count($topRisks) > 0): ?>
                    <?php foreach($topRisks as $risk): ?>
                    <tr>
                        <td><?= htmlspecialchars($risk['asset_name']) ?></td>
                        <td><?= htmlspecialchars($risk['threat_name']) ?></td>
                        <td><?= $risk['risk_score'] ?></td>
                        <td><?= $risk['priority'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4">No risk assessments found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Full Risk Register -->
    <div class="card">
        <h3>📋 Recent Risk Register (Highest Score First)</h3>
        <div style="overflow-x: auto;">
            <table>
                <thead><tr><th>Asset</th><th>Threat</th><th>Vulnerability</th><th>L</th><th>I</th><th>Score</th><th>Priority</th><th>Date</th></tr></thead>
                <tbody>
                    <?php if (count($riskRegister) > 0): ?>
                        <?php foreach($riskRegister as $reg): ?>
                        <tr>
                            <td><?= htmlspecialchars($reg['asset_name']) ?></td>
                            <td><?= htmlspecialchars($reg['threat_name']) ?></td>
                            <td><?= htmlspecialchars(substr($reg['vuln_desc'], 0, 50)) ?>...</td>
                            <td><?= $reg['likelihood'] ?></td>
                            <td><?= $reg['impact'] ?></td>
                            <td><?= $reg['risk_score'] ?></td>
                            <td><?= $reg['priority'] ?></td>
                            <td><?= $reg['assessed_date'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8">No data available.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Incident Summary + Audit Snapshot -->
    <div class="dashboard-grid">
        <div class="card">
            <h3>🚨 Open Incidents Summary</h3>
            <?php if (count($openIncidentsList) > 0): ?>
                <table>
                    <thead><tr><th>Title</th><th>Severity</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php foreach($openIncidentsList as $inc): ?>
                        <tr>
                            <td><?= htmlspecialchars($inc['title']) ?></td>
                            <td><?= $inc['severity'] ?></td>
                            <td><?= $inc['incident_date'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No open incidents.</p>
            <?php endif; ?>
        </div>
        <div class="card">
            <h3>📋 Recent Audit Activity</h3>
            <?php if (count($auditSnapshot) > 0): ?>
                <table>
                    <thead><tr><th>User</th><th>Action</th><th>Table</th><th>Time</th></tr></thead>
                    <tbody>
                        <?php foreach($auditSnapshot as $audit): ?>
                        <tr>
                            <td><?= htmlspecialchars($audit['username'] ?? 'system') ?></td>
                            <td><?= htmlspecialchars($audit['action']) ?></td>
                            <td><?= htmlspecialchars($audit['table_name']) ?></td>
                            <td><?= $audit['created_at'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No audit logs yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Risk Intelligence Summary with REI -->
    <div class="card">
        <h3>🧠 Risk Intelligence Summary (BI Layer)</h3>
        <div class="dashboard-grid">
            <div class="insight-box">
                <strong>🎯 High‑Risk Asset Concentration</strong><br>
                <?php foreach($highRiskAssets as $hra): ?>
                • <?= htmlspecialchars($hra['name']) ?> – avg score <?= round($hra['avg_score'],1) ?> (<?= $hra['risk_count'] ?> risks)<br>
                <?php endforeach; ?>
            </div>
            <div class="insight-box">
                <strong>⚡ Threat Frequency Patterns</strong><br>
                <?php foreach($topThreats as $tt): ?>
                • <?= htmlspecialchars($tt['name']) ?> appears <?= $tt['occurrence'] ?> times<br>
                <?php endforeach; ?>
            </div>
            <div class="insight-box">
                <strong>🔓 Vulnerability Hotspots</strong><br>
                <?php foreach($vulnHotspots as $vh): ?>
                • <?= htmlspecialchars(substr($vh['description'],0,35)) ?>... (<?= $vh['usage_count'] ?> uses)<br>
                <?php endforeach; ?>
            </div>
            <div class="insight-box">
                <strong>📊 Criticality‑Weighted Exposure</strong><br>
                Weighted avg risk: <strong><?= round($weightedExposure,2) ?></strong> (scale 1‑25)
            </div>
            <div class="insight-box" style="background:#e8f5e9;">
                <strong>📊 Risk Exposure Index (REI)</strong><br>
                System‑wide weighted exposure score: 
                <strong><?= round($riskExposureIndex, 2) ?></strong><br>
                <small>(AVG(risk_score × asset_criticality)) – higher means greater overall risk</small>
            </div>
        </div>
    </div>

    <!-- BEAUTIFUL FOOTER ACTION BUTTONS -->
    <div class="action-buttons">
        <a href="assets.php" class="action-btn"><i>📦</i> Manage Assets</a>
        <a href="risk.php" class="action-btn"><i>⚠️</i> Assess Risk</a>
        <a href="incidents.php" class="action-btn"><i>🚨</i> Incidents</a>
        <a href="treatment.php" class="action-btn"><i>🩹</i> Treatment Plans</a>
        <a href="audit.php" class="action-btn"><i>📋</i> Full Audit Log</a>
        <a href="export.php" class="action-btn"><i>📤</i> Export CSV</a>
	<a href="risk_report.php" class="action-btn"><i>📊</i> Risk Reports</a>
	<a href="analytics.php" class="action-btn"><i>📊</i> Analytics & Charts</a>
	<a href="final_report.php" class="action-btn"><i>📄</i> Final Report (PDF)</a>
    </div>
    <div class="footer-note">
        SRAMS v2 – Security Risk Analysis Management System | BI‑Enhanced Dashboard
    </div>
</div>

<script>
    // Priority Bar Chart
    new Chart(document.getElementById('priorityChart'), {
        type: 'bar', data: { labels: <?= json_encode($priorities) ?>, datasets: [{ label: 'Number of Risks', data: <?= json_encode($priorityCounts) ?>, backgroundColor: ['#4caf50','#ffc107','#ff9800','#f44336'] }] },
        options: { responsive: true, scales: { y: { beginAtZero: true, stepSize: 1 } } }
    });
    // Risk Trend Line Chart
    new Chart(document.getElementById('trendChart'), {
        type: 'line', data: { labels: <?= json_encode($trendLabels) ?>, datasets: [{ label: 'Risks Assessed', data: <?= json_encode($trendValues) ?>, borderColor: '#4CAF50', backgroundColor: 'rgba(76,175,80,0.1)', fill: true, tension: 0.3 }] },
        options: { responsive: true, scales: { y: { beginAtZero: true } } }
    });
    // Incident Severity Pie Chart
    new Chart(document.getElementById('incidentChart'), {
        type: 'pie', data: { labels: <?= json_encode($incidentLabels) ?>, datasets: [{ data: <?= json_encode($incidentValues) ?>, backgroundColor: ['#4caf50','#ffc107','#ff9800','#f44336'] }] },
        options: { responsive: true }
    });
    // Asset Criticality Doughnut
    new Chart(document.getElementById('assetCritChart'), {
        type: 'doughnut', data: { labels: <?= json_encode($assetCritLabels) ?>, datasets: [{ data: <?= json_encode($assetCritValues) ?>, backgroundColor: ['#2ecc71','#3498db','#f1c40f','#e74c3c','#9b59b6'] }] },
        options: { responsive: true }
    });
    // Risk Score Distribution Histogram
    new Chart(document.getElementById('riskDistChart'), {
        type: 'bar', data: { labels: <?= json_encode($riskBucketLabels) ?>, datasets: [{ label: 'Number of Risks', data: <?= json_encode($riskBucketValues) ?>, backgroundColor: '#8e44ad' }] },
        options: { responsive: true, scales: { y: { beginAtZero: true, stepSize: 1, title: { display: true, text: 'Frequency' } }, x: { title: { display: true, text: 'Risk Score Range' } } } }
    });
</script>
</body>
</html>