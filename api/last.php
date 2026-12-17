<?php

// CORS headers must be at the TOP
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

// Include utility functions (e.g., getQueryParameter, explorePath)
require_once "./utilities.php";

// Load folder data from JSON file (sfw.json)
$folderData = json_decode(file_get_contents("sfw.json"), true);

// If the JSON file is empty or invalid, initialize as empty array
if (empty($folderData) || $folderData === null) {
    $folderData = [];
}

// Determine if grouping by folder is requested via 'folder' query parameter
$groupByFolder = getQueryParameter('folder') === "true";

// Filter folders based on the 'isNsfw' query parameter
$requestedNsfw = getQueryParameter("isNsfw") === "true";
$folderData = array_filter($folderData, function ($isNsfw) use ($requestedNsfw): bool {
    // If isNsfw is not set or not "true", include only SFW (false) folders
    // If isNsfw is "true", include only NSFW (true) folders
    return $isNsfw === $requestedNsfw;
});

// Initialize array to hold ordered file/folder data
$orderedFiles = [];

// Iterate over each folder in the filtered folder data
foreach ($folderData as $folderKey => $isNsfw) {
    $folderPath = resolveSafeDirectory('../screenshots', $folderKey);
    if ($folderPath === false) {
        continue;
    }

    $files = explorePath($folderPath, true);
    foreach ($files as $file) {
        $modTime = filemtime($file);
        $folderName = basename(dirname($file));
        $fileName = basename($file);

        if ($groupByFolder) {
            $relativeFolder = getRelativeFolderPath($file, $folderName, $fileName);
            addFolderIfNotExists($orderedFiles, $folderName, $modTime, $relativeFolder, basename($file));
        } else {
            $screenshotsRoot = realpath('../screenshots');
            $relativeFolder = str_replace($screenshotsRoot . '/', '', dirname($file));
            $relativeFolder = str_replace(DIRECTORY_SEPARATOR, '/', $relativeFolder);
            addFile($orderedFiles, $fileName, $modTime, $relativeFolder);
        }
    }
}

// Sort the result array by modification time, descending (most recent first)
usort($orderedFiles, function ($a, $b) {
    return strtotime($b['modTime']) - strtotime($a['modTime']);
});

// Output the result as pretty-printed JSON
echo json_encode($orderedFiles, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);