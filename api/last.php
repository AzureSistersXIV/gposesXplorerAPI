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
$includeNsfw = getQueryParameter('isNsfw') === "true";

// Filter folders based on the 'isNsfw' query parameter
$folderData = array_filter($folderData, function ($isNsfw) use ($includeNsfw): bool {
    return $isNsfw === !$includeNsfw;
});

$cacheUid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
$cacheDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    . DIRECTORY_SEPARATOR
    . 'gposesxplorerapi-' . $cacheUid . '-' . hash('sha256', realpath(__DIR__) ?: __DIR__);
$cacheEnabled = is_dir($cacheDirectory);
if (!$cacheEnabled) {
    $cacheEnabled = @mkdir($cacheDirectory, 0700, true) || is_dir($cacheDirectory);
    if (!$cacheEnabled) {
        error_log("Unable to create last.php response cache directory: {$cacheDirectory}");
    }
}

if ($cacheEnabled) {
    $cachePermissions = @fileperms($cacheDirectory);
    $cacheOwner = @fileowner($cacheDirectory);
    if (is_link($cacheDirectory)
        || $cacheOwner !== $cacheUid
        || $cachePermissions === false
        || (($cachePermissions & 0077) !== 0 && !@chmod($cacheDirectory, 0700))
        || !is_writable($cacheDirectory)
    ) {
        error_log("Last.php response cache directory is not securely writable: {$cacheDirectory}");
        $cacheEnabled = false;
    }
}

$cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . hash(
    'sha256',
    ($includeNsfw ? 'nsfw' : 'sfw')
        . ':'
        . ($groupByFolder ? 'folders' : 'files')
        . ':'
        . hash('sha256', (string)$folderDataJson)
) . '.json';

if ($cacheEnabled && is_file($cacheFile)) {
    $cacheTime = @filemtime($cacheFile);
    if ($cacheTime !== false && $cacheTime <= time() && $cacheTime > time() - 30) {
        $cachedResponse = @file_get_contents($cacheFile);
        if ($cachedResponse !== false && is_array(json_decode($cachedResponse, true))) {
            echo $cachedResponse;
            exit;
        }
        error_log("Unable to read valid last.php response cache: {$cacheFile}");
    }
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

if ($cacheEnabled && is_string($response)) {
    $temporaryCacheFile = @tempnam($cacheDirectory, 'last-');
    if ($temporaryCacheFile !== false && dirname($temporaryCacheFile) !== $cacheDirectory) {
        @unlink($temporaryCacheFile);
        $temporaryCacheFile = false;
    }

    if ($temporaryCacheFile === false) {
        error_log("Unable to create temporary last.php response cache file in: {$cacheDirectory}");
    } elseif (@file_put_contents($temporaryCacheFile, $response, LOCK_EX) === false
        || !@rename($temporaryCacheFile, $cacheFile)
    ) {
        error_log("Unable to write last.php response cache file: {$cacheFile}");
        @unlink($temporaryCacheFile);
    }
}

echo $response;