<?php
require 'config/auth.php';
if (!isLoggedIn()) { header("Location: login.php"); exit; }
require_role(['admin', 'analyst']);  // only admin/analyst can manage assets

global $pdo;

// ---------- Handle POST actions (Add, Edit, Delete) ----------
$message = '';
$error = '';

// CSRF check for all POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf($_POST['csrf_token']);
    
    // ADD new asset
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $name = trim($_POST['name']);
        $type = trim($_POST['asset_type']);
        $owner = trim($_POST['owner']);
        $location = trim($_POST['location']);
        $criticality = (int)$_POST['criticality'];
        
        if (empty($name)) {
            $error = "Asset name is required.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO assets (name, asset_type, owner, location, criticality) VALUES (?,?,?,?,?)");
            $stmt->execute([$name, $type, $owner, $location, $criticality]);
            $newId = $pdo->lastInsertId();
            audit($pdo, $_SESSION['user'], 'create', 'assets', $newId);
            $message = "Asset '$name' added successfully.";
        }
    }
    
    // EDIT asset
    elseif (isset($_POST['action']) && $_POST['action'] === 'edit') {
        $id = (int)$_POST['id'];
        $name = trim($_POST['name']);
        $type = trim($_POST['asset_type']);
        $owner = trim($_POST['owner']);
        $location = trim($_POST['location']);
        $criticality = (int)$_POST['criticality'];
        
        $stmt = $pdo->prepare("UPDATE assets SET name=?, asset_type=?, owner=?, location=?, criticality=? WHERE id=?");
        $stmt->execute([$name, $type, $owner, $location, $criticality, $id]);
        audit($pdo, $_SESSION['user'], 'update', 'assets', $id);
        $message = "Asset updated successfully.";
    }
    
    // DELETE asset
    elseif (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];
        // Check if asset has any linked risk assessments (optional – prevent delete if exists)
        $check = $pdo->prepare("SELECT COUNT(*) FROM risk_assessments WHERE asset_id = ?");
        $check->execute([$id]);
        $count = $check->fetchColumn();
        if ($count > 0) {
            $error = "Cannot delete asset because it is referenced in $count risk assessment(s).";
        } else {
            $stmt = $pdo->prepare("DELETE FROM assets WHERE id = ?");
            $stmt->execute([$id]);
            audit($pdo, $_SESSION['user'], 'delete', 'assets', $id);
            $message = "Asset deleted successfully.";
        }
    }
}

// ---------- Search / Filter ----------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$criticality_filter = isset($_GET['criticality']) ? (int)$_GET['criticality'] : 0;

$sql = "SELECT * FROM assets WHERE 1=1";
$params = [];
if (!empty($search)) {
    $sql .= " AND (name LIKE ? OR asset_type LIKE ? OR owner LIKE ? OR location LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($criticality_filter > 0) {
    $sql .= " AND criticality = ?";
    $params[] = $criticality_filter;
}
$sql .= " ORDER BY criticality DESC, name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$assets = $stmt->fetchAll();

