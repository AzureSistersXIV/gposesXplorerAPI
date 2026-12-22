<?php

// Set CORS headers to allow cross-origin requests and specify content type
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions
require_once "./utilities.php";

// Retrieve the 'source' parameter from the request (POST/GET)
$sourceDir = getFormParameter('source');

// If 'source' parameter is missing, return HTTP 400 with error message
if(!$sourceDir) {
    http_response_code(400);
    echo json_encode(['error' => 'Source directory is required.']);
    exit;
}

// Build and validate the path to the target directory inside ../screenshots/
$safeSourceDir = getSafeRelativeDirectory((string)$sourceDir);
if ($safeSourceDir === null) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid source directory.']);
    exit;
}
$dirPath = resolveSafeDirectory(dirname(__DIR__) . "/screenshots", $safeSourceDir);
if ($dirPath === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Directory not found.']);
    exit;
}

$responseCacheKey = 'folders:' . (string)$sourceDir;
$cachedResponse = getCachedJsonResponse($responseCacheKey);
if ($cachedResponse !== null) {
    echo $cachedResponse;
    exit;
}

// Scan the directory for subfolders, filtering out '.' and '..'
$folders = array_filter(
    scandir($dirPath),
    function($folder) use ($dirPath) {
        // Only include directories, skip '.' and '..'
        return $folder !== '.' && $folder !== '..' && is_dir("{$dirPath}/{$folder}");
    }
);

$foldersData = [];
foreach ($folders as $folder) {
    $thumbnailPath = "../thumbnails/{$sourceDir}/{$folder}";
    if (is_dir($thumbnailPath)) {
        $foldersData[$folder] = getFirstImage($thumbnailPath) ?? "./assets/img/folder.png";
    } else {
        $foldersData[$folder] = "./assets/img/folder.png";
    }
}

// Sort the folder names in a natural, case-insensitive order
sort($folders, SORT_NATURAL | SORT_FLAG_CASE);

// Return the list of folders as a JSON response
$response = json_encode($foldersData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (is_string($response)) {
    storeJsonResponseCache($responseCacheKey, $response);
}
echo $response;