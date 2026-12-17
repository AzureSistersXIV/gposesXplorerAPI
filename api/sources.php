<?php

// CORS headers must be at the TOP
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions
require_once "./utilities.php";

// Load folder data from JSON file
$folderDataJson = file_get_contents("sfw.json");
$folderData = json_decode($folderDataJson, true);

if (empty($folderData) || $folderData === null) {
    $folderData = [];
}

// Filter folders based on the 'isNsfw' query parameter
$includeNsfw = getQueryParameter('isNsfw') === "true";
$folderData = array_filter($folderData, function ($folder) use ($includeNsfw): bool {
    return $folder === !$includeNsfw;
});

$responseCacheKey = 'sources:'
    . ($includeNsfw ? 'nsfw' : 'sfw')
    . ':'
    . hash('sha256', (string)$folderDataJson);
$cachedResponse = getCachedJsonResponse($responseCacheKey);
if ($cachedResponse !== null) {
    echo $cachedResponse;
    exit;
}

foreach ($folderData as $key => $value) {
    $thumbnailPath = "../thumbnails/{$key}";
    if (is_dir($thumbnailPath)) {
        $folderData[$key] = getFirstImage($thumbnailPath, true) ?? "./assets/img/folder.png";
    } else {
        $folderData[$key] = "./assets/img/folder.png";
    }
}

// Sort folders array naturally and case-insensitively
ksort($folderData, SORT_NATURAL | SORT_FLAG_CASE);

// If folder data is already available, return it
$response = json_encode($folderData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (is_string($response)) {
    storeJsonResponseCache($responseCacheKey, $response);
}
echo $response;