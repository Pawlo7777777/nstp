<?php
// api/superadmin.php
header('Access-Control-Allow-Origin: http://localhost:3000');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once './db.php'; // Include the configuration file

try {
    $conn = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Modified query to exclude users whose emails exist in the admins table
    $stmt = $conn->prepare("
        SELECT u.id, u.name, u.email, u.school_year, u.section, u.course, u.nstp_program, u.company, u.created_at 
        FROM users u
        WHERE NOT EXISTS (
            SELECT 1 
            FROM admins a 
            WHERE a.email = u.email
        )
    ");
    $stmt->execute();

    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($users);
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database error', 'message' => $e->getMessage()]);
}

$conn = null;
?>