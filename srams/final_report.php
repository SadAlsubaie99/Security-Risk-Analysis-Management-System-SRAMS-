<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
global $pdo;

// Fetch all necessary data
$assets = $pdo->query("SELECT * FROM assets ORDER BY criticality DESC")->fetchAll();
$threats = $pdo->query("SELECT * FROM threats")->fetchAll();
$vulns = $pdo->query("SELECT * FROM vulnerabilities")->fetchAll();
$risks = $pdo->query("
    SELECT r.*, a.name as asset_name, t.name as threat_name, v.description as vuln_desc
    FROM risk_assessments r
    JOIN assets a ON r.asset_id = a.id
    JOIN threats t ON r.threat_id = t.id
    JOIN vulnerabilities v ON r.vulnerability_id = v.id
    ORDER BY r.risk_score DESC
")->fetchAll();
$incidents = $pdo->query("SELECT * FROM incidents ORDER BY incident_date DESC")->fetchAll();
$totalAssets = count($assets);
$totalRisks = count($risks);
$criticalRisks = $pdo->query("SELECT COUNT(*) FROM risk_assessments WHERE risk_score >= 20")->fetchColumn();
$openIncidents = $pdo->query("SELECT COUNT(*) FROM incidents WHERE status='open'")->fetchColumn();

// Risk matrix for display
$riskMatrix = [];
for ($l=1; $l<=5; $l++) {
    for ($i=1; $i<=5; $i++) {
        $base = $l * $i;
        $priority = $base >= 20 ? 'Critical' : ($base >= 12 ? 'High' : ($base >= 6 ? 'Medium' : 'Low'));
        $riskMatrix[$l][$i] = ['base'=>$base, 'priority'=>$priority];
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>SRAMS v2 - Final Technical Report</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; margin: 20px; line-height: 1.5; color: #333; }
        h1, h2, h3 { color: #2c3e50; }
        h1 { border-bottom: 2px solid #4CAF50; padding-bottom: 5px; }
        h2 { border-left: 4px solid #4CAF50; padding-left: 12px; margin-top: 30px; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; vertical-align: top; }
        th { background-color: #4CAF50; color: white; }
        .matrix-table td { text-align: center; }
        .crit-low { background-color: #c8e6c9; }
        .crit-medium { background-color: #fff9c4; }
        .crit-high { background-color: #ffe0b2; }
        .crit-critical { background-color: #ffcdd2; }
        .footer { margin-top: 40px; text-align: center; font-size: 12px; color: #777; border-top: 1px solid #ddd; padding-top: 15px; }
        
        /* Button styles (no-print) */
        .no-print {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-bottom: 20px;
        }
        .btn-pdf, .btn-print {
            background: linear-gradient(135deg, #4CAF50, #2e7d32);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 40px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
            transition: 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .btn-pdf:hover, .btn-print:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
        .btn-print {
            background: linear-gradient(135deg, #2196f3, #0b5e9e);
        }
        
        @media print {
            .no-print { display: none; }
            body { margin: 0; padding: 10px; }
            .page-break { page-break-before: always; }
        }
    </style>
</head>
<body>

    <!-- Two buttons: Export as PDF & Print -->
    <div class="no-print">
        <button class="btn-pdf" onclick="window.print();">📄 Export as PDF</button>
        <button class="btn-print" onclick="window.print();">🖨️ Print</button>
    </div>

    <h1>SRAMS v2 – Final Technical Report</h1>
    <p><strong>System:</strong> Security Risk Analysis Management System (University Case Study)<br>
    <strong>Date:</strong> <?= date('F d, Y') ?><br>
    <strong>Prepared by:</strong> SRAMS Development Team</p>

    <!-- 1. Organization Analysis -->
    <h2>1. Organization Analysis</h2>
    <p><strong>Organization:</strong> Metropolitan University – a mid‑size higher education institution with 15,000+ students and 1,700 staff.</p>
    <p><strong>Critical Business Operations:</strong> Student admission, academic records, online learning (LMS), financial transactions, research data storage, campus network.</p>
    <p><strong>Security Objectives:</strong> Confidentiality (student PII), Integrity (grades), Availability (exam platforms), Accountability (audit trails), Compliance (data protection laws).</p>

    <!-- 2. Asset Identification -->
    <h2>2. Asset Inventory</h2>
    <table>
        <thead><tr><th>Name</th><th>Type</th><th>Owner</th><th>Location</th><th>Criticality (1-5)</th></tr></thead>
        <tbody>
            <?php foreach($assets as $a): ?>
            <tr><td><?= htmlspecialchars($a['name']) ?></td><td><?= htmlspecialchars($a['asset_type']) ?></td><td><?= htmlspecialchars($a['owner']) ?></td><td><?= htmlspecialchars($a['location']) ?></td><td><?= $a['criticality'] ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p><strong>Total Assets:</strong> <?= $totalAssets ?></p>

    <!-- 3. Threat & Vulnerability Summary -->
    <h2>3. Threat & Vulnerability Assessment</h2>
    <h3>Identified Threats</h3>
    <ul>
        <?php foreach($threats as $t): ?>
        <li><strong><?= htmlspecialchars($t['name']) ?></strong> – <?= htmlspecialchars($t['category']) ?> (Likelihood: <?= $t['default_likelihood'] ?>/5)</li>
        <?php endforeach; ?>
    </ul>
    <h3>Identified Vulnerabilities</h3>
    <ul>
        <?php foreach($vulns as $v): ?>
        <li><strong><?= htmlspecialchars(substr($v['description'],0,80)) ?></strong> – Exploit difficulty: <?= $v['exploit_difficulty'] ?>/5, Affects: <?= htmlspecialchars($v['asset_type_affected']) ?></li>
        <?php endforeach; ?>
    </ul>

    <!-- 4. Risk Matrix -->
    <h2>4. Risk Matrix (Likelihood × Impact)</h2>
    <table class="matrix-table">
        <thead><tr><th>Likelihood ↓ / Impact →</th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th></tr></thead>
        <tbody>
            <?php for($l=1; $l<=5; $l++): ?>
            <tr><th><?= $l ?></th>
                <?php for($i=1; $i<=5; $i++): 
                    $cell = $riskMatrix[$l][$i];
                    $priorityClass = strtolower($cell['priority']);
                ?>
                <td class="crit-<?= $priorityClass ?>"><?= $cell['base'] ?><br><small><?= $cell['priority'] ?></small></td>
                <?php endfor; ?>
            </tr>
            <?php endfor; ?>
        </tbody>
    </table>
    <p><strong>Risk scoring formula:</strong> Base risk = Likelihood × Impact. Weighted risk score = Base × (Asset Criticality / 5).</p>

    <!-- 5. Risk Register -->
    <h2>5. Risk Register (All Assessments)</h2>
    <table>
        <thead><tr><th>Asset</th><th>Threat</th><th>Vulnerability</th><th>L</th><th>I</th><th>Score</th><th>Priority</th><th>Date</th></tr></thead>
        <tbody>
            <?php foreach($risks as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['asset_name']) ?></td>
                <td><?= htmlspecialchars($r['threat_name']) ?></td>
                <td><?= htmlspecialchars(substr($r['vuln_desc'],0,50)) ?>...</td>
                <td><?= $r['likelihood'] ?></td><td><?= $r['impact'] ?></td>
                <td><?= $r['risk_score'] ?></td><td><?= $r['priority'] ?></td>
                <td><?= date('Y-m-d', strtotime($r['assessed_date'])) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p><strong>Total risks assessed:</strong> <?= $totalRisks ?> | <strong>Critical risks:</strong> <?= $criticalRisks ?></p>

    <!-- 6. Risk Treatment Plan -->
    <h2>6. Risk Treatment Recommendations</h2>
    <table>
        <thead><tr><th>Priority</th><th>Recommended Controls</th><th>Responsible</th></tr></thead>
        <tbody>
            <tr><td>Critical</td><td>Immediate remediation: deploy EDR, air‑gapped backups, isolate affected systems</td><td>CISO / IT Security</td></tr>
            <tr><td>High</td><td>Enforce MFA for all admin accounts, regular vulnerability scanning</td><td>System Administrator</td></tr>
            <tr><td>Medium</td><td>Patch management policy, security awareness training for faculty</td><td>IT Team / HR</td></tr>
            <tr><td>Low</td><td>Accept risk or document exception, annual review</td><td>Asset Owner</td></tr>
        </tbody>
    </table>

    <!-- 7. Incident Log -->
    <h2>7. Incident Log</h2>
    <table>
        <thead><tr><th>Title</th><th>Severity</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
            <?php foreach($incidents as $inc): ?>
            <tr><td><?= htmlspecialchars($inc['title']) ?></td><td><?= $inc['severity'] ?></td><td><?= $inc['status'] ?></td><td><?= $inc['incident_date'] ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p><strong>Open incidents:</strong> <?= $openIncidents ?></p>

    <!-- 8. System Overview -->
    <h2>8. SRAMS v2 System Implementation</h2>
    <p>The SRAMS v2 system was developed using PHP 8, MySQL, Chart.js, and HTML/CSS. It includes:</p>
    <ul>
        <li>Role‑based authentication (admin, analyst, viewer) with CSRF protection</li>
        <li>Asset management module (CRUD, search, filter, criticality badges)</li>
        <li>Risk assessment engine (weighted scoring: L×I×(criticality/5))</li>
        <li>Incident reporting & lifecycle management (open → in progress → resolved → closed)</li>
        <li>Interactive dashboard with KPI cards, 5 charts, top risks, audit snapshot</li>
        <li>Risk reporting module with filters and export to CSV</li>
        <li>Comprehensive audit logging of all user actions</li>
        <li>This final technical report (print‑friendly PDF)</li>
    </ul>
    <p><strong>Deployment:</strong> XAMPP / LAMP on port 8080. Source code available on GitHub.</p>

    <!-- 9. Conclusion -->
    <h2>9. Conclusion</h2>
    <p>The SRAMS v2 successfully meets all project requirements: asset identification, threat/vulnerability analysis, quantitative risk assessment, treatment planning, and a fully functional prototype. The system is ready for deployment in a university environment and can be extended with AI‑based risk prediction.</p>

    <div class="footer">
        SRAMS v2 – Security Risk Analysis Management System | Final Technical Report | <?= date('Y') ?>
    </div>
</body>
</html>