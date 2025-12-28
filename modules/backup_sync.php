<?php

require_once __DIR__ . '/../classes/DbHandler.php';
require_once __DIR__ . '/../config/db_whitelist.php';

class BackupSync {
    private DbHandler $db;
    private array $whitelist;

    public function __construct(DbHandler $db) {
        $this->db = $db;
        $this->whitelist = require __DIR__ . '/../config/db_whitelist.php';
    }

    public function getAvailableTables(): array {
        return array_keys($this->whitelist['tables']);
    }

    private function validateTables(array $tables): void {
        $available = $this->getAvailableTables();
        foreach ($tables as $tbl) {
            if (!in_array($tbl, $available, true)) {
                throw new Exception("Table '$tbl' is not allowed");
            }
        }
    }

    public function backupTables(array $tables): string {
        $this->validateTables($tables);
        
        $conn = $this->db->getConnection();
        
        $conn->begin_transaction();
        
        try {
            $backup = [
                'timestamp' => date('Y-m-d H:i:s'),
                'tables' => []
            ];
            
            foreach ($tables as $tbl) {
                $data = $this->db->get(1, $tbl, '*');
                $backup['tables'][$tbl] = $data;
            }
            
            $conn->commit();
            
            return json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            
        } catch (Exception $e) {
            $conn->rollback();
            throw new Exception("Backup failed: " . $e->getMessage());
        }
    }

    private function getTableStructure(string $tbl): array {
        $conn = $this->db->getConnection();
        $columns = [];
        
        $result = $conn->query("DESCRIBE `$tbl`");
        if (!$result) {
            throw new Exception("Failed to describe table '$tbl': " . $conn->error);
        }
        
        while ($row = $result->fetch_assoc()) {
            $columns[$row['Field']] = [
                'type' => $row['Type'],
                'null' => $row['Null'],
                'key' => $row['Key'],
                'default' => $row['Default'],
                'extra' => $row['Extra']
            ];
        }
        
        return $columns;
    }

    public function restoreTables(string $jsonData, array $tables): bool {
        $this->validateTables($tables);
        
        $backup = json_decode($jsonData, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON format: " . json_last_error_msg());
        }
        
        if (!isset($backup['tables'])) {
            throw new Exception("Invalid backup format: missing 'tables' key");
        }
        
        $conn = $this->db->getConnection();
        
        $conn->begin_transaction();
        
        try {
            foreach ($tables as $tbl) {
                if (!isset($backup['tables'][$tbl])) {
                    throw new Exception("Table '$tbl' not found in backup");
                }
                
                $tableStructure = $this->getTableStructure($tbl);
                
                $conn->query("DELETE FROM `$tbl`");
                
                $data = $backup['tables'][$tbl];
                if (is_array($data)) {
                    foreach ($data as $row) {
                        $filteredRow = [];
                        foreach ($row as $col => $val) {
                            if (isset($tableStructure[$col])) {
                                $filteredRow[$col] = $val;
                            }
                        }
                        
                        if (isset($filteredRow['id'])) {
                            unset($filteredRow['id']);
                        }
                        
                        if (!empty($filteredRow)) {
                            $cols = array_keys($filteredRow);
                            $vals = array_values($filteredRow);
                            
                            $this->db->put(1, $tbl, $cols, $vals);
                        }
                    }
                }
            }
            
            $conn->commit();
            return true;
            
        } catch (Exception $e) {
            $conn->rollback();
            throw new Exception("Restore failed: " . $e->getMessage());
        }
    }

    public function syncTables(string $jsonData, array $tables): array {
        $this->validateTables($tables);
        
        $backup = json_decode($jsonData, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON format: " . json_last_error_msg());
        }
        
        if (!isset($backup['tables'])) {
            throw new Exception("Invalid backup format: missing 'tables' key");
        }
        
        $conn = $this->db->getConnection();
        
        $conn->begin_transaction();
        
        $syncReport = [
            'tables' => [],
            'errors' => []
        ];
        
        try {
            foreach ($tables as $tbl) {
                if (!isset($backup['tables'][$tbl])) {
                    $syncReport['errors'][] = "Table '$tbl' not found in backup";
                    continue;
                }
                
                $backupData = $backup['tables'][$tbl];
                $currentData = $this->db->get(1, $tbl, '*');
                
                $backupMap = [];
                foreach ($backupData as $row) {
                    if (isset($row['id'])) {
                        $backupMap[$row['id']] = $row;
                    }
                }
                
                $currentMap = [];
                foreach ($currentData as $row) {
                    if (isset($row['id'])) {
                        $currentMap[$row['id']] = $row;
                    }
                }
                
                $added = 0;
                $updated = 0;
                $deleted = 0;
                
                foreach ($backupMap as $id => $backupRow) {
                    if (!isset($currentMap[$id])) {
                        $cols = array_keys($backupRow);
                        $vals = array_values($backupRow);
                        $this->db->put(1, $tbl, $cols, $vals);
                        $added++;
                    } else {
                        if ($backupRow !== $currentMap[$id]) {
                            $cols = array_keys($backupRow);
                            $vals = array_values($backupRow);
                            $idIdx = array_search('id', $cols);
                            if ($idIdx !== false) {
                                unset($cols[$idIdx]);
                                unset($vals[$idIdx]);
                                $cols = array_values($cols);
                                $vals = array_values($vals);
                            }
                            $this->db->put(2, $tbl, $cols, $vals, ['id' => $id]);
                            $updated++;
                        }
                    }
                }
                
                foreach ($currentMap as $id => $currentRow) {
                    if (!isset($backupMap[$id])) {
                        $this->db->rem($id, $tbl);
                        $deleted++;
                    }
                }
                
                $syncReport['tables'][$tbl] = [
                    'added' => $added,
                    'updated' => $updated,
                    'deleted' => $deleted
                ];
            }
            
            $conn->commit();
            return $syncReport;
            
        } catch (Exception $e) {
            $conn->rollback();
            throw new Exception("Sync failed: " . $e->getMessage());
        }
    }
}
