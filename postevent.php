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

// Create connection
$conn = new mysqli($servername, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Connection failed: " . $conn->connect_error]));
}

// Get the raw POST data
$eventData = $_POST['eventData'];

// Decode the JSON data
$event = json_decode($eventData, true);

// Extract topic, location, and date
$topic = $event['topic'];
$location = $event['location'];
$date = $event['date'];

// Prepare and bind
$stmt = $conn->prepare("INSERT INTO event (topic, location, date) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $topic, $location, $date);

// Execute the statement
if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Event posted successfully!"]);
} else {
    echo json_encode(["success" => false, "message" => "Error: " . $stmt->error]);
}

// Close the statement and connection
$stmt->close();
$conn->close();
?>
