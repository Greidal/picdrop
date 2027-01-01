<?php
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/drinks.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(403);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$eventId = $_GET['event'] ?? '';
if (!$eventId) {
    echo json_encode([]);
    exit;
}

checkEventAccess($conn, $eventId);

$evtQuery = $conn->prepare("SELECT setting_merge_by_device, setting_show_pegel, setting_rank_by FROM events WHERE uuid = ?");
$evtQuery->bind_param("s", $eventId);
$evtQuery->execute();
$settings = $evtQuery->get_result()->fetch_assoc();
$mergeByDevice = (bool) ($settings['setting_merge_by_device'] ?? 1);
$withBac = !empty($settings['setting_show_pegel']);
// The leaderboard page can switch the ranking; the event setting is the default. BAC needs "Mein Pegel".
$wantsPeak = isset($_GET['rank']) ? $_GET['rank'] === 'peak' : ($settings['setting_rank_by'] ?? '') === 'peak';
$rankBy = $withBac && $wantsPeak ? 'peak' : 'grams';

$board = drinkBoard($conn, $eventId, $mergeByDevice, null, $rankBy);

$users = array_map(static fn ($p) => [
    'uploader_name' => $p['name'],
    'grams' => $p['grams'],
    'drinks' => $p['drinks'],
    'bac' => $withBac ? $p['bac'] : null,
    'peak' => $withBac ? $p['peak'] : null,
    'body_set' => $p['body_set'],
    'team' => $p['team'],
    'details' => $p['details'],
], array_slice($board['people'], 0, 30));

$drinks = [];
$stmtDrinks = $conn->prepare("
    SELECT d.name, d.image_path, COUNT(*) as count
    FROM checkins c JOIN drinks d ON c.drink_id = d.id
    WHERE c.event_uuid = ?
    GROUP BY d.id ORDER BY count DESC
");
$stmtDrinks->bind_param("s", $eventId);
$stmtDrinks->execute();
$resDrinks = $stmtDrinks->get_result();
while ($row = $resDrinks->fetch_assoc()) {
    $drinks[] = $row;
}

echo json_encode([
    'rank_by' => $rankBy,
    'with_bac' => $withBac,
    'users' => $users,
    'teams' => array_map(static fn ($t) => ['avg_bac' => $withBac ? $t['avg_bac'] : null, 'avg_peak' => $withBac ? $t['avg_peak'] : null] + $t, $board['teams']),
    'drinks' => $drinks
]);
