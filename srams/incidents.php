<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
global $pdo;

// Permission: viewers can view incidents but not modify
$canManage = in_array($_SESSION['role'], ['admin', 'analyst']);

// ---------- Handle POST actions (Add, Edit, Delete, Change Status) ----------
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    check_csrf($_POST['csrf_token']);
    
    // ADD new incident
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $severity = $_POST['severity'];
        $status = 'open';
        
        if (empty($title)) {
            $error = "Incident title is required.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO incidents (title, description, severity, status, reported_by) VALUES (?,?,?,?,?)");
            $stmt->execute([$title, $description, $severity, $status, $_SESSION['user']]);
            $newId = $pdo->lastInsertId();
            audit($pdo, $_SESSION['user'], 'create', 'incidents', $newId);
            $message = "Incident reported successfully.";
        }
    }
    
    // EDIT incident (title, description, severity)
    elseif (isset($_POST['action']) && $_POST['action'] === 'edit') {
        $id = (int)$_POST['id'];
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $severity = $_POST['severity'];
        
        $stmt = $pdo->prepare("UPDATE incidents SET title=?, description=?, severity=? WHERE id=?");
        $stmt->execute([$title, $description, $severity, $id]);
        audit($pdo, $_SESSION['user'], 'update', 'incidents', $id);
        $message = "Incident updated.";
    }
    
    // CHANGE STATUS (open/in progress/resolved/closed)
    elseif (isset($_POST['action']) && $_POST['action'] === 'change_status') {
        $id = (int)$_POST['id'];
        $status = $_POST['status'];
        $stmt = $pdo->prepare("UPDATE incidents SET status=? WHERE id=?");
        $stmt->execute([$status, $id]);
        audit($pdo, $_SESSION['user'], 'status_change', 'incidents', $id);
        $message = "Status changed to $status.";
    }
    
    // DELETE incident
    elseif (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM incidents WHERE id=?");
        $stmt->execute([$id]);
        audit($pdo, $_SESSION['user'], 'delete', 'incidents', $id);
        $message = "Incident deleted.";
    }
}

// ---------- Search / Filter ----------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$severity_filter = isset($_GET['severity']) ? $_GET['severity'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

$sql = "SELECT * FROM incidents WHERE 1=1";
$params = [];
if (!empty($search)) {
    $sql .= " AND (title LIKE ? OR description LIKE ?)";
    $like = "%$search%";
    $params[] = $like; $params[] = $like;
}
if (!empty($severity_filter)) {
    $sql .= " AND severity = ?";
    $params[] = $severity_filter;
}
if (!empty($status_filter)) {
    $sql .= " AND status = ?";
    $params[] = $status_filter;
}
if (!empty($date_from)) {
    $sql .= " AND DATE(incident_date) >= ?";
    $params[] = $date_from;
}
if (!empty($date_to)) {
    $sql .= " AND DATE(incident_date) <= ?";
    $params[] = $date_to;
}
$sql .= " ORDER BY incident_date DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$incidents = $stmt->fetchAll();

// ---------- KPI and Chart Data ----------
$totalIncidents = $pdo->query("SELECT COUNT(*) FROM incidents")->fetchColumn();
$openIncidents = $pdo->query("SELECT COUNT(*) FROM incidents WHERE status = 'open'")->fetchColumn();
$criticalIncidents = $pdo->query("SELECT COUNT(*) FROM incidents WHERE severity = 'critical'")->fetchColumn();

// Severity distribution for chart
$severityDist = $pdo->query("SELECT severity, COUNT(*) as cnt FROM incidents GROUP BY severity")->fetchAll(PDO::FETCH_KEY_PAIR);
$severityLabels = array_keys($severityDist);
$severityCounts = array_values($severityDist);

