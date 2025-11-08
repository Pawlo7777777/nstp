<?php
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

function connectDB() {
    $conn = new mysqli("localhost", "root", "", "nstp_db");
    if ($conn->connect_error) {
        die(json_encode(['success' => false, 'error' => "Database connection failed: " . $conn->connect_error]));
    }
    return $conn;
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON format: ' . json_last_error_msg()]);
    exit;
}

if (!isset($data['action'])) {
    echo json_encode(['success' => false, 'error' => 'Missing action parameter']);
    exit;
}

switch ($data['action']) {
    case 'add_nstp_selection':
        addNSTPSelection($data);
        break;
    case 'check_nstp_selection':
        checkNSTPSelection($data);
        break;
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action: ' . $data['action']]);
        exit;
}

function addNSTPSelection($data) {
    if (empty($data['name']) || empty($data['email']) || empty($data['program'])) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields: name, email, or program']);
        exit;
    }

    // Validate program value
    if ($data['program'] !== 'ROTC' && $data['program'] !== 'CWTS') {
        echo json_encode(['success' => false, 'error' => 'Invalid program value. Must be ROTC or CWTS']);
        exit;
    }

    $conn = connectDB();

    // Update the `users` table with the NSTP program selection
    $stmt = $conn->prepare("UPDATE users SET nstp_program = ? WHERE email = ?");
    $stmt->bind_param("ss", $data['program'], $data['email']);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'NSTP selection saved', 'program' => $data['program']]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
}


function checkNSTPSelection($data) {
    $conn = connectDB();

    // Validate email input
    if (empty($data['email'])) {
        echo json_encode(['success' => false, 'error' => 'Email is required']);
        exit;
    }

    $stmt = $conn->prepare("SELECT nstp_program FROM users WHERE email = ?");
    $stmt->bind_param("s", $data['email']);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        echo json_encode(['success' => true, 'hasSelection' => true, 'program' => $row['nstp_program']]);
    } else {
        echo json_encode(['success' => true, 'hasSelection' => false, 'program' => null]);
    }

    $stmt->close();
    $conn->close();
}
?>
