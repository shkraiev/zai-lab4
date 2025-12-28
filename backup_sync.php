<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/classes/DbHandler.php';
require_once __DIR__ . '/modules/backup_sync.php';

session_start();

$db = new DbHandler();
$backupSync = new BackupSync($db);

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tables = $_POST['tables'] ?? [];
    
    if (empty($tables) || !is_array($tables)) {
        $message = 'Please select at least one table';
        $messageType = 'error';
    } else {
        try {
            switch ($action) {
                case 'backup':
                    $json = $backupSync->backupTables($tables);
                    header('Content-Type: application/json');
                    header('Content-Disposition: attachment; filename="backup_' . date('Y-m-d_His') . '.json"');
                    echo $json;
                    exit;
                    
                case 'restore':
                    if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Please upload a valid backup file');
                    }
                    
                    $jsonData = file_get_contents($_FILES['backup_file']['tmp_name']);
                    $backupSync->restoreTables($jsonData, $tables);
                    $message = 'Tables restored successfully';
                    $messageType = 'success';
                    break;
                    
                case 'sync':
                    if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Please upload a valid backup file');
                    }
                    
                    $jsonData = file_get_contents($_FILES['backup_file']['tmp_name']);
                    $report = $backupSync->syncTables($jsonData, $tables);
                    $message = 'Sync completed. ' . json_encode($report, JSON_PRETTY_PRINT);
                    $messageType = 'success';
                    break;
                    
                default:
                    $message = 'Invalid action';
                    $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

$availableTables = $backupSync->getAvailableTables();
$db->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup & Sync</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <h1>Backup & Sync Module</h1>
        
        <?php if ($message): ?>
            <div class="message <?= $messageType ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <div class="form-section">
            <h2>Available Tables</h2>
            <form method="POST">
                <input type="hidden" name="action" value="backup">
                <div class="table-list">
                    <?php foreach ($availableTables as $table): ?>
                        <div class="table-item">
                            <input type="checkbox" name="tables[]" value="<?= htmlspecialchars($table) ?>" id="tbl_<?= $table ?>">
                            <label for="tbl_<?= $table ?>"><?= htmlspecialchars($table) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit">Backup Selected Tables</button>
            </form>
        </div>
        
        <div class="form-section">
            <h2>Restore from Backup</h2>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="restore">
                <input type="file" name="backup_file" accept=".json" required>
                <div class="table-list">
                    <?php foreach ($availableTables as $table): ?>
                        <div class="table-item">
                            <input type="checkbox" name="tables[]" value="<?= htmlspecialchars($table) ?>" id="restore_<?= $table ?>">
                            <label for="restore_<?= $table ?>"><?= htmlspecialchars($table) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="danger">Restore Selected Tables</button>
            </form>
        </div>
        
        <div class="form-section">
            <h2>Sync with Backup</h2>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="sync">
                <input type="file" name="backup_file" accept=".json" required>
                <div class="table-list">
                    <?php foreach ($availableTables as $table): ?>
                        <div class="table-item">
                            <input type="checkbox" name="tables[]" value="<?= htmlspecialchars($table) ?>" id="sync_<?= $table ?>">
                            <label for="sync_<?= $table ?>"><?= htmlspecialchars($table) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="danger">Sync Selected Tables</button>
            </form>
        </div>
    </div>
</body>
</html>
