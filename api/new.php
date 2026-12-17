<?php

// CORS headers must be at the TOP
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions
require_once "./utilities.php";

// Decode and update the shared classification file under an exclusive lock.
$lockPath = __DIR__ . "/sfw.json.lock";
$lock = fopen($lockPath, "c");
if ($lock === false || !flock($lock, LOCK_EX)) {
    http_response_code(500);
    echo json_encode(['error' => 'Cannot lock source classification data.']);
    exit;
}

$json = json_decode(file_get_contents(__DIR__ . "/sfw.json"), true);
$previousJson = $json;

// If the JSON data is null, initialize it as an empty array
if ($json === null) {
    $json = [];
}

// Get the list of folders in the screenshots directory
$repository = getSources('../screenshots');

$news = [];
foreach ($repository as $folder) {
    if (!array_key_exists($folder, $json)) {
        $news[$folder] = false;
        $json[$folder] = false;
    }
}

$json = array_filter($json, function ($value, $folder) use ($repository): bool {
    return in_array($folder, $repository, true);
}, ARRAY_FILTER_USE_BOTH);

// Sort the JSON data naturally and case-insensitively
ksort($json, SORT_NATURAL | SORT_FLAG_CASE);

if ($previousJson !== $json) {
    $tempFile = tempnam(__DIR__, '.sfw.json.');
    if ($tempFile === false || file_put_contents($tempFile, json_encode($json), LOCK_EX) === false ||
        !rename($tempFile, __DIR__ . "/sfw.json")) {
        if (isset($tempFile) && is_file($tempFile)) {
            unlink($tempFile);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        http_response_code(500);
        echo json_encode(['error' => 'Cannot update source classification data.']);
        exit;
    }
}

// Output the new artists as a JSON response
echo json_encode($news);
flock($lock, LOCK_UN);
fclose($lock);
