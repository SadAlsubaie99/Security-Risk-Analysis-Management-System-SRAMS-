<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
require_role(['admin', 'analyst']);  // only admin/analyst can view reports
global $pdo;

// ---------- Filters ----------
$filter_priority = $_GET['priority'] ?? '';
$filter_asset = $_GET['asset_id'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';

// Build WHERE clause
$where = [];
$params = [];
if (!empty($filter_priority)) {
    $where[] = "r.priority = ?";
    $params[] = $filter_priority;
}
if (!empty($filter_asset)) {
    $where[] = "r.asset_id = ?";
    $params[] = $filter_asset;
}
if (!empty($filter_date_from)) {
    $where[] = "DATE(r.assessed_date) >= ?";
    $params[] = $filter_date_from;
}
if (!empty($filter_date_to)) {
    $where[] = "DATE(r.assessed_date) <= ?";
    $params[] = $filter_date_to;
}
$where_sql = count($where) ? "WHERE " . implode(" AND ", $where) : "";

// ---------- Data for the risk register table ----------
$sql = "
    SELECT 
        a.name AS asset_name,
        t.name AS threat_name,
        v.description AS vuln_desc,
        r.likelihood,
        r.impact,
        r.risk_score,
        r.priority,
        r.assessed_date,
        u.username AS assessed_by
    FROM risk_assessments r
    JOIN assets a ON r.asset_id = a.id
    JOIN threats t ON r.threat_id = t.id
    JOIN vulnerabilities v ON r.vulnerability_id = v.id
    LEFT JOIN users u ON r.assessed_by = u.id
    $where_sql
    ORDER BY r.assessed_date DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$risks = $stmt->fetchAll();

// ---------- KPI Queries (with same filters) ----------
$kpi_sql = "SELECT COUNT(*) as total, AVG(risk_score) as avg_score, SUM(risk_score >= 20) as critical_count FROM risk_assessments r $where_sql";
$kpi_stmt = $pdo->prepare($kpi_sql);
$kpi_stmt->execute($params);
$kpi = $kpi_stmt->fetch(PDO::FETCH_ASSOC);

// ---------- Chart: Priority Distribution (pie) ----------
$priority_sql = "SELECT priority, COUNT(*) as count FROM risk_assessments r $where_sql GROUP BY priority";
$priority_stmt = $pdo->prepare($priority_sql);
$priority_stmt->execute($params);
$priorityData = $priority_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$priorityLabels = array_keys($priorityData);
$priorityValues = array_values($priorityData);

// ---------- Chart: Risk Score Distribution (histogram) ----------
$buckets = ['0-5','6-10','11-15','16-20','20+'];
$bucketCounts = [0,0,0,0,0];
$bucket_sql = "SELECT risk_score FROM risk_assessments r $where_sql";
$bucket_stmt = $pdo->prepare($bucket_sql);
$bucket_stmt->execute($params);
while($row = $bucket_stmt->fetch(PDO::FETCH_ASSOC)) {
    $score = $row['risk_score'];
    if ($score <= 5) $bucketCounts[0]++;
    elseif ($score <= 10) $bucketCounts[1]++;
    elseif ($score <= 15) $bucketCounts[2]++;
    elseif ($score <= 20) $bucketCounts[3]++;
    else $bucketCounts[4]++;
}

// ---------- Chart: Risk Trend (last 30 days) ----------
$trend_sql = "
    SELECT DATE(assessed_date) as day, COUNT(*) as total
    FROM risk_assessments r
    $where_sql
    GROUP BY DATE(assessed_date)
    ORDER BY day DESC
    LIMIT 30
";
$trend_stmt = $pdo->prepare($trend_sql);
$trend_stmt->execute($params);
$trend = $trend_stmt->fetchAll();
$trendLabels = array_reverse(array_column($trend, 'day'));
$trendValues = array_reverse(array_column($trend, 'total'));

// ---------- Assets for filter dropdown ----------
$assets = $pdo->query("SELECT id, name FROM assets ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Risk Reporting Module - SRAMS v2</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        .filter-form {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 12px;
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
            margin-bottom: 30px;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .filter-group label {
            font-weight: bold;
            font-size: 0.85rem;
        }
        .filter-group select, .filter-group input {
            padding: 8px;
            border-radius: 6px;
            border: 1px solid #ccc;
        }
        .btn {
            background: #4CAF50;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
        }
        .btn-danger {
            background: #f44336;
        }
        .kpi-row {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }
        .kpi-card {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            border-radius: 16px;
            flex: 1;
            min-width: 150px;
            text-align: center;
        }
        .kpi-card .number {
            font-size: 2rem;
            font-weight: bold;
        }
        .charts-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            padding: 20px;
        }
        .risk-table {
            overflow-x: auto;
        }
        .risk-table table {
            width: 100%;
            border-collapse: collapse;
        }
        .risk-table th, .risk-table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        .risk-table th {
            background-color: #4CAF50;
            color: white;
        }
        .export-buttons {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-bottom: 15px;
        }
        @media print {
            .no-print { display: none; }
            body { background: white; }
            .container { max-width: 100%; }
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Header & Navigation -->
    <div class="navbar no-print">
        <div><strong>📊 Risk Reporting Module</strong> - SRAMS v2</div>
        <div><a href="dashboard.php">Back to Dashboard</a> | <a href="logout.php">Logout</a></div>
    </div>

    <h2>📈 Risk Reporting & Analytics</h2>

    <!-- Filter Form -->
    <form method="GET" class="filter-form no-print">
        <div class="filter-group">
            <label>Priority</label>
            <select name="priority">
                <option value="">All</option>
                <option value="Low" <?= $filter_priority == 'Low' ? 'selected' : '' ?>>Low</option>
                <option value="Medium" <?= $filter_priority == 'Medium' ? 'selected' : '' ?>>Medium</option>
                <option value="High" <?= $filter_priority == 'High' ? 'selected' : '' ?>>High</option>
                <option value="Critical" <?= $filter_priority == 'Critical' ? 'selected' : '' ?>>Critical</option>
            </select>
        </div>
        <div class="filter-group">
            <label>Asset</label>
            <select name="asset_id">
                <option value="">All</option>
                <?php foreach($assets as $a): ?>
                <option value="<?= $a['id'] ?>" <?= $filter_asset == $a['id'] ? 'selected' : '' ?>><?= htmlspecialchars($a['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label>Date from</label>
            <input type="date" name="date_from" value="<?= $filter_date_from ?>">
        </div>
        <div class="filter-group">
            <label>Date to</label>
            <input type="date" name="date_to" value="<?= $filter_date_to ?>">
        </div>
        <div class="filter-group">
            <button type="submit" class="btn">Apply Filters</button>
            <a href="risk_report.php" class="btn btn-danger" style="background:#ccc; color:black; text-decoration:none; text-align:center; padding:8px 16px;">Reset</a>
        </div>
    </form>

    <!-- KPI Cards -->
    <div class="kpi-row">
        <div class="kpi-card"><div class="number"><?= $kpi['total'] ?? 0 ?></div><div>Total Risks</div></div>
        <div class="kpi-card"><div class="number"><?= round($kpi['avg_score'] ?? 0, 1) ?></div><div>Avg Risk Score</div></div>
        <div class="kpi-card"><div class="number"><?= $kpi['critical_count'] ?? 0 ?></div><div>Critical Risks</div></div>
    </div>

    <!-- Charts Section -->
    <div class="charts-row">
        <div class="card">
            <h3>Risk Priority Distribution</h3>
            <canvas id="priorityChart" width="400" height="250"></canvas>
        </div>
        <div class="card">
            <h3>Risk Score Distribution (Histogram)</h3>
            <canvas id="scoreHistogram" width="400" height="250"></canvas>
        </div>
        <div class="card">
            <h3>Risk Trend (Recent 30 days)</h3>
            <canvas id="trendChart" width="400" height="250"></canvas>
        </div>
    </div>

    <!-- Risk Register Table with Export -->
    <div class="card">
        <div class="export-buttons no-print">
            <button onclick="exportToCSV()" class="btn">📥 Export to CSV</button>
            <button onclick="window.print()" class="btn">🖨️ Print / PDF</button>
        </div>
        <h3>Risk Register (Filtered)</h3>
        <div class="risk-table" id="riskTable">
            <table>
                <thead>
                    <tr>
                        <th>Asset</th><th>Threat</th><th>Vulnerability</th><th>L</th><th>I</th>
                        <th>Risk Score</th><th>Priority</th><th>Date</th><th>Assessed By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($risks) > 0): ?>
                        <?php foreach($risks as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['asset_name']) ?></td>
                            <td><?= htmlspecialchars($r['threat_name']) ?></td>
                            <td><?= htmlspecialchars(substr($r['vuln_desc'], 0, 60)) ?>...</td>
                            <td><?= $r['likelihood'] ?></td>
                            <td><?= $r['impact'] ?></td>
                            <td><?= $r['risk_score'] ?></td>
                            <td><span class="priority-tag" style="background:<?= $r['priority']=='Critical'?'#b71c1c':($r['priority']=='High'?'#e65100':($r['priority']=='Medium'?'#f9a825':'#2e7d32')) ?>; color:white; padding:2px 8px; border-radius:20px;"><?= $r['priority'] ?></span></td>
                            <td><?= date('Y-m-d', strtotime($r['assessed_date'])) ?></td>
                            <td><?= htmlspecialchars($r['assessed_by'] ?? 'system') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9">No risk assessments match the filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // Priority Pie Chart
    new Chart(document.getElementById('priorityChart'), {
        type: 'pie',
        data: {
            labels: <?= json_encode($priorityLabels) ?>,
            datasets: [{ data: <?= json_encode($priorityValues) ?>, backgroundColor: ['#4caf50','#ffc107','#ff9800','#f44336'] }]
        }
    });

    // Risk Score Histogram
    new Chart(document.getElementById('scoreHistogram'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($buckets) ?>,
            datasets: [{ label: 'Number of Risks', data: <?= json_encode($bucketCounts) ?>, backgroundColor: '#8e44ad' }]
        },
        options: { scales: { y: { beginAtZero: true, stepSize: 1 } } }
    });

    // Trend Line
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($trendLabels) ?>,
            datasets: [{ label: 'Risks per Day', data: <?= json_encode($trendValues) ?>, borderColor: '#4CAF50', fill: false }]
        }
    });

    // Export to CSV function
    function exportToCSV() {
        let csv = [];
        let rows = document.querySelectorAll('#riskTable table tr');
        for (let row of rows) {
            let cols = row.querySelectorAll('th, td');
            let rowData = [];
            for (let col of cols) {
                // skip HTML tags inside priority span
                let text = col.innerText.trim();
                rowData.push('"' + text.replace(/"/g, '""') + '"');
            }
            csv.push(rowData.join(','));
        }
        let blob = new Blob([csv.join('\n')], { type: 'text/csv' });
        let link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'risk_report.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    }
</script>
</body>
</html>