<?php
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header('Content-Type: application/json; charset=utf-8');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header("HTTP/1.1 200 OK");
    exit;
}

header('Content-Type: application/json');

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

error_log('Charlie.php received a ' . $_SERVER['REQUEST_METHOD'] . ' request');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $currentDate = date('Y-m-d');
        $sessionSql = "SELECT COUNT(*) as sessionCount FROM sessions WHERE date = '$currentDate'";
        $sessionResult = $conn->query($sessionSql);

        if ($sessionResult === false) {
            throw new Exception("Query failed: " . $conn->error);
        }

        $sessionRow = $sessionResult->fetch_assoc();
        $hasSession = $sessionRow['sessionCount'] > 0;

        $sql = "
            SELECT u.id, u.name, u.course
            FROM users u
            LEFT JOIN admins a ON u.id = a.student_id
            WHERE u.company = 'Charlie' AND a.student_id IS NULL
        ";
        error_log("Executing SQL: " . $sql);

        $result = $conn->query($sql);

        if ($result === false) {
            throw new Exception("Query failed: " . $conn->error);
        }

        $students = [];
        while ($row = $result->fetch_assoc()) {
            error_log("Fetched Student: " . json_encode($row));

            $studentId = $row['id'];
            if ($hasSession) {
                $attendanceSql = "SELECT status FROM attendance WHERE student_id = $studentId AND date = '$currentDate'";
                $attendanceResult = $conn->query($attendanceSql);

                if ($attendanceResult && $attendanceResult->num_rows > 0) {
                    $attendanceRow = $attendanceResult->fetch_assoc();
                    $status = $attendanceRow['status'];
                } else {
                    $status = 'Not Recorded';
                }
            } else {
                $status = 'Not Recorded';
            }

            $students[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'course' => $row['course'],
                'status' => $status
            ];
        }

        echo json_encode([
            'success' => true,
            'students' => $students,
            'count' => count($students)
        ]);

    } catch (Exception $e) {
        error_log("Error in Charlie.php: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Error fetching students: ' . $e->getMessage()
        ]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $postData = file_get_contents('php://input');
    error_log('Received DELETE data: ' . $postData);

    $data = json_decode($postData, true);

    if (isset($data['studentIds']) && !empty($data['studentIds'])) {
        $studentIds = $data['studentIds'];
        $studentIdsStr = implode(',', array_map('intval', $studentIds));

        $updateSQL = "UPDATE users SET company = NULL WHERE id IN ($studentIdsStr)";
        error_log("Executing SQL: " . $updateSQL);

        if ($conn->query($updateSQL) === TRUE) {
            echo json_encode([
                'success' => true,
                'message' => 'Students updated successfully',
                'affected' => $conn->affected_rows
            ]);
        } else {
            error_log('Error updating students: ' . $conn->error);
            echo json_encode([
                'success' => false,
                'message' => 'Error updating students: ' . $conn->error
            ]);
        }
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'No students selected for update'
        ]);
    }
}

$conn->close();
?>
