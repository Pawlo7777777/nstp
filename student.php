<?php
$host = 'localhost';
$database = "nstp_db";
$username = 'root';
$password = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Connection failed: ' . $e->getMessage()]);
    exit;
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

session_start();

$requestMethod = $_SERVER['REQUEST_METHOD'];
error_log("Request method: $requestMethod");

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        if (isset($_GET['id'])) {
            $studentId = filter_var($_GET['id'], FILTER_SANITIZE_NUMBER_INT);
            $stmt = $conn->prepare("SELECT id, name, email, school_year, section, course, department, nstp_program, created_at, company, picture as avatar FROM users WHERE id = :id");
            $stmt->bindParam(':id', $studentId);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                echo json_encode($student);
            } else {
                echo json_encode(['success' => false, 'error' => 'Student not found']);
            }
        } else if (isset($_GET['email'])) {
            $email = filter_var($_GET['email'], FILTER_SANITIZE_EMAIL);
            $stmt = $conn->prepare("SELECT id, name, email, school_year, section, course, department, nstp_program, created_at, company, picture as avatar FROM users WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
                echo json_encode($student);
            } else {
                echo json_encode(['success' => false, 'error' => 'Student not found']);
            }
        } else {
            $stmt = $conn->prepare("SELECT id, name, email, school_year, section, course, department, nstp_program, created_at, company, picture as avatar FROM users ORDER BY name");
            $stmt->execute();
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode($students);
        }
    } catch (PDOException $e) {
        error_log('Error fetching student data: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Failed to fetch student data: ' . $e->getMessage()]);
    }
}else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Debugging: Log all POST data
    error_log("POST data: " . print_r($_POST, true));
    error_log("FILES data: " . print_r($_FILES, true));

    // Check if 'action' is set in POST data
    if (!isset($_POST['action'])) {
        echo json_encode(['success' => false, 'error' => 'Action is required']);
        exit;
    }

    $action = $_POST['action'];

    if ($action === 'update_profile') {
        // Handle profile update
        if (!isset($_POST['id']) || !isset($_POST['name']) || !isset($_POST['email'])) {
            echo json_encode(['success' => false, 'error' => 'ID, name, and email are required']);
            exit;
        }

        $id = filter_var($_POST['id'], FILTER_SANITIZE_NUMBER_INT);
        $name = trim($_POST['name']);
        $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
        $schoolYear = trim($_POST['school_year'] ?? '');
        $section = trim($_POST['section'] ?? '');
        $course = trim($_POST['course'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $nstpProgram = trim($_POST['nstp_program'] ?? '');
        $company = trim($_POST['company'] ?? '');

        // Handle avatar upload
        $picture = null;
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $pictureName = time() . '_' . basename($_FILES['avatar']['name']);
            $pictureTmpPath = $_FILES['avatar']['tmp_name'];
            $picturePath = $uploadDir . $pictureName;

            if (move_uploaded_file($pictureTmpPath, $picturePath)) {
                $picture = $pictureName;
                error_log("Avatar uploaded successfully: $picture");
            } else {
                error_log("Failed to upload avatar: " . error_get_last()['message']);
                echo json_encode(['success' => false, 'error' => 'Failed to upload avatar']);
                exit;
            }
        }

        try {
            // Prepare and execute the update query
            if ($picture !== null) {
                $stmt = $conn->prepare("UPDATE users SET
                    name = :name,
                    email = :email,
                    school_year = :school_year,
                    section = :section,
                    course = :course,
                    department = :department,
                    nstp_program = :nstp_program,
                    company = :company,
                    picture = :picture
                    WHERE id = :id");
                $stmt->bindParam(':picture', $picture);
            } else {
                $stmt = $conn->prepare("UPDATE users SET
                    name = :name,
                    email = :email,
                    school_year = :school_year,
                    section = :section,
                    course = :course,
                    department = :department,
                    nstp_program = :nstp_program,
                    company = :company
                    WHERE id = :id");
            }

            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':school_year', $schoolYear);
            $stmt->bindParam(':section', $section);
            $stmt->bindParam(':course', $course);
            $stmt->bindParam(':department', $department);
            $stmt->bindParam(':nstp_program', $nstpProgram);
            $stmt->bindParam(':company', $company);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $selectStmt = $conn->prepare("SELECT id, name, email, school_year, section, course, department, nstp_program, created_at, company, picture as avatar FROM users WHERE id = :id");
                $selectStmt->bindParam(':id', $id);
                $selectStmt->execute();
                $updatedStudent = $selectStmt->fetch(PDO::FETCH_ASSOC);

                echo json_encode(['success' => true, 'message' => 'Profile updated successfully', 'data' => $updatedStudent]);
            } else {
                $checkStmt = $conn->prepare("SELECT id FROM users WHERE id = :id");
                $checkStmt->bindParam(':id', $id);
                $checkStmt->execute();

                if ($checkStmt->rowCount() > 0) {
                    echo json_encode(['success' => true, 'message' => 'No changes made to profile']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Student not found']);
                }
            }
        } catch (PDOException $e) {
            error_log('Update error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Update failed: ' . $e->getMessage()]);
        }
    } elseif ($action === 'resetPassword') {
        resetPassword($conn, $_POST);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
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
    $stmt = $conn->prepare("SELECT id, password FROM users WHERE email = :email");
    $stmt->bindParam(":email", $data['email']);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        echo json_encode(["error" => "User not found"]);
        return;
    }

    $current_hash = $row['password'];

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
    $stmt = $conn->prepare("UPDATE users SET password = :password WHERE email = :email");
    $stmt->bindParam(":password", $new_hash);
    $stmt->bindParam(":email", $data['email']);

    if ($stmt->execute()) {
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "message" => "Password updated successfully"
        ]);
    } else {
        error_log("Execute failed: " . print_r($stmt->errorInfo(), true));
        http_response_code(500);
        echo json_encode(["error" => "Error updating password: " . $stmt->errorInfo()[2]]);
    }
}
?>