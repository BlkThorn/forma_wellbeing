<?php
/**
 * api_update_activity.php
 * Asynchronous Backend Handler for Updating Activity Status
 * Forma Wellbeing - COM6011 Web Application Development
 */

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Verify User Session
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

require_once 'includes/db.php';

// 2. Parse Raw JSON Payload
$rawInput = file_get_contents('php://input');
$data     = json_decode($rawInput, true);

$activityId = (int)($data['activity_id'] ?? 0);
$newStatus  = trim($data['status'] ?? '');
$userId     = (int)$_SESSION['user_id'];

// Validate status options
if ($activityId <= 0 || !in_array($newStatus, ['Pending', 'Completed'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid activity ID or status value.']);
    exit;
}

try {
    // 3. Verify Ownership & Update Activity via PDO Prepared Statement
    $stmtUpdate = $pdo->prepare("
        UPDATE Scheduled_Activity sa
        JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
        SET sa.status = :status
        WHERE sa.activity_id = :activity_id AND wc.user_id = :user_id
    ");

    $stmtUpdate->execute([
        'status'      => $newStatus,
        'activity_id' => $activityId,
        'user_id'     => $userId
    ]);

    if ($stmtUpdate->rowCount() > 0) {
        // Fetch updated completion stats for dynamic DOM header refresh
        $stmtStats = $pdo->prepare("
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN sa.status = 'Completed' THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN sa.status = 'Pending' THEN 1 ELSE 0 END) AS pending
            FROM Scheduled_Activity sa
            JOIN Workout_Calendar wc ON sa.calendar_id = wc.calendar_id
            WHERE wc.user_id = :user_id
        ");
        $stmtStats->execute(['user_id' => $userId]);
        $stats = $stmtStats->fetch();

        echo json_encode([
            'success'    => true,
            'message'    => 'Status updated successfully.',
            'new_status' => $newStatus,
            'stats'      => [
                'completed' => (int)($stats['completed'] ?? 0),
                'pending'   => (int)($stats['pending'] ?? 0),
                'total'     => (int)($stats['total'] ?? 0)
            ]
        ]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Activity not found or unauthorized.']);
    }

} catch (PDOException $e) {
    error_log("API Activity Update Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error during status update.']);
}