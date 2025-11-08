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

$servername = "localhost";
$username = "root";
$password = "";
$database = "nstp_db";

$conn = new mysqli($servername, $username, $password, $database);

if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Connection failed: " . $conn->connect_error]));
}

$announcementData = $_POST['announcementData'];

$announcement = json_decode($announcementData, true);

$topic = $announcement['topic'];
$message = $announcement['message'];
$date = $announcement['date'];

$stmt = $conn->prepare("INSERT INTO announcement (topic, messages, date) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $topic, $message, $date);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Announcement posted successfully!"]);
} else {
    echo json_encode(["success" => false, "message" => "Error: " . $stmt->error]);
}

$stmt->close();
$conn->close();
?>
