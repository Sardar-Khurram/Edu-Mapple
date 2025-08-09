<?php
require_once 'filter_admin_authentication.php';
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../db.php';

// Get database connection
$db = new Database();
$conn = $db->conn;

header('Content-Type: application/json');

if (!isset($_GET['course_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Course ID not provided']);
    exit;
}

$course_id = intval($_GET['course_id']);

try {
    // Get enrolled students for the course
    $stmt = $conn->prepare("
        SELECT 
            e.enrollment_id,
            s.student_id,
            s.student_name,
            s.student_roll_no,
            s.student_session,
            s.student_semester,
            s.student_email
        FROM enrollment e
        INNER JOIN students s ON e.student_id = s.student_id
        WHERE e.course_id = ?
        ORDER BY s.student_name
    ");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $stmt->bind_param("i", $course_id);
    
    if (!$stmt->execute()) {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    $students = [];
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
    
    echo json_encode($students);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>
