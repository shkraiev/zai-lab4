<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/classes/DbHandler.php';

session_start();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        try {
            $db = new DbHandler();
            $conn = $db->getConnection();
            
            $sql = "SELECT id, username, password FROM users WHERE username = ? LIMIT 1";
            $stmt = $conn->prepare($sql);
            
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param('s', $username);
            
            if (!$stmt->execute()) {
                $errorMsg = $stmt->error;
                $stmt->close();
                throw new Exception("Execute failed: $errorMsg");
            }
            
            $userData = null;
            if (method_exists($stmt, 'get_result')) {
                $result = $stmt->get_result();
                $userData = $result->fetch_assoc();
            } else {
                $stmt->bind_result($userId, $userUsername, $userPassword);
                if ($stmt->fetch()) {
                    $userData = [
                        'id' => $userId,
                        'username' => $userUsername,
                        'password' => $userPassword
                    ];
                }
            }
            $stmt->close();
            
            if (!$userData) {
                $error = 'Invalid username or password';
            } else {
                $passwordHash = trim($userData['password']);
                
                if (strlen($passwordHash) === 60 && password_verify($password, $passwordHash)) {
                    $_SESSION['user_id'] = $userData['id'];
                    $_SESSION['username'] = $userData['username'];
                    
                    header('Location: index.php');
                    exit;
                } else {
                    $error = 'Invalid username or password';
                }
            }
            
            $db->close();
            
        } catch (Exception $e) {
            $error = 'Invalid username or password';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SQL Injection Test</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container">
        <h1>Login</h1>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" required 
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <button type="submit">Login</button>
        </form>
    </div>
</body>
</html>
