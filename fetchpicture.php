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

// For debugging
error_log("Request received in fetchpicture.php");

$host = "localhost";
$user = "root";
$password = "";
$database = "nstp_db";

$conn = new mysqli($host, $user, $password, $database);

// Check connection
if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    echo json_encode(["success" => false, "error" => "Connection failed: " . $conn->connect_error]);
    exit();
}

// Get the email parameter and validate it
$email = isset($_GET['email']) ? trim($_GET['email']) : '';

// Debug the received email
error_log("Received email parameter: " . $email);

if (empty($email)) {
    error_log("Email parameter is empty or missing");
    echo json_encode(["success" => false, "error" => "Email parameter is required"]);
    $conn->close();
    exit();
}

// Fetch the picture path for the specified email
$stmt = $conn->prepare("SELECT picture FROM users WHERE email = ?");
if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    echo json_encode(["success" => false, "error" => "Database error"]);
    $conn->close();
    exit();
}

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $picturePath = $row['picture'];
    
    // Log the picture path
    error_log("Picture path from database: " . $picturePath);
    
    // Handle empty picture path
    if (empty($picturePath)) {
        error_log("Picture path is empty for user: " . $email);
        echo json_encode(["success" => true, "picture" => null]); 
        $stmt->close();
        $conn->close();
        exit();
    }
    
    
    // Define possible image directories to check
    $possibleDirectories = [
        // Assuming images are stored in an 'uploads' directory in the web root
        $_SERVER['DOCUMENT_ROOT'] . '/uploads/',
        
        // Assuming images are stored in an 'images' directory in the web root
        $_SERVER['DOCUMENT_ROOT'] . '/images/',
        
        // Assuming images are stored in a 'profile_pictures' directory in the web root
        $_SERVER['DOCUMENT_ROOT'] . '/profile_pictures/',
        
        // Assuming images are stored in the same directory as this script
        dirname(__FILE__) . '/uploads/',
        
        // Assuming images are stored in the web root directory
        $_SERVER['DOCUMENT_ROOT'] . '/',

        // In the directory above the current directory
        dirname(dirname(__FILE__)) . '/uploads/'
    ];
    
    // Check if the path starts with a directory or just a filename
    if (strpos($picturePath, '/') !== 0 && strpos($picturePath, ':\\') !== 1 && strpos($picturePath, ':/') !== 1) {
        // This is likely just a filename without a path, try different directories
        $fileFound = false;
        
        foreach ($possibleDirectories as $directory) {
            $fullPath = $directory . $picturePath;
            error_log("Checking path: " . $fullPath);
            
            if (file_exists($fullPath)) {
                error_log("File found at: " . $fullPath);
                $fileFound = true;
                
                // Read the image file and encode it in base64
                $imageData = file_get_contents($fullPath);
                $base64Image = base64_encode($imageData);
                echo json_encode(["success" => true, "picture" => $base64Image]);
                break;
            }
        }
        
        if (!$fileFound) {
            error_log("File not found in any of the checked directories: " . $picturePath);
            echo json_encode([
                "success" => false, 
                "error" => "File not found. Please check server configuration or update file path in database."
            ]);
        }
    } else {
        // This is already a full path
        if (file_exists($picturePath)) {
            // Read the image file and encode it in base64
            $imageData = file_get_contents($picturePath);
            $base64Image = base64_encode($imageData);
            echo json_encode(["success" => true, "picture" => $base64Image]);
        } else {
            error_log("File not found at full path: " . $picturePath);
            echo json_encode(["success" => false, "error" => "File not found at: " . $picturePath]);
        }
    }
} else {
    error_log("No user found with email: " . $email);
    echo json_encode(["success" => false, "error" => "No user found with this email"]);
}

// Close connection
$stmt->close();
$conn->close();
?>