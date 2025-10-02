<?php
session_start();
require_once "../db.php";

// Check if user is logged in as worker
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'worker') {
    header("Location: ../index.php");
    exit();
}

// Get worker info
$worker_id = $_SESSION['user_id'];
$worker_name = $_SESSION['user_name'];

// Get selected date (default to today)
$selected_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// Get all societies
$societies_stmt = $pdo->query("SELECT * FROM societies ORDER BY name");
$societies = $societies_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected society
$selected_society = isset($_GET['society_id']) ? (int)$_GET['society_id'] : null;

// Get blocks for selected society
$blocks = [];
if ($selected_society) {
    $blocks_stmt = $pdo->prepare("SELECT * FROM blocks WHERE society_id = ? ORDER BY name");
    $blocks_stmt->execute([$selected_society]);
    $blocks = $blocks_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get apartments for selected block
$apartments = [];
$selected_block = isset($_GET['block_id']) ? (int)$_GET['block_id'] : null;
if ($selected_block) {
    $apartments_stmt = $pdo->prepare("
        SELECT a.*, u.name as resident_name, sr.status, sr.id as report_id
        FROM apartments a 
        LEFT JOIN users u ON a.resident_id = u.id
        LEFT JOIN segregation_reports sr ON a.id = sr.apartment_id AND sr.report_date = ? AND sr.worker_id = ?
        WHERE a.block_id = ?
        ORDER BY a.apt_number
    ");
    $apartments_stmt->execute([$selected_date, $worker_id, $selected_block]);
    $apartments = $apartments_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Handle report submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_report') {
    $apartment_id = (int)$_POST['apartment_id'];
    $status = $_POST['status'];
    
    // Check if report already exists
    $check_stmt = $pdo->prepare("SELECT id FROM segregation_reports WHERE apartment_id = ? AND report_date = ? AND worker_id = ?");
    $check_stmt->execute([$apartment_id, $selected_date, $worker_id]);
    $existing_report = $check_stmt->fetch();
    
    if ($existing_report) {
        // Update existing report
        $update_stmt = $pdo->prepare("UPDATE segregation_reports SET status = ? WHERE id = ?");
        $update_stmt->execute([$status, $existing_report['id']]);
    } else {
        // Insert new report
        $insert_stmt = $pdo->prepare("INSERT INTO segregation_reports (apartment_id, worker_id, status, report_date) VALUES (?, ?, ?, ?)");
        $insert_stmt->execute([$apartment_id, $worker_id, $status, $selected_date]);
    }
    
    // Redirect to refresh the page
    header("Location: ?" . http_build_query($_GET));
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Worker Dashboard - Swachh</title>
    <link rel="stylesheet" href="../css/style.css">
    <script src="../js/app.js"></script>
</head>
<body>
    <div class="dashboard-container">
        <div class="sidebar">
            <div class="sidebar-header">
                <h3>Swachh Worker</h3>
                <p>Welcome, <?php echo htmlspecialchars($worker_name); ?></p>
            </div>
            <ul class="sidebar-menu">
                <li><a href="#" class="active">Dashboard</a></li>
                <li><a href="reports.php">Historical Reports</a></li>
                <li><a href="../api/logout.php">Logout</a></li>
            </ul>
        </div>
        
        <div class="main-content">
            <div class="content-header">
                <h1>Waste Segregation Monitoring</h1>
                <div class="user-info">
                    <a href="notifications.php" class="notif-bell" title="Notifications">
                        🔔
                        <span id="notifBadgeWorker" class="notif-badge">0</span>
                    </a>
                    <div class="user-avatar"><?php echo strtoupper(substr($worker_name, 0, 1)); ?></div>
                    <a href="../api/logout.php" class="logout-btn">Logout</a>
                </div>
            </div>
            
            <!-- Date Selection -->
            <div class="card">
                <div class="card-header">
                    <h3>Select Date</h3>
                </div>
                <form method="GET" style="display: flex; gap: 15px; align-items: end;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Date:</label>
                        <input type="date" name="date" value="<?php echo $selected_date; ?>" class="form-control">
                    </div>
                    <?php if ($selected_society): ?>
                        <input type="hidden" name="society_id" value="<?php echo $selected_society; ?>">
                    <?php endif; ?>
                    <?php if ($selected_block): ?>
                        <input type="hidden" name="block_id" value="<?php echo $selected_block; ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">Update</button>
                </form>
            </div>
            
            <!-- Society Selection -->
            <div class="card">
                <div class="card-header">
                    <h3>Select Society</h3>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                    <?php foreach ($societies as $society): ?>
                        <a href="?society_id=<?php echo $society['id']; ?>&date=<?php echo $selected_date; ?>" 
                           class="btn <?php echo $selected_society == $society['id'] ? 'btn-primary' : 'btn-secondary'; ?>"
                           style="text-decoration: none; text-align: center; padding: 20px;">
                            <?php echo htmlspecialchars($society['name']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <?php if ($selected_society && !empty($blocks)): ?>
            <!-- Block Selection -->
            <div class="card">
                <div class="card-header">
                    <h3>Select Block</h3>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;">
                    <?php foreach ($blocks as $block): ?>
                        <a href="?society_id=<?php echo $selected_society; ?>&block_id=<?php echo $block['id']; ?>&date=<?php echo $selected_date; ?>" 
                           class="btn <?php echo $selected_block == $block['id'] ? 'btn-primary' : 'btn-secondary'; ?>"
                           style="text-decoration: none; text-align: center; padding: 15px;">
                            <?php echo htmlspecialchars($block['name']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($selected_block && !empty($apartments)): ?>
            <!-- Apartment Reports -->
            <div class="card">
                <div class="card-header">
                    <h3>Apartment Reports - <?php echo date('M d, Y', strtotime($selected_date)); ?></h3>
                </div>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Apartment</th>
                                <th>Resident</th>
                                <th>Current Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($apartments as $apt): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($apt['apt_number']); ?></strong></td>
                                <td><?php echo $apt['resident_name'] ? htmlspecialchars($apt['resident_name']) : 'No Resident'; ?></td>
                                <td>
                                    <?php if ($apt['status']): ?>
                                        <span class="status-badge status-<?php echo $apt['status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $apt['status'])); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge" style="background: #e9ecef; color: #6c757d;">Not Reported</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="save_report">
                                        <input type="hidden" name="apartment_id" value="<?php echo $apt['id']; ?>">
                                        <select name="status" class="form-control" style="width: auto; display: inline-block; margin-right: 10px;">
                                            <option value="segregated" <?php echo $apt['status'] === 'segregated' ? 'selected' : ''; ?>>Segregated</option>
                                            <option value="partial" <?php echo $apt['status'] === 'partial' ? 'selected' : ''; ?>>Partial</option>
                                            <option value="not" <?php echo $apt['status'] === 'not' ? 'selected' : ''; ?>>Not Segregated</option>
                                            <option value="no_waste" <?php echo $apt['status'] === 'no_waste' ? 'selected' : ''; ?>>No Waste</option>
                                        </select>
                                        <button type="submit" class="btn btn-success">Save</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($selected_society && empty($blocks)): ?>
            <div class="card">
                <div class="error-messages">
                    <div class="error">No blocks found for the selected society.</div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (!$selected_society): ?>
            <div class="card">
                <div style="text-align: center; padding: 40px; color: #666;">
                    <h3>Welcome to Swachh Worker Dashboard</h3>
                    <p>Select a society above to start monitoring waste segregation.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
    <script>
        if (window.initNotificationBell) {
            window.initNotificationBell('../api/get_notifications.php', 'notifBadgeWorker', 15000);
        }
    </script>
</html>