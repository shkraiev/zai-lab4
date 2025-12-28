<?php

require_once __DIR__ . '/../interface/iDBhandler.php';
require_once __DIR__ . '/../config/db_whitelist.php';

class DbHandler implements iDBhandler {
    private ?mysqli $conn = null;
    private array $whitelist;

    public function __construct() {
        $this->whitelist = require __DIR__ . '/../config/db_whitelist.php';
    }

    private function connect(): mysqli {
        if ($this->conn === null) {
            $host = getenv('APP_DB_HOST') ?: $_ENV['APP_DB_HOST'] ?? 'localhost';
            $dbname = getenv('APP_DB_NAME') ?: $_ENV['APP_DB_NAME'] ?? 'zai_lab4';
            $user = getenv('APP_DB_USER') ?: $_ENV['APP_DB_USER'] ?? '';
            $pass = getenv('APP_DB_PASS') ?: $_ENV['APP_DB_PASS'] ?? '';
            $port = (int)(getenv('APP_DB_PORT') ?: $_ENV['APP_DB_PORT'] ?? 3306);

            if ($dbname !== 'zai_lab4') {
                throw new Exception("Database name must be 'zai_lab4'");
            }

            $this->conn = new mysqli($host, $user, $pass, $dbname, $port);
            
            if ($this->conn->connect_error) {
                throw new Exception("Connection failed: " . $this->conn->connect_error);
            }

            $this->conn->set_charset('utf8mb4');
        }

        return $this->conn;
    }

    private function validateTable(string $tbl): void {
        if (!isset($this->whitelist['tables'][$tbl])) {
            throw new Exception("Table '$tbl' is not allowed");
        }
    }

    private function getTableColumns(string $tbl): array {
        $conn = $this->connect();
        $columns = [];
        
        $result = $conn->query("SHOW COLUMNS FROM `$tbl`");
        if (!$result) {
            throw new Exception("Failed to get columns for table '$tbl': " . $conn->error);
        }
        
        while ($row = $result->fetch_assoc()) {
            $columns[] = $row['Field'];
        }
        
        return $columns;
    }

    private function validateColumns(string $tbl, $cols): array {
        $this->validateTable($tbl);
        $allowedCols = $this->whitelist['tables'][$tbl];
        
        if ($allowedCols === '*') {
            $allowedCols = $this->getTableColumns($tbl);
        }
        
        $colsArray = is_array($cols) ? $cols : [$cols];
        $validated = [];
        
        foreach ($colsArray as $col) {
            if ($col === '*') {
                $validated[] = '*';
            } elseif (!in_array($col, $allowedCols, true)) {
                throw new Exception("Column '$col' is not allowed in table '$tbl'");
            } else {
                $validated[] = $col;
            }
        }
        
        return $validated;
    }

    private function inferType($value): string {
        if (is_int($value)) return 'i';
        if (is_float($value)) return 'd';
        return 's';
    }

    private function buildTypes($vals): string {
        $types = '';
        $valsArray = is_array($vals) ? $vals : [$vals];
        foreach ($valsArray as $val) {
            $types .= $this->inferType($val);
        }
        return $types;
    }

    public function put(int $mode, string $tbl, $cols, $vals, $opt=null): int {
        $conn = $this->connect();
        
        $colsArray = is_array($cols) ? $cols : [$cols];
        $valsArray = is_array($vals) ? $vals : [$vals];
        
        if (in_array('*', $colsArray, true)) {
            throw new Exception("Column '*' is not allowed for INSERT/UPDATE operations");
        }
        
        $validatedCols = $this->validateColumns($tbl, $cols);
        
        if (count($colsArray) !== count($valsArray)) {
            throw new Exception("Column and value count mismatch");
        }

        if ($mode === 1) {
            $placeholders = str_repeat('?,', count($validatedCols) - 1) . '?';
            $colsStr = '`' . implode('`, `', $validatedCols) . '`';
            $sql = "INSERT INTO `$tbl` ($colsStr) VALUES ($placeholders)";
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $types = $this->buildTypes($valsArray);
            $stmt->bind_param($types, ...$valsArray);
            
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new Exception("Execute failed: $error");
            }
            
            $affected = $conn->affected_rows;
            $stmt->close();
            return $affected;
            
        } elseif ($mode === 2) {
            if (!isset($opt['id']) || !is_int($opt['id'])) {
                throw new Exception("UPDATE requires 'id' in opt parameter");
            }
            
            $setParts = [];
            foreach ($validatedCols as $col) {
                $setParts[] = "`$col` = ?";
            }
            $setStr = implode(', ', $setParts);
            
            $sql = "UPDATE `$tbl` SET $setStr WHERE `id` = ?";
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $types = $this->buildTypes($valsArray) . 'i';
            $params = array_merge($valsArray, [$opt['id']]);
            $stmt->bind_param($types, ...$params);
            
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new Exception("Execute failed: $error");
            }
            
