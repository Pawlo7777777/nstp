<?php
// api/attendance.php - Handles attendance data submission from QR scanner

// Allow cross-origin requests (if your frontend is on a different domain)
header("Access-Control-Allow-Origin: *"); 
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

// For preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Only POST method is allowed']);
    exit();
}

// Get the raw POST data
$jsonData = file_get_contents("php://input");
$data = json_decode($jsonData, true);

// Validate the request data
if (!$data || !isset($data['qrData']) || empty($data['qrData'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'Invalid or missing QR data']);
    exit();
}

// Database connection details
$host = "localhost";        // Replace with your database host
$database = "nstp_db";         // Your database name
$username = "root";         // Replace with your database username
$password = "";             // Replace with your database password

try {
    // Create a new PDO instance
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password);
    
    // Set the PDO error mode to exception
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Parse the QR data (assuming it contains student information)
    // You may need to adjust this based on your QR code format
    $studentId = $data['qrData']; // For simplicity, we're assuming the QR data is the student ID
    
    // Get the current date and time
    $timestamp = isset($data['timestamp']) ? $data['timestamp'] : date('Y-m-d H:i:s');
    
    // Prepare the SQL statement to insert the attendance record
    $sql = "INSERT INTO attendance (student_id, scan_time, status) VALUES (:student_id, :scan_time, 'present')";
    $stmt = $pdo->prepare($sql);
    
    // Bind parameters and execute the statement
    $stmt->bindParam(':student_id', $studentId);
    $stmt->bindParam(':scan_time', $timestamp);
    $stmt->execute();
    
    // Check if the record was inserted
    if ($stmt->rowCount() > 0) {
        // Success response
        http_response_code(201); // Created
        echo json_encode([
            'success' => true, 
            'message' => 'Attendance recorded successfully',
            'data' => [
                'student_id' => $studentId,
                'timestamp' => $timestamp
            ]
        ]);
    } else {
        throw new Exception("Failed to insert record");
    }
    
} catch (PDOException $e) {
    // Handle database connection errors
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'success' => false, 
        'message' => 'Database error: ' . $e->getMessage()
    ]);
    
} catch (Exception $e) {
    // Handle other exceptions
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'success' => false, 
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>