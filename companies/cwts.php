<?php
// Enable CORS
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header("HTTP/1.1 200 OK");
    exit;
}

// Connect to the database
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
    $currentDate = date('Y-m-d');
    $sql = "SELECT cs.user_id AS id, u.name, u.course, u.school_year,
                   IFNULL(a.status, 'Not Recorded') AS status
            FROM cwtsstudents cs
            JOIN users u ON cs.user_id = u.id
            LEFT JOIN attendance a ON cs.user_id = a.student_id AND a.date = '$currentDate'
            LEFT JOIN sessions s ON a.session_id = s.id AND s.date = '$currentDate'
            WHERE u.nstp_program = 'CWTS'
            AND (u.name, u.email) NOT IN (SELECT name, email FROM admins)";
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
                'school_year' => $row['school_year'],
                'status' => $row['status']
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
} elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $postData = file_get_contents('php://input');
    error_log('Received DELETE data: ' . $postData);

    $data = json_decode($postData, true);

    if (isset($data['studentIds']) && !empty($data['studentIds'])) {
        $studentIds = $data['studentIds'];
        $studentIdsStr = implode(',', array_map('intval', $studentIds));

        $deleteSQL = "DELETE FROM cwtsstudents WHERE user_id IN ($studentIdsStr)";
        error_log("Executing SQL: " . $deleteSQL);

        if ($conn->query($deleteSQL) === TRUE) {
            echo json_encode([
                'success' => true,
                'message' => 'Students deleted successfully',
                'affected' => $conn->affected_rows
            ]);
        } else {
            error_log('Error deleting students: ' . $conn->error);
            echo json_encode([
                'success' => false,
                'message' => 'Error deleting students: ' . $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No students selected for deletion'
        ]);
    }
}

$conn->close();
?>
