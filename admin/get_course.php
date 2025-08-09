<?php
require_once 'filter_admin_authentication.php';
include '../db.php';
$db = new Database();
$conn = $db->conn;

if (isset($_GET['id'])) {
    $course_id = intval($_GET['id']);
    
    $stmt = $conn->prepare("SELECT * FROM courses WHERE course_id = ?");
    $stmt->bind_param("i", $course_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($course = $result->fetch_assoc()) {
        header('Content-Type: application/json');
        echo json_encode($course);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Course not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Course ID not provided']);
}
?>
