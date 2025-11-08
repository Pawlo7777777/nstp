<?php
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header("HTTP/1.1 200 OK");
    exit;
}
$host = "localhost";
$username = "root";
$password = "";
$database = "nstp_db";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die(json_encode([
        'success' => false,
        'message' => 'Connection failed: ' . $conn->connect_error
    ]));
}

error_log('AddRotc.php received a ' . $_SERVER['REQUEST_METHOD'] . ' request');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Modified query to exclude users who exist in the admins table
    $sql = "SELECT u.id, u.name, u.course, u.nstp_program, u.company, u.school_year
            FROM users u 
            WHERE u.nstp_program = 'ROTC' 
            AND (u.company IS NULL OR u.company = '')
            AND NOT EXISTS (
                SELECT 1 FROM admins a 
                WHERE a.email = u.email
            )";
    
    error_log("Executing SQL: " . $sql);

    $result = $conn->query($sql);

    if ($result) {
        $students = [];
        while ($row = $result->fetch_assoc()) {
            error_log("Fetched Student: " . json_encode($row));
            $students[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'course' => $row['course'],
                'nstp_program' => $row['nstp_program'],
                'company' => $row['company'],
                'school_year' => $row['school_year']
            ];
        }

        $companiesSQL = "SELECT name FROM companies ORDER BY name";
        $companiesResult = $conn->query($companiesSQL);
        $companies = [];

        if ($companiesResult) {
            while ($row = $companiesResult->fetch_assoc()) {
                $companies[] = [
                    'name' => $row['name']
                ];
            }
        }

        echo json_encode([
            'success' => true,
            'students' => $students,
            'companies' => $companies
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Error fetching students: ' . $conn->error
        ]);
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postData = file_get_contents('php://input');
    error_log('Received POST data: ' . $postData);

    $data = json_decode($postData, true);

    if (isset($data['action']) && $data['action'] === 'assignCompany') {
        $company = $data['company'];
        $studentIds = $data['studentIds'];

        if (empty($studentIds)) {
            echo json_encode([
                'success' => false,
                'message' => 'No students selected'
            ]);
            exit;
        }

        $studentIdsStr = implode(',', array_map('intval', $studentIds));

        // Additional verification to make sure admins aren't being assigned
        $verifyAdminSQL = "SELECT COUNT(*) as count FROM users u
                          JOIN admins a ON u.email = a.email
                          WHERE u.id IN ($studentIdsStr)";
        $verifyAdminResult = $conn->query($verifyAdminSQL);
        $verifyAdminRow = $verifyAdminResult->fetch_assoc();

        if ($verifyAdminRow['count'] > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Cannot assign company to users who are administrators'
            ]);
            exit;
        }

        $verifySQL = "SELECT COUNT(*) as count FROM users
                      WHERE id IN ($studentIdsStr) AND nstp_program != 'ROTC'";
        $verifyStmt = $conn->prepare($verifySQL);
        $verifyStmt->execute();
        $verifyResult = $verifyStmt->get_result();
        $verifyRow = $verifyResult->fetch_assoc();

        if ($verifyRow['count'] > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Some selected students are not enrolled in ROTC program'
            ]);
            exit;
        }

        $updateSQL = "UPDATE users SET company = ? WHERE id IN ($studentIdsStr)";
        $updateStmt = $conn->prepare($updateSQL);
        $updateStmt->bind_param('s', $company);
        $updateStmt->execute();

        if ($updateStmt->affected_rows > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'Company assigned successfully',
                'affected' => $updateStmt->affected_rows
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Error assigning company: ' . $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid action or missing parameters',
            'received' => $data
        ]);
    }
}

$conn->close();
?>