<?php

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . "/utilities.php";

$screenshotsRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'screenshots';
$folderDataJson = @file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'sfw.json');
if ($folderDataJson === false) {
    error_log('Unable to read SFW/NSFW folder configuration.');
    http_response_code(500);
    echo json_encode(['error' => 'Unable to read folder configuration.']);
    exit;
}

$folderData = json_decode($folderDataJson, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($folderData)) {
    error_log('Invalid SFW/NSFW folder configuration.');
    http_response_code(500);
    echo json_encode(['error' => 'Invalid folder configuration.']);
    exit;
}

if (!is_dir($screenshotsRoot) || !is_readable($screenshotsRoot)) {
    error_log("Screenshots directory is missing or unreadable: {$screenshotsRoot}");
    http_response_code(500);
    echo json_encode(['error' => 'Screenshots directory is unavailable.']);
    exit;
}

$responseCacheKey = 'stats:' . hash('sha256', $folderDataJson);
$cachedResponse = getCachedJsonResponse($responseCacheKey, 900);
if ($cachedResponse !== null) {
    echo $cachedResponse;
    exit;
}

$imageDimensionsCacheKey = 'stats:image-dimensions:'
    . hash('sha256', realpath($screenshotsRoot) ?: $screenshotsRoot);
$cachedImageDimensionsJson = getCachedJsonResponse($imageDimensionsCacheKey, 31536000);
$cachedImageDimensions = $cachedImageDimensionsJson !== null
    ? json_decode($cachedImageDimensionsJson, true)
    : [];
if (!is_array($cachedImageDimensions)) {
    $cachedImageDimensions = [];
}

$imageTypes = ['png', 'jpeg', 'jpg', 'gif'];
$stats = [
    'total' => 0,
    'kind' => [
        'sfw' => 0,
        'nsfw' => 0,
        'unclassified' => 0,
    ],
    'sourceFolders' => [],
    'types' => array_fill_keys($imageTypes, 0),
    'resolutions' => [],
];
$imageDimensions = [];

$classificationFolders = [];
foreach ($folderData as $folder => $isSfw) {
    if (is_string($folder) && is_bool($isSfw)) {
        $classificationFolders[str_replace('\\', '/', trim($folder, '/'))] = $isSfw;
    }
}
try {
    foreach (new FilesystemIterator($screenshotsRoot, FilesystemIterator::SKIP_DOTS) as $sourceFolder) {
        if (!$sourceFolder->isDir()) {
            continue;
        }

        $sourceName = $sourceFolder->getFilename();
        $sourcePath = $sourceFolder->getPathname();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourcePath, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $type = strtolower($fileInfo->getExtension());
            if (!isset($stats['types'][$type])) {
                continue;
            }

            $relativePath = str_replace(
                DIRECTORY_SEPARATOR,
                '/',
                substr($fileInfo->getPathname(), strlen($screenshotsRoot) + 1)
            );
            $stats['total']++;
            $stats['types'][$type]++;
            $stats['sourceFolders'][$sourceName] = ($stats['sourceFolders'][$sourceName] ?? 0) + 1;

            $kind = null;
            $directory = substr($relativePath, 0, strrpos($relativePath, '/'));
            while ($directory !== '') {
                if (array_key_exists($directory, $classificationFolders)) {
                    $kind = $classificationFolders[$directory] ? 'sfw' : 'nsfw';
                    break;
                }

                $separator = strrpos($directory, '/');
                $directory = $separator === false ? '' : substr($directory, 0, $separator);
            }
            $stats['kind'][$kind ?? 'unclassified']++;

            $fileMTime = $fileInfo->getMTime();
            $fileSize = $fileInfo->getSize();
            $cachedDimension = $cachedImageDimensions[$relativePath] ?? null;
            $width = null;
            $height = null;
            if (is_array($cachedDimension)
                && ($cachedDimension['mtime'] ?? null) === $fileMTime
                && ($cachedDimension['size'] ?? null) === $fileSize
                && is_int($cachedDimension['width'] ?? null)
                && is_int($cachedDimension['height'] ?? null)
            ) {
                $width = $cachedDimension['width'];
                $height = $cachedDimension['height'];
            } else {
                $imageSize = @getimagesize($fileInfo->getPathname());
                if ($imageSize !== false) {
                    $width = $imageSize[0];
                    $height = $imageSize[1];
                }
            }

            if (is_int($width) && is_int($height)) {
                $imageDimensions[$relativePath] = [
                    'mtime' => $fileMTime,
                    'size' => $fileSize,
                    'width' => $width,
                    'height' => $height,
                ];
                $resolution = $width . 'x' . $height;
            } else {
                $resolution = 'unknown';
            }
            $stats['resolutions'][$resolution] = ($stats['resolutions'][$resolution] ?? 0) + 1;
        }
    }
} catch (UnexpectedValueException $exception) {
    error_log('Unable to scan screenshots directory: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to scan screenshots directory.']);
    exit;
}

ksort($stats['sourceFolders'], SORT_NATURAL | SORT_FLAG_CASE);
ksort($stats['resolutions'], SORT_NATURAL | SORT_FLAG_CASE);

$response = json_encode($stats, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (!is_string($response)) {
    error_log('Unable to encode screenshot statistics: ' . json_last_error_msg());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to encode screenshot statistics.']);
    exit;
}

$imageDimensionsJson = json_encode($imageDimensions, JSON_UNESCAPED_SLASHES);
if (is_string($imageDimensionsJson)) {
    storeJsonResponseCache($imageDimensionsCacheKey, $imageDimensionsJson);
} else {
    error_log('Unable to encode screenshot image dimensions: ' . json_last_error_msg());
}

storeJsonResponseCache($responseCacheKey, $response);
echo $response;
