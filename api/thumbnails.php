<?php

// Set CORS headers to allow cross-origin requests and specify content type
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions (e.g., getFormParameter)
require_once "./utilities.php";

// Retrieve the 'source' parameter from the request (POST/GET)
$sourceDir = getFormParameter('source');

// If 'source' parameter is missing, return HTTP 400 with error message
if (!$sourceDir) {
    http_response_code(400);
    echo json_encode(['error' => 'Source directory is required.']);
    exit;
}

// Build the path to the target directory inside ../screenshots/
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

// Check if the directory exists; if not, return HTTP 404 with error message
if (!is_dir($dirPath)) {
    http_response_code(404);
    echo json_encode(['error' => 'Directory not found.']);
    exit;
}

$thumbnailDirectory = "../thumbnails/{$sourceDir}";
$sourceVersion = @filemtime($dirPath);
$thumbnailVersion = is_dir($thumbnailDirectory) ? @filemtime($thumbnailDirectory) : false;
$responseCacheKey = 'thumbnails:'
    . (string)$sourceDir
    . ':'
    . ($sourceVersion === false ? 'unknown' : $sourceVersion)
    . ':'
    . ($thumbnailVersion === false ? 'missing' : $thumbnailVersion);
$cachedResponse = getCachedJsonResponse($responseCacheKey);
if ($cachedResponse !== null) {
    echo $cachedResponse;
    exit;
}

$json = [];
$imageExtensions = ['jpg' => true, 'jpeg' => true, 'png' => true, 'gif' => true, 'bmp' => true, 'webp' => true];
$relativeSourcePath = substr($dirPath, 3);

foreach (new FilesystemIterator($dirPath, FilesystemIterator::SKIP_DOTS) as $fileInfo) {
    if (!$fileInfo->isFile() || !isset($imageExtensions[strtolower($fileInfo->getExtension())])) {
        continue;
    }

    $json[] = getFullPaths($relativeSourcePath . '/' . $fileInfo->getFilename());
}

// Sort the file names in a natural, case-insensitive order
usort($json, function ($a, $b) {
    return strnatcasecmp($a[0], $b[0]);
});

$response = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (is_string($response)) {
    $thumbnailVersion = is_dir($thumbnailDirectory) ? @filemtime($thumbnailDirectory) : false;
    $responseCacheKey = 'thumbnails:'
        . (string)$sourceDir
        . ':'
        . ($sourceVersion === false ? 'unknown' : $sourceVersion)
        . ':'
        . ($thumbnailVersion === false ? 'missing' : $thumbnailVersion);
    storeJsonResponseCache($responseCacheKey, $response);
}
echo $response;