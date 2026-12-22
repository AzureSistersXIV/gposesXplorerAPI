<?php

// CORS headers must be at the TOP
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions (e.g., getQueryParameter, explorePath)
require_once "./utilities.php";

// Load folder data from JSON file (sfw.json)
$folderDataJson = file_get_contents("sfw.json");
$folderData = json_decode($folderDataJson, true);

// If the JSON file is empty or invalid, initialize as empty array
if (empty($folderData) || $folderData === null) {
    $folderData = [];
}

// Determine if grouping by folder is requested via 'folder' query parameter
$groupByFolder = getQueryParameter('folder') === "true";
$contentFilter = getQueryParameter('isNsfw');
$includeAll = is_string($contentFilter) && strtolower($contentFilter) === 'all';
$includeNsfw = is_string($contentFilter) && strtolower($contentFilter) === 'true';

// Filter folders based on the 'isNsfw' query parameter
$folderData = array_filter($folderData, function ($isNsfw) use ($includeAll, $includeNsfw): bool {
    if ($includeAll) {
        return true;
    }
    return $isNsfw === !$includeNsfw;
});

$responseCacheKey = 'last:'
    . ($includeAll ? 'all' : ($includeNsfw ? 'nsfw' : 'sfw'))
    . ':'
    . ($groupByFolder ? 'folders' : 'files')
    . ':'
    . hash(
        'sha256',
        (string)$folderDataJson
    );
$cachedResponse = getCachedJsonResponse($responseCacheKey);
if ($cachedResponse !== null) {
    echo $cachedResponse;
    exit;
}

// Initialize array to hold ordered file/folder data
$orderedFiles = [];

// Iterate over each folder using a streaming directory iterator. This avoids
// the repeated scandir calls and array merges used by explorePath().
$screenshotsRoot = "../screenshots";
$imageExtensions = array_fill_keys(['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'], true);
$folderIndexes = [];
$thumbnailDirCache = [];

foreach ($folderData as $folderKey => $isNsfw) {
    $sourcePath = "{$screenshotsRoot}/{$folderKey}";
    if (!is_dir($sourcePath)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourcePath, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $fileInfo) {
        if (!isset($imageExtensions[strtolower($fileInfo->getExtension())])) {
            continue;
        }

        $file = str_replace(DIRECTORY_SEPARATOR, '/', $fileInfo->getPathname());
        $modTime = $fileInfo->getMTime();
        $folderName = basename(dirname($file));
        $fileName = $fileInfo->getFilename();

        if ($groupByFolder) {
            $relativeFolder = getRelativeFolderPath($file, $folderName, $fileName);
            addFolderIfNotExists(
                $orderedFiles,
                $folderName,
                $modTime,
                $relativeFolder,
                $fileName,
                $folderIndexes,
                $thumbnailDirCache
            );
        } else {
            $relativeFolder = substr(
                $file,
                strlen($screenshotsRoot) + 1,
                -strlen('/' . $fileName)
            );
            addFile($orderedFiles, $fileName, $modTime, $relativeFolder);
        }
    }
}

// Lexicographic comparison is safe and faster than parsing date strings.
usort($orderedFiles, function ($a, $b) {
    return strcmp($b['modTime'], $a['modTime']);
});

// Output the result as pretty-printed JSON
$response = json_encode($orderedFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

if (is_string($response)) {
    storeJsonResponseCache($responseCacheKey, $response);
}

echo $response;