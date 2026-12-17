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
$dirPath = resolveSafeDirectory('../screenshots', $sourceDir);

// Check if the directory exists; if not, return HTTP 404 with error message
if ($dirPath === false) {
    http_response_code(404);
    echo json_encode(['error' => 'Directory not found.']);
    exit;
}

$screenshots = array_filter(
    scandir($dirPath),
    function ($screenshot) use ($dirPath) {
        $extension = strtolower(pathinfo($screenshot, PATHINFO_EXTENSION));
        return $screenshot !== '.' && $screenshot !== '..'
            && is_file("{$dirPath}/{$screenshot}")
            && !is_link("{$dirPath}/{$screenshot}")
            && in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'], true);
    }
);

$screenshotsRoot = realpath('../screenshots');
$screenshots = array_map(
    function ($screenshot) use ($dirPath, $screenshotsRoot) {
        $relativeDir = str_replace($screenshotsRoot . '/', '', $dirPath);
        return "screenshots/" . trim($relativeDir . "/" . $screenshot, '/');
    },
    $screenshots
);

$json = [];
foreach ($screenshots as $screen) {
    $json[] = getFullPaths($screen);
}

// Sort the file names in a natural, case-insensitive order
usort($json, function ($a, $b) {
    return strnatcasecmp($a[0], $b[0]);
});

// Return the list of thumbnails as a JSON response
echo json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);