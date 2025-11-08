<?php
$host = 'localhost';
$database = "nstp_db";
$username = 'root';
$password = '';

// ENABLE DEBUG MODE - SET TO FALSE IN PRODUCTION
$DEBUG_MODE = true;

try {
    $conn = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Connection failed']);
    exit;
}

header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['action'])) {
        echo json_encode(['success' => false, 'error' => 'Action is required']);
        exit;
    }

    $isLogin = $data['action'] === 'login';

    if ($isLogin) {
        if (!isset($data['email']) || !isset($data['password'])) {
            echo json_encode(['success' => false, 'error' => 'Email and password are required']);
            exit;
        }

        $email = filter_var(trim($data['email']), FILTER_SANITIZE_EMAIL);
        $password = trim($data['password']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'error' => 'Invalid email format']);
            exit;
        }

        try {
            // Check if the email exists in the admins table
            $stmt = $conn->prepare("SELECT id, name, email, password, role, department FROM admins WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);

                // Verify password in the users table
                $stmt = $conn->prepare("SELECT id, name, email, password, school_year, section, course, department FROM users WHERE email = :email");
                $stmt->bindParam(':email', $email);
                $stmt->execute();

                if ($stmt->rowCount() > 0) {
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (password_verify($password, $user['password'])) {
                        $_SESSION['user_id'] = $admin['id'];
                        $_SESSION['user_name'] = $admin['name'];
                        $_SESSION['user_email'] = $admin['email'];
                        $_SESSION['is_admin'] = true;
                        $_SESSION['role'] = $admin['role'];
                        $_SESSION['department'] = $admin['department'];

                        $token = bin2hex(random_bytes(32));
                        $_SESSION['auth_token'] = $token;

                        $response = [
                            'success' => true,
                            'message' => 'Login successful',
                            'token' => $token,
                            'user' => [
                                'id' => $admin['id'],
                                'name' => $admin['name'],
                                'email' => $admin['email'],
                                'role' => $admin['role'],
                                'department' => $admin['department'],
                                'isAdmin' => true
                            ]
                        ];

                        // Add debug info in development mode only
                        if ($DEBUG_MODE) {
                            $response['debug'] = [
                                'password_hash' => $user['password'],
                                'password_verified' => true,
                                'account_type' => 'admin'
                            ];
                        }

                        echo json_encode($response);
                        exit;
                    }
                }
            }

            // If not an admin or password didn't match, check the users table
            $stmt = $conn->prepare("SELECT id, name, email, password, school_year, section, course, department FROM users WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                $passwordVerified = password_verify($password, $user['password']);

                if ($passwordVerified) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['school_year'] = $user['school_year'];
                    $_SESSION['section'] = $user['section'];
                    $_SESSION['course'] = $user['course'];
                    $_SESSION['department'] = $user['department'];
                    $_SESSION['is_admin'] = false;

                    $token = bin2hex(random_bytes(32));
                    $_SESSION['auth_token'] = $token;

                    $response = [
                        'success' => true,
                        'message' => 'Login successful',
                        'token' => $token,
                        'user' => [
                            'id' => $user['id'],
                            'name' => $user['name'],
                            'email' => $user['email'],
                            'school_year' => $user['school_year'],
                            'section' => $user['section'],
                            'course' => $user['course'],
                            'department' => $user['department'],
                            'isAdmin' => false
                        ]
                    ];

                    // Add debug info in development mode only
                    if ($DEBUG_MODE) {
                        $response['debug'] = [
                            'password_hash' => $user['password'],
                            'password_verified' => true,
                            'account_type' => 'user'
                        ];
                    }

                    echo json_encode($response);
                    exit;
                } else {
                    $response = ['success' => false, 'error' => 'Invalid credentials'];
                    
                    // Add debug info in development mode only
                    if ($DEBUG_MODE) {
                        $response['debug'] = [
                            'password_hash' => $user['password'],
                            'password_verified' => false,
                            'input_password_length' => strlen($password)
                        ];
                    }
                    
                    echo json_encode($response);
                    exit;
                }
            }

            echo json_encode(['success' => false, 'error' => 'Invalid email or password']);
        } catch (PDOException $e) {
            error_log('Login error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Login failed']);
        }
    } else if ($data['action'] === 'register') {
        // Registration code remains the same
        if (!isset($data['name'], $data['email'], $data['password'], $data['confirmPassword'])) {
            echo json_encode(['success' => false, 'error' => 'All fields are required']);
            exit;
        }

        $name = trim($data['name']);
        $email = filter_var(trim($data['email']), FILTER_SANITIZE_EMAIL);
        $password = trim($data['password']);
        $confirmPassword = trim($data['confirmPassword']);
        $schoolYear = trim($data['schoolYear'] ?? '');
        $section = trim($data['section'] ?? '');
        $course = trim($data['course'] ?? '');

        $department = '';
        if (strpos($course, 'Information Technology') !== false || strpos($course, 'Computer Science') !== false) {
            $department = 'CCIS';
        } elseif (strpos($course, 'Criminology') !== false) {
            $department = 'CCJ';
        } elseif (strpos($course, 'Food Tech') !== false || strpos($course, 'Electrical') !== false || strpos($course, 'Electronics') !== false) {
            $department = 'CTAS';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'error' => 'Invalid email format']);
            exit;
        }

        if ($password !== $confirmPassword) {
            echo json_encode(['success' => false, 'error' => 'Passwords do not match']);
            exit;
        }

        if (strlen($password) < 8) {
            echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters long']);
            exit;
        }

        try {
            $stmt = $conn->prepare("SELECT 1 FROM users WHERE email = :email UNION SELECT 1 FROM admins WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => false, 'error' => 'Email already in use']);
                exit;
            }

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("INSERT INTO users (name, email, password, school_year, section, course, department)
                VALUES (:name, :email, :password, :school_year, :section, :course, :department)");
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':password', $hashedPassword);
            $stmt->bindParam(':school_year', $schoolYear);
            $stmt->bindParam(':section', $section);
            $stmt->bindParam(':course', $course);
            $stmt->bindParam(':department', $department);
            $stmt->execute();

            $userId = $conn->lastInsertId();

            $token = bin2hex(random_bytes(32));
            $_SESSION['auth_token'] = $token;
            $_SESSION['user_id'] = $userId;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            $_SESSION['school_year'] = $schoolYear;
            $_SESSION['section'] = $section;
            $_SESSION['course'] = $course;
            $_SESSION['department'] = $department;
            $_SESSION['is_admin'] = false;

            $response = [
                'success' => true,
                'message' => 'Registration successful',
                'token' => $token,
                'user' => [
                    'id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'school_year' => $schoolYear,
                    'section' => $section,
                    'course' => $course,
                    'department' => $department,
                    'isAdmin' => false
                ]
            ];

            // Add debug info in development mode only
            if ($DEBUG_MODE) {
                $response['debug'] = [
                    'password_hash' => $hashedPassword
                ];
            }

            echo json_encode($response);
        } catch (PDOException $e) {
            error_log('Registration error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Registration failed']);
        }
    } else if ($data['action'] === 'resetAdminPassword') {
        $resetEnabled = false;

        if (!$resetEnabled) {
            echo json_encode(['success' => false, 'error' => 'Password reset functionality is disabled']);
            exit;
        }

        if (!isset($data['email']) || !isset($data['newPassword'])) {
            echo json_encode(['success' => false, 'error' => 'Email and new password are required']);
            exit;
        }

        $email = filter_var(trim($data['email']), FILTER_SANITIZE_EMAIL);
        $newPassword = trim($data['newPassword']);

        if (strlen($newPassword) < 8) {
            echo json_encode(['success' => false, 'error' => 'Password must be at least 8 characters long']);
            exit;
        }

        try {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("UPDATE admins SET password = :password WHERE email = :email");
            $stmt->bindParam(':password', $hashedPassword);
            $stmt->bindParam(':email', $email);
            $stmt->execute();

            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Admin password reset successful']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Admin not found']);
            }
        } catch (PDOException $e) {
            error_log('Password reset error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Password reset failed']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?>