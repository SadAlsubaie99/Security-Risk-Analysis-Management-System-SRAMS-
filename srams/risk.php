<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
require_role(['admin','analyst']);

global $pdo;

$assets = $pdo->query("SELECT id, name, criticality FROM assets")->fetchAll();
$threats = $pdo->query("SELECT id, name FROM threats")->fetchAll();
$vulns = $pdo->query("SELECT id, description FROM vulnerabilities")->fetchAll();

$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf($_POST['csrf_token']);
    $asset_id = $_POST['asset_id'];
    $threat_id = $_POST['threat_id'];
    $vuln_id = $_POST['vulnerability_id'];
    $likelihood = (int)$_POST['likelihood'];
    $impact = (int)$_POST['impact'];

    $base = $likelihood * $impact;
    $asset_crit = $pdo->query("SELECT criticality FROM assets WHERE id=$asset_id")->fetchColumn();
    $risk_score = round($base * ($asset_crit / 5));

    if ($risk_score >= 20) $priority = "Critical";
    elseif ($risk_score >= 12) $priority = "High";
    elseif ($risk_score >= 6) $priority = "Medium";
    else $priority = "Low";

    $stmt = $pdo->prepare("INSERT INTO risk_assessments(asset_id,threat_id,vulnerability_id,likelihood,impact,risk_score,priority,assessed_by) VALUES (?,?,?,?,?,?,?,?)");
    $stmt->execute([$asset_id, $threat_id, $vuln_id, $likelihood, $impact, $risk_score, $priority, $_SESSION['user']]);
    audit($pdo, $_SESSION['user'], 'create', 'risk_assessments', $pdo->lastInsertId());
    $success = "Risk assessment saved. Score: $risk_score ($priority)";
}
?>
<?php include 'includes/header.php'; ?>
<style>
    /* Additional styles for risk matrix and form */
    .risk-container {
        display: flex;
        flex-wrap: wrap;
        gap: 30px;
        margin-top: 20px;
    }
    .risk-form {
        flex: 2;
        min-width: 280px;
        background: #f9f9ff;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
    }
    .matrix-container {
        flex: 3;
        min-width: 400px;
    }
    .matrix-table {
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        font-size: 0.9rem;
    }
    .matrix-table th, .matrix-table td {
        border: 1px solid #ccc;
        padding: 12px 6px;
        transition: 0.2s;
    }
    .matrix-table th {
        background-color: #2c3e50;
        color: white;
    }
    .risk-cell {
        cursor: default;
        font-weight: bold;
    }
    .risk-cell.Low { background-color: #c8e6c9; }
    .risk-cell.Medium { background-color: #fff9c4; }
    .risk-cell.High { background-color: #ffe0b2; }
    .risk-cell.Critical { background-color: #ffcdd2; }
    .selected-cell {
        box-shadow: 0 0 0 3px #2196f3;
        transform: scale(1.02);
        position: relative;
        z-index: 1;
    }
    .preview-card {
        background: white;
        border-radius: 12px;
        padding: 15px;
        margin-top: 20px;
        text-align: center;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .preview-score {
        font-size: 2rem;
        font-weight: bold;
    }
    .priority-tag {
        display: inline-block;
        padding: 6px 14px;
        border-radius: 30px;
        font-weight: bold;
        margin-top: 10px;
    }
    .priority-Critical { background: #b71c1c; color: white; }
    .priority-High { background: #e65100; color: white; }
    .priority-Medium { background: #f9a825; color: black; }
    .priority-Low { background: #2e7d32; color: white; }
    .slider-group {
        display: flex;
        align-items: center;
        gap: 15px;
        margin: 15px 0;
    }
    .slider-group label {
        width: 90px;
        font-weight: bold;
    }
    input[type=range] {
        flex: 1;
    }
    .value-display {
        width: 40px;
        text-align: center;
        font-weight: bold;
    }
    .form-group {
        margin-bottom: 20px;
    }
    select, input[type=number] {
        width: 100%;
        padding: 8px;
        border-radius: 6px;
        border: 1px solid #ccc;
    }
    button {
        background: linear-gradient(135deg, #4CAF50, #2e7d32);
        color: white;
        padding: 12px 24px;
        border: none;
        border-radius: 40px;
        cursor: pointer;
        font-weight: bold;
        width: 100%;
        margin-top: 10px;
    }
    button:hover {
        background: linear-gradient(135deg, #3e8e41, #1b5e20);
    }
    h3 {
        margin-top: 0;
        border-left: 4px solid #4CAF50;
        padding-left: 12px;
    }
    .note {
        font-size: 0.85rem;
        color: #555;
        margin-top: 10px;
    }
    @media (max-width: 800px) {
        .risk-container { flex-direction: column; }
        .matrix-container { min-width: auto; }
    }
</style>

<h2>📊 Perform Risk Assessment (Weighted by Asset Criticality)</h2>
<?php if($success): ?><p class="success">✅ <?= $success ?></p><?php endif; ?>

<div class="risk-container">
    <!-- Left: Form with live preview -->
    <div class="risk-form">
        <form method="POST" id="riskForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            
            <div class="form-group">
                <label>🏢 Asset:</label>
                <select name="asset_id" id="asset_id" required>
                    <?php foreach($assets as $a): ?>
                    <option value="<?= $a['id'] ?>" data-crit="<?= $a['criticality'] ?>"><?= htmlspecialchars($a['name']) ?> (Crit. <?= $a['criticality'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>⚠️ Threat:</label>
                <select name="threat_id" required>
                    <?php foreach($threats as $t): ?>
                    <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>🔓 Vulnerability:</label>
                <select name="vulnerability_id" required>
                    <?php foreach($vulns as $v): ?>
                    <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['description']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="slider-group">
                <label>📈 Likelihood (1-5):</label>
                <input type="range" id="likelihood" name="likelihood" min="1" max="5" step="1" value="3">
                <span class="value-display" id="likelihoodVal">3</span>
            </div>
            
            <div class="slider-group">
                <label>💥 Impact (1-5):</label>
                <input type="range" id="impact" name="impact" min="1" max="5" step="1" value="3">
                <span class="value-display" id="impactVal">3</span>
            </div>
            
            <button type="submit">💾 Save Risk Assessment</button>
        </form>
        
        <!-- Live Preview Card -->
        <div class="preview-card" id="previewCard">
            <strong>🔍 Live Preview (Weighted Score)</strong><br>
            <span class="preview-score" id="previewScore">-</span>
            <div><span id="previewPriorityTag" class="priority-tag">-</span></div>
            <div class="note">* Weighted = Base Risk × (Asset Criticality / 5)</div>
        </div>
    </div>
    
    <!-- Right: Risk Matrix (Likelihood vs Impact) -->
    <div class="matrix-container">
        <h3>📌 Risk Matrix (Likelihood × Impact)</h3>
        <table class="matrix-table" id="riskMatrix">
            <thead>
                <tr><th>Likelihood ↓ / Impact →</th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th></tr>
            </thead>
            <tbody id="matrixBody">
                <!-- JS will fill 5 rows -->
            </tbody>
        </table>
        <div class="note" style="margin-top:10px;">
            🎨 Colors: <span style="background:#c8e6c9; padding:2px 8px;">Low</span> 
            <span style="background:#fff9c4; padding:2px 8px;">Medium</span>
            <span style="background:#ffe0b2; padding:2px 8px;">High</span>
            <span style="background:#ffcdd2; padding:2px 8px;">Critical</span>
            <br>🔍 <strong>Selected cell</strong> shows your current Likelihood × Impact (before weighting).
        </div>
    </div>
</div>

<script>
    // Build the risk matrix (5x5) based on base risk = L * I
    const matrixBody = document.getElementById('matrixBody');
    const likelihoodSlider = document.getElementById('likelihood');
    const impactSlider = document.getElementById('impact');
    const likelihoodVal = document.getElementById('likelihoodVal');
    const impactVal = document.getElementById('impactVal');
    const previewScoreSpan = document.getElementById('previewScore');
    const previewPriorityTag = document.getElementById('previewPriorityTag');
    const assetSelect = document.getElementById('asset_id');
    
    // Helper: get priority from base risk (L*I) for matrix coloring
    function getPriorityFromBaseRisk(score) {
        if (score >= 20) return 'Critical';
        if (score >= 12) return 'High';
        if (score >= 6) return 'Medium';
        return 'Low';
    }
    
    // Build the matrix table
    function buildMatrix() {
        matrixBody.innerHTML = '';
        for (let l = 1; l <= 5; l++) {
            const row = document.createElement('tr');
            const headerCell = document.createElement('th');
            headerCell.textContent = l;
            row.appendChild(headerCell);
            for (let i = 1; i <= 5; i++) {
                const baseRisk = l * i;
                const priority = getPriorityFromBaseRisk(baseRisk);
                const cell = document.createElement('td');
                cell.textContent = baseRisk;
                cell.classList.add('risk-cell', priority);
                cell.setAttribute('data-l', l);
                cell.setAttribute('data-i', i);
                row.appendChild(cell);
            }
            matrixBody.appendChild(row);
        }
    }
    
    // Highlight the selected cell based on current likelihood/impact
    function highlightCell(l, i) {
        // Remove existing highlight
        document.querySelectorAll('.matrix-table td').forEach(td => {
            td.classList.remove('selected-cell');
        });
        // Find cell with matching l,i
        const cells = document.querySelectorAll('.matrix-table td');
        for (let cell of cells) {
            if (parseInt(cell.getAttribute('data-l')) === l && parseInt(cell.getAttribute('data-i')) === i) {
                cell.classList.add('selected-cell');
                break;
            }
        }
    }
    
    // Update live preview: weighted risk score and priority
    function updatePreview() {
        const likelihood = parseInt(likelihoodSlider.value);
        const impact = parseInt(impactSlider.value);
        likelihoodVal.textContent = likelihood;
        impactVal.textContent = impact;
        
        const base = likelihood * impact;
        const selectedAsset = assetSelect.options[assetSelect.selectedIndex];
        const crit = parseInt(selectedAsset.getAttribute('data-crit')) || 3;
        const weightedScore = Math.round(base * (crit / 5));
        
        let priority = '';
        if (weightedScore >= 20) priority = 'Critical';
        else if (weightedScore >= 12) priority = 'High';
        else if (weightedScore >= 6) priority = 'Medium';
        else priority = 'Low';
        
        previewScoreSpan.textContent = weightedScore + ' (' + base + ' × ' + crit + '/5)';
        previewPriorityTag.textContent = priority;
        previewPriorityTag.className = 'priority-tag priority-' + priority;
        
        // Highlight the cell in matrix (base risk)
        highlightCell(likelihood, impact);
    }
    
    // Event listeners
    likelihoodSlider.addEventListener('input', updatePreview);
    impactSlider.addEventListener('input', updatePreview);
    assetSelect.addEventListener('change', updatePreview);
    
    // Initial build and preview
    buildMatrix();
    updatePreview();
</script>

<?php include 'includes/footer.php'; ?>