            $affected = $conn->affected_rows;
            $stmt->close();
            return $affected;
        } else {
            throw new Exception("Invalid mode: $mode (1=INSERT, 2=UPDATE)");
        }
    }

    public function get(int $mode, string $tbl, $cols, $opt=null) {
        $conn = $this->connect();
        
        if ($cols === '*') {
            $colsStr = '*';
        } else {
            $validatedCols = $this->validateColumns($tbl, $cols);
            $colsStr = '`' . implode('`, `', $validatedCols) . '`';
        }
        
        if ($mode === 1) {
            $sql = "SELECT $colsStr FROM `$tbl`";
            $whereClause = '';
            $params = [];
            $types = '';
            
            if (isset($opt['where']) && is_array($opt['where'])) {
                $whereParts = [];
                foreach ($opt['where'] as $col => $val) {
                    $this->validateColumns($tbl, $col);
                    $whereParts[] = "`$col` = ?";
                    $params[] = $val;
                    $types .= $this->inferType($val);
                }
                if (!empty($whereParts)) {
                    $whereClause = ' WHERE ' . implode(' AND ', $whereParts);
                }
            }
            
            $orderBy = '';
            if (isset($opt['order_by'])) {
                $orderCol = $opt['order_by'];
                $this->validateColumns($tbl, $orderCol);
                $orderDir = isset($opt['order_dir']) && strtoupper($opt['order_dir']) === 'DESC' ? 'DESC' : 'ASC';
                $orderBy = " ORDER BY `$orderCol` $orderDir";
            }
            
            $limitClause = '';
            if (isset($opt['limit'])) {
                $limit = (int)$opt['limit'];
                if ($limit > 0) {
                    $limitClause = " LIMIT $limit";
                    if (isset($opt['offset'])) {
                        $offset = (int)$opt['offset'];
                        $limitClause .= " OFFSET $offset";
                    }
                }
            }
            
            $sql .= $whereClause . $orderBy . $limitClause;
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new Exception("Execute failed: $error");
            }
            
            $result = $stmt->get_result();
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            return $rows;
            
        } elseif ($mode === 2) {
            if (!isset($opt['id']) || !is_int($opt['id'])) {
                throw new Exception("SELECT by id requires 'id' in opt parameter");
            }
            
            $sql = "SELECT $colsStr FROM `$tbl` WHERE `id` = ?";
            
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('i', $opt['id']);
            
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new Exception("Execute failed: $error");
            }
            
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();
            
            return $row ?: null;
            
        } elseif ($mode === 3) {
            return $this->get(1, $tbl, $cols, $opt);
        } else {
            throw new Exception("Invalid mode: $mode (1=SELECT all, 2=SELECT by id, 3=SELECT by conditions)");
        }
    }

    public function rem(int $id, string $tbl): bool {
        $conn = $this->connect();
        $this->validateTable($tbl);
        
        $sql = "DELETE FROM `$tbl` WHERE `id` = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param('i', $id);
        
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Execute failed: $error");
        }
        
        $success = $conn->affected_rows > 0;
        $stmt->close();
        
        return $success;
    }

    public function getConnection(): mysqli {
        return $this->connect();
    }

    public function close(): void {
        if ($this->conn !== null) {
            $this->conn->close();
            $this->conn = null;
        }
    }
}
