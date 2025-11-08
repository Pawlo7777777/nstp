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
    error_log('Connection failed: ' . $conn->connect_error);
    die(json_encode([
        'success' => false,
        'message' => 'Connection failed: ' . $conn->connect_error
    ]));
}

error_log('Received a ' . $_SERVER['REQUEST_METHOD'] . ' request');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $sql = "SELECT id, name, course, school_year
            FROM users
            WHERE nstp_program = 'CWTS'
            AND id NOT IN (SELECT user_id FROM cwtsstudents)
            AND name NOT IN (SELECT name FROM admins)";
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
                'school_year' => $row['school_year']
            ];
        }

        echo json_encode([
            'success' => true,
            'students' => $students
        ]);
    } else {
        error_log('Error fetching students: ' . $conn->error);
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

    if (isset($data['action']) && $data['action'] === 'addStudents') {
        $studentIds = $data['studentIds'];

        if (empty($studentIds)) {
            echo json_encode([
                'success' => false,
                'message' => 'No students selected'
            ]);
            exit;
        }

        $studentIdsStr = implode(',', array_map('intval', $studentIds));

        $insertSQL = "INSERT INTO cwtsstudents (user_id)
                      SELECT id FROM users WHERE id IN ($studentIdsStr) AND nstp_program = 'CWTS'";
        $insertStmt = $conn->prepare($insertSQL);

        if ($insertStmt === false) {
            error_log('Error preparing insert statement: ' . $conn->error);
            echo json_encode([
                'success' => false,
                'message' => 'Error preparing insert statement: ' . $conn->error
            ]);
            exit;
        }

        if ($insertStmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Students added successfully',
                'affected' => $insertStmt->affected_rows
            ]);
        } else {
            error_log('Error executing insert statement: ' . $insertStmt->error);
            echo json_encode([
                'success' => false,
                'message' => 'Error adding students: ' . $insertStmt->error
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