// For edit modal: fetch incident if requested via AJAX (will use get_incident.php)
?>
<?php include 'includes/header.php'; ?>
<style>
    .action-buttons { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }
    .btn { background: #4CAF50; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-block; }
    .btn-danger { background: #f44336; }
    .btn-warning { background: #ff9800; }
    .btn-info { background: #2196f3; }
    .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
    .filter-bar { background: #f5f5f5; padding: 15px; border-radius: 12px; margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end; }
    .filter-group { display: flex; flex-direction: column; gap: 5px; }
    .filter-group label { font-weight: bold; font-size: 0.85rem; }
    .severity-badge { display: inline-block; padding: 4px 10px; border-radius: 30px; font-weight: bold; font-size: 0.8rem; }
    .severity-critical { background: #b71c1c; color: white; }
    .severity-high { background: #e65100; color: white; }
    .severity-medium { background: #f9a825; color: black; }
    .severity-low { background: #2e7d32; color: white; }
    .status-badge { display: inline-block; padding: 4px 10px; border-radius: 30px; font-weight: bold; font-size: 0.8rem; background: #9e9e9e; color: white; }
    .status-open { background: #f44336; }
    .status-in_progress { background: #ff9800; }
    .status-resolved { background: #4caf50; }
    .status-closed { background: #607d8b; }
    .kpi-row { display: flex; gap: 20px; margin-bottom: 30px; flex-wrap: wrap; }
    .kpi-card { background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 20px; border-radius: 16px; flex: 1; min-width: 150px; text-align: center; }
    .kpi-card .number { font-size: 2rem; font-weight: bold; }
    .charts-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px; }
    .card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 20px; }
    .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
    .modal-content { background: white; padding: 25px; border-radius: 16px; width: 90%; max-width: 500px; max-height: 90%; overflow: auto; }
    .close { float: right; cursor: pointer; font-size: 1.5rem; }
    .table-actions form { display: inline; }
    @media (max-width: 700px) { .filter-bar { flex-direction: column; align-items: stretch; } }
</style>

<h2>🚨 Incident Reporting Module</h2>

<?php if ($message): ?>
    <div class="success" style="background:#d4edda; color:#155724; padding:10px; border-radius:8px; margin-bottom:15px;"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error" style="background:#f8d7da; color:#721c24; padding:10px; border-radius:8px; margin-bottom:15px;"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="action-buttons">
    <?php if ($canManage): ?>
        <button class="btn" onclick="openAddModal()">➕ Report New Incident</button>
    <?php endif; ?>
    <a href="dashboard.php" class="btn btn-info">← Back to Dashboard</a>
</div>

<!-- KPI Cards -->
<div class="kpi-row">
    <div class="kpi-card"><div class="number"><?= $totalIncidents ?></div><div>Total Incidents</div></div>
    <div class="kpi-card"><div class="number"><?= $openIncidents ?></div><div>Open Incidents</div></div>
    <div class="kpi-card"><div class="number"><?= $criticalIncidents ?></div><div>Critical Severity</div></div>
</div>

<!-- Charts Row (optional) -->
<div class="charts-row">
    <div class="card">
        <h3>Incident Severity Distribution</h3>
        <canvas id="severityChart" width="400" height="250"></canvas>
    </div>
</div>

<!-- Filter/Search Bar -->
<div class="filter-bar">
    <form method="GET" style="display: contents;">
        <div class="filter-group">
            <label>🔍 Search (title/desc)</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="...">
        </div>
        <div class="filter-group">
            <label>Severity</label>
            <select name="severity">
                <option value="">All</option>
                <option value="low" <?= $severity_filter == 'low' ? 'selected' : '' ?>>Low</option>
                <option value="medium" <?= $severity_filter == 'medium' ? 'selected' : '' ?>>Medium</option>
                <option value="high" <?= $severity_filter == 'high' ? 'selected' : '' ?>>High</option>
                <option value="critical" <?= $severity_filter == 'critical' ? 'selected' : '' ?>>Critical</option>
            </select>
        </div>
        <div class="filter-group">
            <label>Status</label>
            <select name="status">
                <option value="">All</option>
                <option value="open" <?= $status_filter == 'open' ? 'selected' : '' ?>>Open</option>
                <option value="in_progress" <?= $status_filter == 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                <option value="resolved" <?= $status_filter == 'resolved' ? 'selected' : '' ?>>Resolved</option>
                <option value="closed" <?= $status_filter == 'closed' ? 'selected' : '' ?>>Closed</option>
            </select>
        </div>
        <div class="filter-group">
            <label>Date from</label>
            <input type="date" name="date_from" value="<?= $date_from ?>">
        </div>
        <div class="filter-group">
            <label>Date to</label>
            <input type="date" name="date_to" value="<?= $date_to ?>">
        </div>
        <div class="filter-group">
            <button type="submit" class="btn">Apply Filters</button>
            <a href="incidents.php" class="btn" style="background:#ccc; color:black;">Reset</a>
        </div>
    </form>
</div>

<!-- Incidents Table -->
<div style="overflow-x: auto;">
    <table>
        <thead>
            <tr>
                <th>ID</th><th>Title</th><th>Severity</th><th>Status</th><th>Date</th><th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($incidents) > 0): ?>
                <?php foreach ($incidents as $inc): ?>
                <tr>
                    <td><?= $inc['id'] ?></td>
                    <td><?= htmlspecialchars($inc['title']) ?></td>
                    <td><span class="severity-badge severity-<?= $inc['severity'] ?>"><?= ucfirst($inc['severity']) ?></span></td>
                    <td><span class="status-badge status-<?= str_replace(' ', '_', $inc['status']) ?>"><?= ucfirst(str_replace('_', ' ', $inc['status'])) ?></span></td>
                    <td><?= date('Y-m-d H:i', strtotime($inc['incident_date'])) ?></td>
                    <td class="table-actions">
                        <?php if ($canManage): ?>
                            <button class="btn btn-info btn-sm" onclick="viewIncident(<?= $inc['id'] ?>)">👁️ View</button>
                            <button class="btn btn-warning btn-sm" onclick="openEditModal(<?= $inc['id'] ?>)">✏️ Edit</button>
                            <form method="POST" onsubmit="return confirm('Change status?')" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="change_status">
                                <input type="hidden" name="id" value="<?= $inc['id'] ?>">
                                <select name="status" onchange="this.form.submit()" style="padding:4px;">
                                    <option value="open" <?= $inc['status']=='open' ? 'selected' : '' ?>>Open</option>
                                    <option value="in_progress" <?= $inc['status']=='in_progress' ? 'selected' : '' ?>>In Progress</option>
                                    <option value="resolved" <?= $inc['status']=='resolved' ? 'selected' : '' ?>>Resolved</option>
                                    <option value="closed" <?= $inc['status']=='closed' ? 'selected' : '' ?>>Closed</option>
                                </select>
                            </form>
                            <form method="POST" onsubmit="return confirm('Delete this incident?')" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $inc['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                            </form>
                        <?php else: ?>
                            <button class="btn btn-info btn-sm" onclick="viewIncident(<?= $inc['id'] ?>)">👁️ View</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6">No incidents found. Report a new incident.<?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Modal for Add / Edit Incident -->
<div id="incidentModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3 id="modalTitle">Report Incident</h3>
        <form method="POST" id="incidentForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="incidentId" value="">
            
            <div class="form-group">
                <label>Title *</label>
                <input type="text" name="title" id="incidentTitle" required>
            </div>
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" id="incidentDesc" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label>Severity</label>
                <select name="severity" id="incidentSeverity" required>
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                </select>
            </div>
            <button type="submit" class="btn">Save Incident</button>
        </form>
    </div>
</div>

<!-- Modal for View Incident (read-only) -->
<div id="viewModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeViewModal()">&times;</span>
        <h3>Incident Details</h3>
        <div id="viewContent"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // Severity pie chart
    new Chart(document.getElementById('severityChart'), {
        type: 'pie',
        data: {
            labels: <?= json_encode($severityLabels) ?>,
            datasets: [{ data: <?= json_encode($severityCounts) ?>, backgroundColor: ['#2e7d32','#f9a825','#e65100','#b71c1c'] }]
        }
    });
    
    const modal = document.getElementById('incidentModal');
    const viewModal = document.getElementById('viewModal');
    
    function openAddModal() {
        document.getElementById('modalTitle').innerText = 'Report New Incident';
        document.getElementById('formAction').value = 'add';
        document.getElementById('incidentId').value = '';
        document.getElementById('incidentTitle').value = '';
        document.getElementById('incidentDesc').value = '';
        document.getElementById('incidentSeverity').value = 'medium';
        modal.style.display = 'flex';
    }
    
    function openEditModal(id) {
        fetch(`get_incident.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('modalTitle').innerText = 'Edit Incident';
                    document.getElementById('formAction').value = 'edit';
                    document.getElementById('incidentId').value = data.incident.id;
                    document.getElementById('incidentTitle').value = data.incident.title;
                    document.getElementById('incidentDesc').value = data.incident.description;
                    document.getElementById('incidentSeverity').value = data.incident.severity;
                    modal.style.display = 'flex';
                } else alert('Failed to load incident.');
            })
            .catch(err => alert('Error: ' + err));
    }
    
    function viewIncident(id) {
        fetch(`get_incident.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    let inc = data.incident;
                    let html = `<p><strong>ID:</strong> ${inc.id}</p>
                                <p><strong>Title:</strong> ${escapeHtml(inc.title)}</p>
                                <p><strong>Description:</strong> ${escapeHtml(inc.description)}</p>
                                <p><strong>Severity:</strong> <span class="severity-badge severity-${inc.severity}">${inc.severity}</span></p>
                                <p><strong>Status:</strong> ${inc.status}</p>
                                <p><strong>Reported:</strong> ${inc.incident_date}</p>`;
                    document.getElementById('viewContent').innerHTML = html;
                    viewModal.style.display = 'flex';
                } else alert('Incident not found.');
            });
    }
    
    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/[&<>]/g, function(m) {
            if (m === '&') return '&amp;';
            if (m === '<') return '&lt;';
            if (m === '>') return '&gt;';
            return m;
        });
    }
    
    function closeModal() { modal.style.display = 'none'; }
    function closeViewModal() { viewModal.style.display = 'none'; }
    
    window.onclick = function(event) {
        if (event.target == modal) closeModal();
        if (event.target == viewModal) closeViewModal();
    }
</script>

<?php include 'includes/footer.php'; ?>