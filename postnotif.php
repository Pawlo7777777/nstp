<?php
header("Access-Control-Allow-Origin: http://localhost:3000");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

// Handle preflight OPTIONS request
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit();
}

// Set timezone to match your local timezone
date_default_timezone_set('Asia/Manila'); // Change this to your timezone (e.g., 'America/New_York')

// Connect to database
$conn = new mysqli("localhost", "root", "", "nstp_db");
if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Handle POST request for creating new notification and session
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Get session and notification data from request
    $sessionData = isset($_POST["sessionData"]) ? json_decode($_POST["sessionData"], true) : null;
    $notificationData = isset($_POST["notificationData"]) ? json_decode($_POST["notificationData"], true) : null;

    if (!$sessionData || !$notificationData) {
        echo json_encode(["success" => false, "message" => "Missing required data"]);
        exit();
    }

    // Debug: Print sessionData to check its contents
    error_log(print_r($sessionData, true));

    // Start transaction
    $conn->begin_transaction();

    try {
        // Insert into sessions table
        $sessionSql = "INSERT INTO sessions (date, topic, location, start_time, end_time, created_at)
                       VALUES (?, ?, ?, ?, ?, ?)";

        $sessionStmt = $conn->prepare($sessionSql);
        if (!$sessionStmt) {
            throw new Exception("Failed to prepare session statement: " . $conn->error);
        }

        // Use current server time with proper timezone
        $currentTime = date("Y-m-d H:i:s");
        
        // Update sessionData with the correct server time
        $sessionData["created_at"] = $currentTime;

        $sessionStmt->bind_param(
            "ssssss",
            $sessionData["date"],
            $sessionData["topic"],
            $sessionData["location"],
            $sessionData["start_time"],
            $sessionData["end_time"],
            $sessionData["created_at"]
        );

        if (!$sessionStmt->execute()) {
            throw new Exception("Failed to create session: " . $sessionStmt->error);
        }

        $sessionId = $conn->insert_id;
        $sessionStmt->close();

        // Insert into notifications table
        $notifSql = "INSERT INTO notifications (what, when_info, where_info, who, date_time, session_id)
                      VALUES (?, ?, ?, ?, ?, ?)";

        $notifStmt = $conn->prepare($notifSql);
        if (!$notifStmt) {
            throw new Exception("Failed to prepare notification statement: " . $conn->error);
        }

        // Use the same server time for notification
        $notificationData["date_time"] = $currentTime;

        $notifStmt->bind_param(
            "sssssi",
            $notificationData["what"],
            $notificationData["when_info"],
            $notificationData["where_info"],
            $notificationData["who"],
            $notificationData["date_time"],
            $sessionId
        );

        if (!$notifStmt->execute()) {
            throw new Exception("Failed to create notification: " . $notifStmt->error);
        }

        $notifStmt->close();

        // Commit transaction
        $conn->commit();

        echo json_encode([
            "success" => true,
            "message" => "Notification and session created successfully",
            "session_id" => $sessionId,
            "server_time" => $currentTime // Return server time so client can see what was used
        ]);
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}
// Handle GET request for retrieving notifications
else if ($_SERVER["REQUEST_METHOD"] === "GET") {
    // Join the notifications table with the sessions table
    $query = "
        SELECT
            n.id AS notification_id,
            n.what,
            n.when_info,
            n.where_info,
            n.who,
            n.date_time,
            s.id AS session_id,
            s.date,
            s.topic,
            s.location,
            s.start_time,
            s.end_time,
            s.created_at
        FROM
            notifications n
        JOIN
            sessions s ON n.session_id = s.id
        ORDER BY
            s.created_at DESC
    ";

    $result = $conn->query($query);

    if ($result) {
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        echo json_encode([
            "success" => true, 
            "notifications" => $notifications,
            "server_timezone" => date_default_timezone_get() // Return timezone info
        ]);
    } else {
        echo json_encode(["success" => false, "message" => "Failed to retrieve notifications: " . $conn->error]);
    }
} else {
    echo json_encode(["success" => false, "message" => "Invalid request method"]);
}

$conn->close();
?>