<?php
// Database configuration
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

// Handle CORS
header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

session_start();

// Get the raw POST data
$jsonData = file_get_contents("php://input");
$data = json_decode($jsonData, true);

// Check if this is a QR scan request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($data['qrData'])) {
    processQrScan($conn, $data);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($data['action'])) {
    // Handle existing API actions
    switch ($data['action']) {
        case 'get_student_info':
            getStudentInfo($conn, $data);
            break;
        case 'get_attendance_history':
            getAttendanceHistory($conn, $data);
            break;
        case 'get_current_session':
            getCurrentSession($conn, $data);
            break;
        case 'check_in':
            checkIn($conn, $data);
            break;
        case 'check_out':
            checkOut($conn, $data);
            break;
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
            break;
    }
} else {
    // Method not allowed
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}

function processQrScan($conn, $data)
{
    if (!isset($data['qrData']) || empty($data['qrData'])) {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid or missing QR data',
            'error_code' => 'INVALID_QR_DATA'
        ]);
        exit;
    }

    try {
        // Decode the QR data - assuming it contains the email
        date_default_timezone_set('Asia/Manila');
        $email = $data['qrData'];
        // Use current date
        $currentDate = date("Y-m-d");
        // Get current time with proper format
        $currentTime = date('h:i A');
        $currentTime24 = date('H:i'); // Current time in 24-hour format

        // Check if there's a session scheduled for today
        $stmt = $conn->prepare("SELECT id, date, topic, location, start_time, end_time
                   FROM sessions
                   WHERE date = :current_date");
        $stmt->bindParam(':current_date', $currentDate);
        $stmt->execute();

        if ($stmt->rowCount() == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'No session scheduled for today'
            ]);
            exit;
}

        // Fetch the session properly
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        // Debug output
        error_log("Session found: " . json_encode($session));

        // Make sure session is valid before proceeding
        if (!$session || !isset($session['id'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid session data retrieved'
            ]);
            exit;
        }

        $sessionId = $session['id'];
        $startTime = $session['start_time'];
        $endTime = $session['end_time'];
        
        // Check if current time is after session end time
        if (strtotime($currentTime24) > strtotime($endTime)) {
            echo json_encode([
                'success' => false,
                'message' => "Today's session has already ended",
                'session_end_time' => $endTime
            ]);
            exit;
        }

        // Check if student exists using email
        $studentStmt = $conn->prepare("SELECT id, name FROM users WHERE email = :email");
        $studentStmt->bindParam(':email', $email);
        $studentStmt->execute();

        if ($studentStmt->rowCount() == 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Student not found'
            ]);
            exit;
        }

        $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

        // Make sure student is valid before proceeding
        if (!$student || !isset($student['id'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid student data retrieved'
            ]);
            exit;
        }

        $studentId = $student['id'];

        // Check if already checked in
        $checkStmt = $conn->prepare("SELECT id, time_in, time_out, status FROM attendance
                                   WHERE student_id = :student_id AND session_id = :session_id");
        $checkStmt->bindParam(':student_id', $studentId);
        $checkStmt->bindParam(':session_id', $sessionId);
        $checkStmt->execute();

        $response = [];

        if ($checkStmt->rowCount() > 0) {
            $attendance = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (empty($attendance['time_in'])) {
                // This is a check-in
                $status = (strtotime($currentTime24) > strtotime($startTime)) ? 'late' : 'present';
                $updateStmt = $conn->prepare("UPDATE attendance
                                           SET time_in = :time_in, status = :status
                                           WHERE id = :id");
                $updateStmt->bindParam(':time_in', $currentTime24);
                $updateStmt->bindParam(':status', $status);
                $updateStmt->bindParam(':id', $attendance['id']);
                $updateStmt->execute();

                $response = [
                    'success' => true,
                    'action' => 'check_in',
                    'message' => 'Checked in successfully' . ($status === 'late' ? ' (Late)' : ''),
                    'student' => [
                        'id' => $studentId,
                        'name' => $student['name']
                    ],
                    'session' => [
                        'id' => $sessionId,
                        'topic' => $session['topic']
                    ],
                    'timeIn' => $currentTime,
                    'status' => $status
                ];
            } elseif (empty($attendance['time_out'])) {
                // This is a check-out
                // Add a minimum time difference check
                if (!empty($attendance['time_in'])) {
                    $timeInTimestamp = strtotime($attendance['time_in']);
                    $currentTimestamp = strtotime($currentTime24);
                    $timeDifference = $currentTimestamp - $timeInTimestamp;

                    // If time format conversion is causing issues, use more lenient check
                    // Require at least 30 seconds between check-in and check-out
                    if ($attendance['time_in'] === $currentTime24) {
                        echo json_encode([
                            'success' => false,
                            'message' => 'You cannot check out immediately after checking in. Please wait a moment.'
                        ]);
                        exit;
                    }
                }

                $status = $attendance['status'];
                if (strtotime($currentTime24) > strtotime($endTime)) {
                    $status = 'late';
                }
                $updateStmt = $conn->prepare("UPDATE attendance
                                           SET time_out = :time_out, status = :status
                                           WHERE id = :id");
                $updateStmt->bindParam(':time_out', $currentTime24);
                $updateStmt->bindParam(':status', $status);
                $updateStmt->bindParam(':id', $attendance['id']);
                $updateStmt->execute();

                $message = 'Checked out successfully';
                if (strtotime($currentTime24) > strtotime($endTime)) {
                    $message .= ' (Late)';
                }

                $response = [
                    'success' => true,
                    'action' => 'check_out',
                    'message' => $message,
                    'student' => [
                        'id' => $studentId,
                        'name' => $student['name']
                    ],
                    'session' => [
                        'id' => $sessionId,
                        'topic' => $session['topic']
                    ],
                    'timeOut' => $currentTime,
                    'status' => $status
                ];
            } else {
                // Already checked out
                $response = [
                    'success' => true,
                    'message' => 'You have already checked out for this session.',
                    'action' => 'already_complete',
                    'student' => [
                        'id' => $studentId,
                        'name' => $student['name']
                    ],
                    'timeIn' => $attendance['time_in'],
                    'timeOut' => $attendance['time_out'],
                    'status' => $attendance['status']
                ];
            }
        } else {
            // New check-in
            $status = (strtotime($currentTime24) > strtotime($startTime)) ? 'late' : 'present';
            $insertStmt = $conn->prepare("INSERT INTO attendance
                                       (student_id, session_id, date, status, time_in)
                                       VALUES (:student_id, :session_id, :current_date, :status, :time_in)");
            $insertStmt->bindParam(':student_id', $studentId);
            $insertStmt->bindParam(':session_id', $sessionId);
            $insertStmt->bindParam(':current_date', $currentDate);
            $insertStmt->bindParam(':status', $status);
            $insertStmt->bindParam(':time_in', $currentTime24);
            $insertStmt->execute();

            $response = [
                'success' => true,
                'action' => 'check_in',
                'message' => 'Checked in successfully' . ($status === 'late' ? ' (Late)' : ''),
                'student' => [
                    'id' => $studentId,
                    'name' => $student['name']
                ],
                'session' => [
                    'id' => $sessionId,
                    'topic' => $session['topic']
                ],
                'timeIn' => $currentTime,
                'status' => $status
            ];
        }

        echo json_encode($response);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}


function checkIn($conn, $data)
{
    if (!isset($data['student_id']) || !isset($data['session_id'])) {
        echo json_encode(['error' => 'Student ID and Session ID are required']);
        exit;
    }

    try {
        // Get session details
        $sessionStmt = $conn->prepare("SELECT start_time, end_time FROM sessions WHERE id = :session_id");
        $sessionStmt->bindParam(':session_id', $data['session_id']);
        $sessionStmt->execute();

        if ($sessionStmt->rowCount() == 0) {
            echo json_encode(['error' => 'Session not found']);
            exit;
        }

        $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
        $startTime = $session['start_time'];

        // Check if already checked in
        $checkStmt = $conn->prepare("SELECT id FROM attendance
                                   WHERE student_id = :student_id AND session_id = :session_id");
        $checkStmt->bindParam(':student_id', $data['student_id']);
        $checkStmt->bindParam(':session_id', $data['session_id']);
        $checkStmt->execute();

        $currentTime = date('H:i:s');
        $isLate = (strtotime($currentTime) > strtotime($startTime));

        // Debug output
        error_log("Current Time: $currentTime, Start Time: $startTime, Is Late: " . ($isLate ? 'Yes' : 'No'));

        $status = $isLate ? 'late' : 'present';

        if ($checkStmt->rowCount() > 0) {
            // Update existing record
            $attendanceId = $checkStmt->fetch(PDO::FETCH_ASSOC)['id'];
            $updateStmt = $conn->prepare("UPDATE attendance
                                        SET time_in = :time_in, status = :status
                                        WHERE id = :id");
            $updateStmt->bindParam(':time_in', $currentTime);
            $updateStmt->bindParam(':status', $status);
            $updateStmt->bindParam(':id', $attendanceId);
            $updateStmt->execute();
        } else {
            // Insert new record
            $insertStmt = $conn->prepare("INSERT INTO attendance
                                       (student_id, session_id, date, status, time_in)
                                       VALUES (:student_id, :session_id, CURDATE(), :status, :time_in)");
            $insertStmt->bindParam(':student_id', $data['student_id']);
            $insertStmt->bindParam(':session_id', $data['session_id']);
            $insertStmt->bindParam(':status', $status);
            $insertStmt->bindParam(':time_in', $currentTime);
            $insertStmt->execute();
        }

        echo json_encode([
            'success' => true,
            'message' => 'Checked in successfully' . ($isLate ? ' (Late)' : ''),
            'timeIn' => $currentTime,
            'status' => $status
        ]);
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

function checkOut($conn, $data)
{
    if (!isset($data['student_id']) || !isset($data['session_id'])) {
        echo json_encode(['error' => 'Student ID and Session ID are required']);
        exit;
    }

    try {
        // Get session end time
        $sessionStmt = $conn->prepare("SELECT end_time FROM sessions WHERE id = :session_id");
        $sessionStmt->bindParam(':session_id', $data['session_id']);
        $sessionStmt->execute();

        if ($sessionStmt->rowCount() == 0) {
            echo json_encode(['error' => 'Session not found']);
            exit;
        }

        $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
        $endTime = $session['end_time'];

        // Check if the student has checked in
        $checkStmt = $conn->prepare("SELECT id, status, time_in FROM attendance
                                   WHERE student_id = :student_id AND session_id = :session_id
                                   AND time_in IS NOT NULL");
        $checkStmt->bindParam(':student_id', $data['student_id']);
        $checkStmt->bindParam(':session_id', $data['session_id']);
        $checkStmt->execute();

        if ($checkStmt->rowCount() == 0) {
            echo json_encode(['error' => 'You need to check in first']);
            exit;
        }

        $currentTime = date('H:i:s');
        $attendanceRecord = $checkStmt->fetch(PDO::FETCH_ASSOC);
        $attendanceId = $attendanceRecord['id'];
        $currentStatus = $attendanceRecord['status'];
        $timeIn = $attendanceRecord['time_in'];

        // Add a minimum time difference check
        if (!empty($timeIn)) {
            $timeInTimestamp = strtotime($timeIn);
            $currentTimestamp = strtotime($currentTime);
            $timeDifference = $currentTimestamp - $timeInTimestamp;

            // Require at least 5 hours between check-in and check-out
            if ($timeDifference < 5 * 3600) { // 5 hours in seconds
                echo json_encode([
                    'success' => false,
                    'message' => 'You cannot check out within 5 hours of checking in. Please wait longer.'
                ]);
                exit;
            }
        }

        // Calculate time difference from end time
        $endTimestamp = strtotime($endTime);
        $timeSinceEnd = $currentTimestamp - $endTimestamp;

        // Determine status based on time since end time
        if ($timeSinceEnd > 3600) { // 2 hours in seconds
            $status = 'absent';
            $message = 'Checked out successfully (Marked as absent)';
        } elseif ($timeSinceEnd > 900) { // 15 minutes in seconds
            $status = 'late';
            $message = 'Checked out successfully (Marked as late)';
        } else {
            $status = $currentStatus;
            $message = 'Checked out successfully';
        }

        // Update the attendance record
        $updateStmt = $conn->prepare("UPDATE attendance
                                   SET time_out = :time_out, status = :status
                                   WHERE id = :id");
        $updateStmt->bindParam(':time_out', $currentTime);
        $updateStmt->bindParam(':status', $status);
        $updateStmt->bindParam(':id', $attendanceId);
        $updateStmt->execute();

        echo json_encode([
            'success' => true,
            'message' => $message,
            'timeOut' => $currentTime,
            'status' => $status
        ]);
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}

function getStudentInfo($conn, $data)
{
    if (!isset($data['student_id']) && !isset($data['email'])) {
        echo json_encode(['error' => 'Student ID or email is required']);
        exit;
    }

    try {
        if (isset($data['student_id'])) {
            $stmt = $conn->prepare("SELECT id, name, email, school_year, section, course, nstp_program
                                   FROM users WHERE id = :id");
            $stmt->bindParam(':id', $data['student_id']);
        } else {
            $stmt = $conn->prepare("SELECT id, name, email, school_year, section, course, nstp_program
                                   FROM users WHERE email = :email");
            $stmt->bindParam(':email', $data['email']);
        }

        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            // Get attendance statistics
            $stats = getAttendanceStats($conn, $student['id']);

            echo json_encode([
                'success' => true,
                'student' => [
                    'id' => $student['id'],
                    'name' => $student['name'],
                    'course' => $student['course'],
                    'year' => $student['school_year'],
                    'section' => $student['section'],
                    'nstpType' => $student['nstp_program'] ?? 'CWTS',
                    'attendanceRate' => $stats['attendanceRate'],
                    'presentSessions' => $stats['presentSessions'],
                    'absentSessions' => $stats['absentSessions'],
                    'lateSessions' => $stats['lateSessions']
                ]
            ]);
        } else {
            echo json_encode(['error' => 'Student not found']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}


function getAttendanceStats($conn, $studentId)
{
    try {
        // Count attendance by status
        $stmt = $conn->prepare("SELECT
                               SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_count,
                               SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count,
                               COUNT(*) as total_count
                               FROM attendance WHERE student_id = :student_id");
        $stmt->bindParam(':student_id', $studentId);
        $stmt->execute();

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        // Calculate attendance rate
        $totalSessions = $result['total_count'] ?? 0;
        $presentSessions = $result['present_count'] ?? 0;
        $lateSessions = $result['late_count'] ?? 0;

        // Fetch the total number of sessions
        $totalSessionsStmt = $conn->prepare("SELECT COUNT(*) as total_sessions FROM sessions");
        $totalSessionsStmt->execute();
        $totalSessionsResult = $totalSessionsStmt->fetch(PDO::FETCH_ASSOC);
        $totalSessionsAvailable = $totalSessionsResult['total_sessions'] ?? 0;

        // Calculate absent sessions
        $absentSessions = $totalSessionsAvailable - ($presentSessions + $lateSessions);

        $attendanceRate = $totalSessionsAvailable > 0
            ? round((($presentSessions + $lateSessions) / $totalSessionsAvailable) * 100)
            : 0;

        return [
            'totalSessions' => $totalSessionsAvailable,
            'presentSessions' => $presentSessions,
            'absentSessions' => $absentSessions,
            'lateSessions' => $lateSessions,
            'attendanceRate' => $attendanceRate
        ];
    } catch (PDOException $e) {
        return [
            'totalSessions' => 0,
            'presentSessions' => 0,
            'absentSessions' => 0,
            'lateSessions' => 0,
            'attendanceRate' => 0
        ];
    }
}

function getAttendanceHistory($conn, $data)
{
    if (!isset($data['student_id'])) {
        echo json_encode(['error' => 'Student ID is required']);
        exit;
    }

    try {
        // Fetch all sessions
        $stmt = $conn->prepare("
            SELECT s.id, s.date, s.topic,
                   IFNULL(a.status, 'absent') as status,
                   a.time_in, a.time_out
            FROM sessions s
            LEFT JOIN attendance a ON s.id = a.session_id AND a.student_id = :student_id
            ORDER BY s.date DESC
        ");
        $stmt->bindParam(':student_id', $data['student_id']);
        $stmt->execute();

        // Log the query and results for debugging
        error_log("Attendance History Query: " . $stmt->queryString);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        error_log("Attendance History Results: " . json_encode($results));

        $attendanceHistory = [];
        foreach ($results as $row) {
            $attendanceHistory[] = [
                'id' => $row['id'],
                'date' => $row['date'],
                'topic' => $row['topic'],
                'status' => $row['status'],
                'timeIn' => $row['time_in'],
                'timeOut' => $row['time_out']
            ];
        }

        echo json_encode([
            'success' => true,
            'attendanceHistory' => $attendanceHistory
        ]);
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}
function getCurrentSession($conn, $data)
{
    if (!isset($data['student_id'])) {
        echo json_encode(['error' => 'Student ID is required']);
        exit;
    }

    try {
        date_default_timezone_set('Asia/Manila');
        $currentDate = date("Y-m-d");

        // Check if there's a session scheduled for today
        $stmt = $conn->prepare("SELECT id, date, topic, location, start_time, end_time
                               FROM sessions
                               WHERE date = :current_date");
        $stmt->bindParam(':current_date', $currentDate);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $session = $stmt->fetch(PDO::FETCH_ASSOC);

            // Check if student has already checked in for this session
            $attendanceStmt = $conn->prepare("SELECT id, status, time_in, time_out
                                           FROM attendance
                                           WHERE student_id = :student_id AND session_id = :session_id");
            $attendanceStmt->bindParam(':student_id', $data['student_id']);
            $attendanceStmt->bindParam(':session_id', $session['id']);
            $attendanceStmt->execute();

            $timeIn = null;
            $timeOut = null;
            $status = null;
            $checkInDisabled = false;
            $checkOutDisabled = true;

            if ($attendanceStmt->rowCount() > 0) {
                $attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);
                $status = $attendance['status'];
                $timeIn = $attendance['time_in'];
                $timeOut = $attendance['time_out'];
                $checkInDisabled = !empty($timeIn);
                $checkOutDisabled = empty($timeIn) || !empty($timeOut);
            }

            echo json_encode([
                'success' => true,
                'currentSession' => [
                    'id' => $session['id'],
                    'date' => $session['date'],
                    'topic' => $session['topic'],
                    'location' => $session['location'],
                    'startTime' => $session['start_time'],
                    'endTime' => $session['end_time'],
                    'status' => $status
                ],
                'attendanceAction' => [
                    'timeIn' => $timeIn,
                    'timeOut' => $timeOut,
                    'checkInDisabled' => $checkInDisabled,
                    'checkOutDisabled' => $checkOutDisabled
                ]
            ]);
        } else {
            // Return "N/A" for time fields when there is no session
            echo json_encode([
                'success' => true,
                'currentSession' => [
                    'id' => null,
                    'date' => "N/A",
                    'topic' => "No Session Scheduled",
                    'location' => "N/A",
                    'startTime' => "N/A",
                    'endTime' => "N/A",
                    'status' => "no-session"
                ],
                'attendanceAction' => [
                    'timeIn' => "N/A",
                    'timeOut' => "N/A",
                    'checkInDisabled' => true,
                    'checkOutDisabled' => true
                ]
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
}
