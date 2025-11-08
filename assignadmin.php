<?php
// api/assignadmin.php
header('Access-Control-Allow-Origin: http://localhost:3000');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once './db.php'; // Include the configuration file

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);
$userId = isset($data['userId']) ? $data['userId'] : null;
$adminId = isset($data['adminId']) ? $data['adminId'] : null;
$action = isset($data['action']) ? $data['action'] : 'assign';

if ($action === 'remove' && !$adminId) {
    echo json_encode(['success' => false, 'message' => 'Admin ID is required for removal']);
    exit();
}

if ($action === 'assign' && !$userId) {
    echo json_encode(['success' => false, 'message' => 'User ID is required for assignment']);
    exit();
}

try {
    $conn = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Start transaction
    $conn->beginTransaction();

    if ($action === 'assign') {
        // Check if user exists
        $userStmt = $conn->prepare("SELECT id, name, email, department, school_year FROM users WHERE id = :userId");
        $userStmt->bindParam(':userId', $userId);
        $userStmt->execute();

        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            exit();
        }

        // Check if user is already an admin
        $checkStmt = $conn->prepare("SELECT id FROM admins WHERE student_id = :userId");
        $checkStmt->bindParam(':userId', $userId);
        $checkStmt->execute();

        if ($checkStmt->rowCount() > 0) {
            echo json_encode(['success' => false, 'message' => 'User is already an admin']);
            exit();
        }

        // Add user to admins table
        $department = $user['department'] ?? 'CCIS'; // Default to CCIS if department is null
        $role = 'Administrator';
        $defaultAvatar = 'default.jpg';
        // Generate a secure password hash (you may want to generate a random password)
        $defaultPassword = password_hash('admin123', PASSWORD_DEFAULT);

        $insertStmt = $conn->prepare("
            INSERT INTO admins (name, email, role, department, avatar, password, student_id)
            VALUES (:name, :email, :role, :department, :avatar, :password, :student_id)
        ");

        $insertStmt->bindParam(':name', $user['name']);
        $insertStmt->bindParam(':email', $user['email']);
        $insertStmt->bindParam(':role', $role);
        $insertStmt->bindParam(':department', $department);
        $insertStmt->bindParam(':avatar', $defaultAvatar);
        $insertStmt->bindParam(':password', $defaultPassword);
        $insertStmt->bindParam(':student_id', $userId);

        $insertStmt->execute();

        echo json_encode([
            'success' => true,
            'message' => 'User has been assigned as admin successfully',
            'adminId' => $conn->lastInsertId()
        ]);
    } elseif ($action === 'remove') {
        // Remove admin from admins table
        $deleteStmt = $conn->prepare("DELETE FROM admins WHERE id = :adminId");
        $deleteStmt->bindParam(':adminId', $adminId);
        $deleteStmt->execute();

        if ($deleteStmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Admin has been removed successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Admin not found']);
        }
    }

    // Commit transaction
    $conn->commit();

} catch (PDOException $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}

$conn = null;
?>
