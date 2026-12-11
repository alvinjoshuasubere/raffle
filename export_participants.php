<?php
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
}

$event_id   = get_active_event_id($conn);
$event_name = get_event_name($conn, $event_id);

$stmt = $conn->prepare("
    SELECT number, name, birthdate, barangay, purok, city, contact_number, status
    FROM participants
    WHERE event_id = ?
    ORDER BY CAST(number AS UNSIGNED) ASC
");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$result = $stmt->get_result();

$filename = 'participants-' . preg_replace('/[^a-z0-9]+/i', '-', $event_name) . '-' . date('Ymd-His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');

// UTF-8 BOM so Excel renders characters correctly
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, ['Ticket No.', 'Full Name', 'Birthdate', 'Barangay', 'Purok', 'City', 'Contact Number', 'Status']);

while ($row = $result->fetch_assoc()) {
    $status = $row['status'];
    if ($status === 'winner') {
        $status = 'Winner';
    } elseif ($status === 'removed') {
        $status = 'Removed';
    } else {
        $status = 'Active';
    }
    fputcsv($out, [
        $row['number'],
        $row['name'],
        $row['birthdate'],
        $row['barangay'],
        $row['purok'],
        $row['city'],
        $row['contact_number'],
        $status,
    ]);
}

fclose($out);
$stmt->close();
exit;