// ---------- For edit modal: fetch asset data if requested ----------
$editAsset = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM assets WHERE id = ?");
    $stmt->execute([$editId]);
    $editAsset = $stmt->fetch();
}
?>
<?php include 'includes/header.php'; ?>
<style>
    /* Additional styles for asset management */
    .action-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }
    .btn {
        background: #4CAF50;
        color: white;
        padding: 8px 16px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        text-decoration: none;
        display: inline-block;
    }
    .btn-danger { background: #f44336; }
    .btn-warning { background: #ff9800; }
    .btn-info { background: #2196f3; }
    .btn-sm { padding: 4px 8px; font-size: 0.8rem; }
    .filter-bar {
        background: #f5f5f5;
        padding: 15px;
        border-radius: 12px;
        margin-bottom: 20px;
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        align-items: flex-end;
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
    .criticality-badge {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 30px;
        font-weight: bold;
        font-size: 0.8rem;
    }
    .crit-5 { background: #b71c1c; color: white; }
    .crit-4 { background: #e65100; color: white; }
    .crit-3 { background: #f9a825; color: black; }
    .crit-2 { background: #2e7d32; color: white; }
    .crit-1 { background: #4caf50; color: white; }
    .modal {
        display: none;
        position: fixed;
        top: 0; left: 0;
        width: 100%; height: 100%;
        background: rgba(0,0,0,0.5);
        justify-content: center;
        align-items: center;
        z-index: 1000;
    }
    .modal-content {
        background: white;
        padding: 25px;
        border-radius: 16px;
        width: 90%;
        max-width: 500px;
        max-height: 90%;
        overflow: auto;
    }
    .close {
        float: right;
        cursor: pointer;
        font-size: 1.5rem;
    }
    .table-actions form {
        display: inline;
    }
    @media (max-width: 700px) {
        .filter-bar { flex-direction: column; align-items: stretch; }
        .table-actions { display: flex; gap: 5px; }
    }
</style>

<h2>🏢 Asset Management Module</h2>

<?php if ($message): ?>
    <div class="success" style="background:#d4edda; color:#155724; padding:10px; border-radius:8px; margin-bottom:15px;"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="error" style="background:#f8d7da; color:#721c24; padding:10px; border-radius:8px; margin-bottom:15px;"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="action-buttons">
    <button class="btn" onclick="openAddModal()">➕ Add New Asset</button>
    <a href="dashboard.php" class="btn btn-info">← Back to Dashboard</a>
</div>

<!-- Filter/Search Bar -->
<div class="filter-bar">
    <form method="GET" style="display: contents;">
        <div class="filter-group">
            <label>🔍 Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, type, owner...">
        </div>
        <div class="filter-group">
            <label>⭐ Criticality</label>
            <select name="criticality">
                <option value="0">All</option>
                <option value="1" <?= $criticality_filter == 1 ? 'selected' : '' ?>>1 (Low)</option>
                <option value="2" <?= $criticality_filter == 2 ? 'selected' : '' ?>>2</option>
                <option value="3" <?= $criticality_filter == 3 ? 'selected' : '' ?>>3</option>
                <option value="4" <?= $criticality_filter == 4 ? 'selected' : '' ?>>4</option>
                <option value="5" <?= $criticality_filter == 5 ? 'selected' : '' ?>>5 (Critical)</option>
            </select>
        </div>
        <div class="filter-group">
            <button type="submit" class="btn">Apply Filters</button>
            <a href="assets.php" class="btn" style="background:#ccc; color:black;">Reset</a>
        </div>
    </form>
</div>

<!-- Assets Table -->
<div style="overflow-x: auto;">
    <table>
        <thead>
            <tr>
                <th>ID</th><th>Name</th><th>Type</th><th>Owner</th><th>Location</th><th>Criticality</th><th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($assets) > 0): ?>
                <?php foreach ($assets as $asset): ?>
                <tr>
                    <td><?= $asset['id'] ?></td>
                    <td><?= htmlspecialchars($asset['name']) ?></td>
                    <td><?= htmlspecialchars($asset['asset_type']) ?></td>
                    <td><?= htmlspecialchars($asset['owner']) ?></td>
                    <td><?= htmlspecialchars($asset['location']) ?></td>
                    <td>
                        <span class="criticality-badge crit-<?= $asset['criticality'] ?>">
                            <?= $asset['criticality'] ?> / 5
                        </span>
                    </td>
                    <td class="table-actions">
                        <button class="btn btn-warning btn-sm" onclick="openEditModal(<?= $asset['id'] ?>)">✏️ Edit</button>
                        <form method="POST" onsubmit="return confirm('Delete this asset? This may affect risk assessments.')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $asset['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️ Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="7">No assets found. Click "Add New Asset" to create one.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ========== MODAL FOR ADD / EDIT ASSET ========== -->
<div id="assetModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3 id="modalTitle">Add Asset</h3>
        <form method="POST" id="assetForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="id" id="assetId" value="">
            
            <div class="form-group">
                <label>Asset Name *</label>
                <input type="text" name="name" id="assetName" required>
            </div>
            <div class="form-group">
                <label>Asset Type</label>
                <input type="text" name="asset_type" id="assetType" placeholder="e.g., Server, Database, Laptop">
            </div>
            <div class="form-group">
                <label>Owner</label>
                <input type="text" name="owner" id="assetOwner">
            </div>
            <div class="form-group">
                <label>Location</label>
                <input type="text" name="location" id="assetLocation">
            </div>
            <div class="form-group">
                <label>Criticality (1-5)</label>
                <select name="criticality" id="assetCriticality" required>
                    <option value="1">1 - Very Low</option>
                    <option value="2">2 - Low</option>
                    <option value="3">3 - Medium</option>
                    <option value="4">4 - High</option>
                    <option value="5">5 - Critical</option>
                </select>
            </div>
            <button type="submit" class="btn">Save Asset</button>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('assetModal');
    const modalTitle = document.getElementById('modalTitle');
    const formAction = document.getElementById('formAction');
    const assetId = document.getElementById('assetId');
    const assetName = document.getElementById('assetName');
    const assetType = document.getElementById('assetType');
    const assetOwner = document.getElementById('assetOwner');
    const assetLocation = document.getElementById('assetLocation');
    const assetCriticality = document.getElementById('assetCriticality');
    
    function openAddModal() {
        modalTitle.innerText = 'Add New Asset';
        formAction.value = 'add';
        assetId.value = '';
        assetName.value = '';
        assetType.value = '';
        assetOwner.value = '';
        assetLocation.value = '';
        assetCriticality.value = '3';
        modal.style.display = 'flex';
    }
    
    function openEditModal(id) {
        // Fetch asset data via AJAX (or use PHP preload). We'll use a simple fetch.
        fetch(`get_asset.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    modalTitle.innerText = 'Edit Asset';
                    formAction.value = 'edit';
                    assetId.value = data.asset.id;
                    assetName.value = data.asset.name;
                    assetType.value = data.asset.asset_type;
                    assetOwner.value = data.asset.owner;
                    assetLocation.value = data.asset.location;
                    assetCriticality.value = data.asset.criticality;
                    modal.style.display = 'flex';
                } else {
                    alert('Failed to load asset data.');
                }
            })
            .catch(err => alert('Error: ' + err));
    }
    
    function closeModal() {
        modal.style.display = 'none';
    }
    
    // Close modal if clicked outside content
    window.onclick = function(event) {
        if (event.target == modal) closeModal();
    }
</script>

<?php include 'includes/footer.php'; ?>