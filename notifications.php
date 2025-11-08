<?php
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

// Update the password field with the correct password
$conn = new mysqli("localhost", "root", "", "nstp_db");

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    echo json_encode(["success" => false, "message" => "Database connection failed"]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $result = $conn->query("SELECT what, when_info, where_info, who, date_time FROM notifications ORDER BY date_time DESC");

    if ($result) {
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $row['date_time'] = date("g:i A", strtotime($row['date_time']));
            $notifications[] = $row;
        }
        
        echo json_encode(["success" => true, "notifications" => $notifications]);
    } else {
        error_log("Failed to retrieve notifications: " . $conn->error);
        echo json_encode(["success" => false, "message" => "Failed to retrieve notifications"]);
    }
} else {
    echo json_encode(["success" => false, "message" => "Invalid request method"]);
}

$conn->close();
?>
