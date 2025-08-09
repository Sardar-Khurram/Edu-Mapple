<?php
require_once 'filter_admin_authentication.php';
// Test file to check enrollment table structure and data
require_once '../db.php';

$db = new Database();
$conn = $db->conn;

echo "<h3>Testing Enrollment Table</h3>";

// Check if enrollment table exists
$tables = $conn->query("SHOW TABLES LIKE 'enrollment'");
if ($tables->num_rows > 0) {
    echo "✅ Enrollment table exists<br>";
} else {
    echo "❌ Enrollment table does not exist<br>";
    echo "Available tables:<br>";
    $all_tables = $conn->query("SHOW TABLES");
    while ($table = $all_tables->fetch_array()) {
        echo "- " . $table[0] . "<br>";
    }
}

// Check table structure
echo "<h4>Table Structure:</h4>";
$structure = $conn->query("DESCRIBE enrollment");
if ($structure) {
    echo "<table border='1'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $structure->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . $row['Default'] . "</td>";
        echo "<td>" . $row['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ Could not get table structure: " . $conn->error;
}

// Check data in enrollment table
echo "<h4>Sample Data:</h4>";
$data = $conn->query("SELECT * FROM enrollment LIMIT 10");
if ($data && $data->num_rows > 0) {
    echo "<table border='1'>";
    echo "<tr><th>Enrollment ID</th><th>Student ID</th><th>Course ID</th><th>Enrollment Date</th></tr>";
    while ($row = $data->fetch_assoc()) {
        echo "<tr>";
        foreach ($row as $value) {
            echo "<td>" . htmlspecialchars($value) . "</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "❌ No data found in enrollment table or error: " . $conn->error;
}

// Check specific course ID 11
echo "<h4>Checking Course ID 11:</h4>";
$course_check = $conn->query("SELECT COUNT(*) as count FROM enrollment WHERE course_id = 11");
if ($course_check) {
    $count_row = $course_check->fetch_assoc();
    echo "Enrollments for course ID 11: " . $count_row['count'] . "<br>";
} else {
    echo "❌ Error checking course 11: " . $conn->error;
}

// Test the exact query from get_enrolled_students.php
echo "<h4>Testing Exact Query:</h4>";
$test_query = "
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
    WHERE e.course_id = 11
    ORDER BY s.student_name
";

$test_result = $conn->query($test_query);
if ($test_result) {
    echo "✅ Query executed successfully<br>";
    echo "Number of results: " . $test_result->num_rows . "<br>";
    if ($test_result->num_rows > 0) {
        echo "<table border='1'>";
        echo "<tr><th>Enrollment ID</th><th>Student ID</th><th>Student Name</th><th>Roll No</th><th>Session</th><th>Semester</th></tr>";
        while ($row = $test_result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['enrollment_id'] . "</td>";
            echo "<td>" . $row['student_id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['student_name']) . "</td>";
            echo "<td>" . htmlspecialchars($row['student_roll_no']) . "</td>";
            echo "<td>" . htmlspecialchars($row['student_session']) . "</td>";
            echo "<td>" . htmlspecialchars($row['student_semester']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} else {
    echo "❌ Query failed: " . $conn->error;
}
?>
