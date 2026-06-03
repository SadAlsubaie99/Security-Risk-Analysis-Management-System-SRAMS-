<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
global $pdo;

// Fetch all data for charts
$priorityData = $pdo->query("SELECT priority, COUNT(*) as count FROM risk_assessments GROUP BY priority")->fetchAll(PDO::FETCH_KEY_PAIR);
$priorities = ['Low','Medium','High','Critical'];
$priorityCounts = array_map(function($p) use ($priorityData) { return $priorityData[$p] ?? 0; }, $priorities);

$trend = $pdo->query("SELECT DATE(assessed_date) as day, COUNT(*) as total FROM risk_assessments WHERE assessed_date >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(assessed_date) ORDER BY day ASC")->fetchAll();
$trendLabels = array_column($trend, 'day');
$trendValues = array_column($trend, 'total');

$incidentSeverity = $pdo->query("SELECT severity, COUNT(*) as count FROM incidents GROUP BY severity")->fetchAll(PDO::FETCH_KEY_PAIR);
$severityLabels = array_keys($incidentSeverity);
$severityValues = array_values($incidentSeverity);

$assetCrit = $pdo->query("SELECT criticality, COUNT(*) as count FROM assets GROUP BY criticality")->fetchAll(PDO::FETCH_KEY_PAIR);
$critLabels = array_keys($assetCrit);
$critValues = array_values($assetCrit);

$riskBuckets = $pdo->query("
    SELECT 
        CASE
            WHEN risk_score BETWEEN 0 AND 5 THEN '0-5'
            WHEN risk_score BETWEEN 6 AND 10 THEN '6-10'
            WHEN risk_score BETWEEN 11 AND 15 THEN '11-15'
            WHEN risk_score BETWEEN 16 AND 20 THEN '16-20'
            ELSE '20+'
        END AS bucket, COUNT(*) as count
    FROM risk_assessments GROUP BY bucket
")->fetchAll(PDO::FETCH_KEY_PAIR);
$bucketLabels = array_keys($riskBuckets);
$bucketValues = array_values($riskBuckets);

$topAssets = $pdo->query("
    SELECT a.name, COUNT(r.id) as risk_count, AVG(r.risk_score) as avg_score
    FROM risk_assessments r JOIN assets a ON r.asset_id = a.id
    GROUP BY a.id ORDER BY avg_score DESC LIMIT 5
")->fetchAll();
?>
<?php include 'includes/header.php'; ?>
<style>
    .chart-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
        gap: 25px;
        margin-bottom: 30px;
    }
    .chart-card {
        background: white;
        border-radius: 16px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        padding: 20px;
        transition: 0.2s;
    }
    .chart-card h3 {
        margin-top: 0;
        border-left: 4px solid #4CAF50;
        padding-left: 12px;
    }
    canvas { max-height: 300px; width: 100%; }
    .full-width { grid-column: 1 / -1; }
    .btn-print {
        background: #2196f3;
        color: white;
        padding: 12px 24px;
        border: none;
        border-radius: 40px;
        cursor: pointer;
        font-weight: bold;
        margin-bottom: 20px;
    }
    @media print {
        .no-print { display: none; }
        body { background: white; }
        .chart-card { break-inside: avoid; box-shadow: none; border: 1px solid #ccc; }
    }
</style>
<div class="container">
    <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2>📊 Advanced Analytics & Charts</h2>
        <button class="btn-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
    </div>
    <p class="no-print">Comprehensive visualisation of risks, incidents, assets, and trends.</p>

    <div class="chart-grid">
        <div class="chart-card"><h3>Risk Priority Distribution</h3><canvas id="priorityChart"></canvas></div>
        <div class="chart-card"><h3>Risk Trend (Last 30 Days)</h3><canvas id="trendChart"></canvas></div>
        <div class="chart-card"><h3>Incident Severity</h3><canvas id="incidentChart"></canvas></div>
        <div class="chart-card"><h3>Asset Criticality</h3><canvas id="assetChart"></canvas></div>
        <div class="chart-card full-width"><h3>Risk Score Distribution (Histogram)</h3><canvas id="riskDistChart"></canvas></div>
    </div>

    <div class="chart-card">
        <h3>Top 5 High‑Risk Assets (by avg. risk score)</h3>
        <table class="table" style="width:100%">
            <thead><tr><th>Asset</th><th>Risk Count</th><th>Average Score</th></tr></thead>
            <tbody>
                <?php foreach($topAssets as $ta): ?>
                <tr><td><?= htmlspecialchars($ta['name']) ?></td><td><?= $ta['risk_count'] ?></td><td><?= round($ta['avg_score'],1) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    new Chart(document.getElementById('priorityChart'), {
        type: 'bar', data: { labels: <?= json_encode($priorities) ?>, datasets: [{ label: 'Risks', data: <?= json_encode($priorityCounts) ?>, backgroundColor: ['#4caf50','#ffc107','#ff9800','#f44336'] }] },
        options: { responsive: true, maintainAspectRatio: true }
    });
    new Chart(document.getElementById('trendChart'), {
        type: 'line', data: { labels: <?= json_encode($trendLabels) ?>, datasets: [{ label: 'Risks per day', data: <?= json_encode($trendValues) ?>, borderColor: '#4CAF50', fill: false }] },
        options: { responsive: true }
    });
    new Chart(document.getElementById('incidentChart'), {
        type: 'pie', data: { labels: <?= json_encode($severityLabels) ?>, datasets: [{ data: <?= json_encode($severityValues) ?>, backgroundColor: ['#2e7d32','#f9a825','#e65100','#b71c1c'] }] },
        options: { responsive: true }
    });
    new Chart(document.getElementById('assetChart'), {
        type: 'doughnut', data: { labels: <?= json_encode($critLabels) ?>, datasets: [{ data: <?= json_encode($critValues) ?>, backgroundColor: ['#2ecc71','#3498db','#f1c40f','#e74c3c','#9b59b6'] }] },
        options: { responsive: true }
    });
    new Chart(document.getElementById('riskDistChart'), {
        type: 'bar', data: { labels: <?= json_encode($bucketLabels) ?>, datasets: [{ label: 'Number of Risks', data: <?= json_encode($bucketValues) ?>, backgroundColor: '#8e44ad' }] },
        options: { responsive: true, scales: { y: { beginAtZero: true } } }
    });
</script>
<?php include 'includes/footer.php'; ?>