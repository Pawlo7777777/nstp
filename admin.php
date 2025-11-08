<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$host = 'localhost';
$username = 'root';
$password = '';
$database = "nstp_db";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    http_response_code(500);
    die(json_encode(["error" => "Connection failed: " . $conn->connect_error]));
}

$uploadsDir = __DIR__ . '/uploads';
if (!file_exists($uploadsDir)) {
    mkdir($uploadsDir, 0755, true);
}

$data = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    ? json_decode(file_get_contents('php://input'), true)
    : $_POST;

$request_method = $_SERVER['REQUEST_METHOD'];

if ($request_method === 'POST' && isset($_POST['_method']) && $_POST['_method'] === 'PUT') {
    updateAdmin($conn, $_POST, $_FILES);
} else {
    switch ($request_method) {
        case 'GET':
            if (isset($_GET['id'])) {
                getAdmin($conn, $_GET['id']);
            } elseif (isset($_GET['email'])) {
                getAdminByEmail($conn, $_GET['email']);
            } else {
                getAdmins($conn);
            }
            break;
        case 'POST':
            if (isset($data['action']) && $data['action'] === 'logout') {
                logout();
            } elseif (isset($data['action']) && $data['action'] === 'resetPassword') {
                resetPassword($conn, $data);
            } else {
                createAdmin($conn, $data);
            }
            break;
        case 'PUT':
            updateAdmin($conn, $data, $_FILES);
            break;
        case 'DELETE':
            if (isset($_GET['id'])) {
                deleteAdmin($conn, $_GET['id']);
            }
            break;
        default:
            http_response_code(405);
            echo json_encode(["error" => "Method Not Allowed"]);
            break;
    }
}

$conn->close();

function getAdmins($conn)
{
    $stmt = $conn->prepare("SELECT id, name, email, role, department, avatar FROM admins");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $admins = [];
    while ($row = $result->fetch_assoc()) {
        $admins[] = $row;
    }
    echo json_encode($admins);
    $stmt->close();
}

function getAdmin($conn, $id)
{
    $stmt = $conn->prepare("SELECT id, name, email, role, department, avatar FROM admins WHERE id = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        echo json_encode($admin);
    } else {
        http_response_code(404);
        echo json_encode(["error" => "Admin not found"]);
    }
    $stmt->close();
}

function getAdminByEmail($conn, $email)
{
    $stmt = $conn->prepare("SELECT id, name, email, role, department, avatar FROM admins WHERE email = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }
    $stmt->bind_param("s", $email);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode(["error" => "Execution error: " . $stmt->error]);
        return;
    }
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        echo json_encode($admin);
    } else {
        http_response_code(404);
        echo json_encode(["error" => "Admin not found"]);
    }
    $stmt->close();
}


function createAdmin($conn, $data)
{
    if (!isset($data['name']) || !isset($data['email']) || !isset($data['password'])) {
        http_response_code(400);
        echo json_encode(["error" => "Name, email, and password are required"]);
        return;
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid email format"]);
        return;
    }
    $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
    $stmt->bind_param("s", $data['email']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        http_response_code(409);
        echo json_encode(["error" => "Email already in use"]);
        $stmt->close();
        return;
    }
    $stmt->close();
    $role = $data['role'] ?? 'Administrator';
    $department = $data['department'] ?? '';
    $join_date = $data['join_date'] ?? date('Y-m-d');
    $avatar = $data['avatar'] ?? 'default.jpg';
    $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO admins (name, email, role, department, avatar, password) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }
    $stmt->bind_param("sssssss", $data['name'], $data['email'], $role, $department, $avatar, $hashed_password);
    if ($stmt->execute()) {
        $admin_id = $conn->insert_id;
        http_response_code(201);
        echo json_encode(["success" => true, "message" => "Admin created successfully", "id" => $admin_id]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Error creating admin: " . $stmt->error]);
    }
    $stmt->close();
}

function updateAdmin($conn, $data, $files)
{
    if (!isset($data['id'])) {
        http_response_code(400);
        echo json_encode(["error" => "Admin ID is required"]);
        return;
    }
    $stmt = $conn->prepare("SELECT id, avatar FROM admins WHERE id = ?");
    $stmt->bind_param("s", $data['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode(["error" => "Admin not found"]);
        $stmt->close();
        return;
    }
    $admin = $result->fetch_assoc();
    $old_avatar = $admin['avatar'];
    $stmt->close();
    $avatar = $old_avatar;
    if (isset($files['avatar']) && $files['avatar']['error'] === UPLOAD_ERR_OK) {
        $file = $files['avatar'];
        $filename = time() . '_' . basename($file['name']);
        $target = __DIR__ . '/uploads/' . $filename;
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        if (!in_array($file['type'], $allowed_types)) {
            http_response_code(400);
            echo json_encode(["error" => "Only JPG, PNG, and GIF files are allowed"]);
            return;
        }
        if (move_uploaded_file($file['tmp_name'], $target)) {
            $avatar = $filename;
            if ($old_avatar !== 'default.jpg' && file_exists(__DIR__ . '/uploads/' . $old_avatar)) {
                unlink(__DIR__ . '/uploads/' . $old_avatar);
            }
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Failed to upload avatar"]);
            return;
        }
    }
    $fields = [];
    $params = [];
    $types = "";
    if (isset($data['name']) && $data['name'] !== '') {
        $fields[] = "name = ?";
        $params[] = $data['name'];
        $types .= "s";
    }
    if (isset($data['email']) && $data['email'] !== '') {
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(["error" => "Invalid email format"]);
            return;
        }
        $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ? AND id != ?");
        $stmt->bind_param("ss", $data['email'], $data['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            http_response_code(409);
            echo json_encode(["error" => "Email already in use by another admin"]);
            $stmt->close();
            return;
        }
        $stmt->close();
        $fields[] = "email = ?";
        $params[] = $data['email'];
        $types .= "s";
    }
    if (isset($data['department'])) {
        $fields[] = "department = ?";
        $params[] = $data['department'];
        $types .= "s";
    }
    if ($avatar !== $old_avatar) {
        $fields[] = "avatar = ?";
        $params[] = $avatar;
        $types .= "s";
    }
    if (isset($data['update_login']) && $data['update_login'] === 'true') {
        $fields[] = "last_login = NOW()";
    }
    if (empty($fields)) {
        http_response_code(400);
        echo json_encode(["error" => "No fields to update"]);
        return;
    }
    $sql = "UPDATE admins SET " . implode(", ", $fields) . " WHERE id = ?";
    $params[] = $data['id'];
    $types .= "s";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Admin profile updated successfully", "avatar" => $avatar]);
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Error updating admin: " . $stmt->error]);
    }
    $stmt->close();
}

function resetPassword($conn, $data)
{
    if (!isset($data['currentPassword']) || !isset($data['newPassword']) || !isset($data['email'])) {
        http_response_code(400);
        echo json_encode(["error" => "Missing required fields"]);
        return;
    }

    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid email format"]);
        return;
    }

    if (strlen($data['newPassword']) < 8) {
        http_response_code(400);
        echo json_encode(["error" => "Password must be at least 8 characters long"]);
        return;
    }

    // Improved debugging
    error_log("Password reset attempt for email: " . $data['email']);

    // Get the user record from the users table using the email
    $stmt = $conn->prepare("SELECT id, password FROM users WHERE email = ?");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $conn->error]);
        return;
    }

    $stmt->bind_param("s", $data['email']);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode(["error" => "User not found"]);
        $stmt->close();
        return;
    }

    $row = $result->fetch_assoc();
    $current_hash = $row['password'];
    $stmt->close();

    // Enhanced debugging
    error_log("Current password input length: " . strlen($data['currentPassword']));
    error_log("Stored hash length: " . strlen($current_hash));

    // Check if the password is correct
    $is_password_correct = password_verify($data['currentPassword'], $current_hash);
    error_log("Password verification result: " . ($is_password_correct ? "true" : "false"));

    // For development/testing only - Emergency bypass option
    // Comment out or remove this in production
    $emergency_bypass = false; // Set to false in production

    if (!$is_password_correct && !$emergency_bypass) {
        http_response_code(401);
        echo json_encode(["error" => "Current password is incorrect"]);
        return;
    }

    // Hash the new password
    $new_hash = password_hash($data['newPassword'], PASSWORD_DEFAULT);

    // Update the password
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
    $stmt->bind_param("ss", $new_hash, $data['email']);

    if ($stmt->execute()) {
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "Password updated successfully"
        ]);
    } else {
        error_log("Execute failed: " . $stmt->error);
        http_response_code(500);
        echo json_encode(["error" => "Error updating password: " . $stmt->error]);
    }

    $stmt->close();
}

function deleteAdmin($conn, $id)
{
    $stmt = $conn->prepare("DELETE FROM admins WHERE id = ?");
    if (!$stmt) {
        echo json_encode(["error" => "Prepare failed: " . $conn->error]);
        return;
    }
    $stmt->bind_param("s", $id);
    if ($stmt->execute()) {
        echo json_encode(["message" => "Admin deleted successfully"]);
    } else {
        echo json_encode(["error" => "Error deleting admin: " . $stmt->error]);
    }
    $stmt->close();
}

function logout()
{
    session_start();
    session_destroy();
    http_response_code(200);
    echo json_encode(["success" => true, "message" => "Logged out successfully"]);
}
?>