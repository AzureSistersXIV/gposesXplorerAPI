<?php

require_once __DIR__ . "/thumbimage.class.php";

/**
 * Get a query parameter from the URL.
 *
 * @param string $arg The name of the query parameter.
 * @return string|bool The value of the query parameter or false if not found.
 */
function getQueryParameter(string $arg): string|bool
{
    // Check if the query parameter exists in the URL
    if (isset($_GET) && array_key_exists($arg, $_GET)) {
        return $_GET[$arg];
    }
    return false;
}

function getJsonResponseCacheDirectory(): ?string
{
    static $initialized = false;
    static $cacheDirectory = null;

    if ($initialized) {
        return $cacheDirectory;
    }

    $initialized = true;
    $cacheUid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
    $cacheDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR
        . 'gposesxplorerapi-' . $cacheUid . '-' . hash('sha256', realpath(__DIR__) ?: __DIR__);

    if (!is_dir($cacheDirectory)) {
        $created = @mkdir($cacheDirectory, 0700, true);
        if (!$created && !is_dir($cacheDirectory)) {
            error_log("Unable to create JSON response cache directory: {$cacheDirectory}");
            $cacheDirectory = null;
            return null;
        }
    }

    $cachePermissions = @fileperms($cacheDirectory);
    $cacheOwner = @fileowner($cacheDirectory);
    if (is_link($cacheDirectory)
        || $cacheOwner !== $cacheUid
        || $cachePermissions === false
        || (($cachePermissions & 0077) !== 0 && !@chmod($cacheDirectory, 0700))
        || !is_writable($cacheDirectory)
    ) {
        error_log("JSON response cache directory is not securely writable: {$cacheDirectory}");
        $cacheDirectory = null;
    }

    return $cacheDirectory;
}

function getDefaultJsonResponseCacheTtl(): int
{
    $environment = getenv('APP_ENV');
    if ($environment === false && isset($_SERVER['APP_ENV'])) {
        $environment = $_SERVER['APP_ENV'];
    }

    $environment = strtolower(trim((string)$environment));
    if (in_array($environment, ['local', 'dev', 'development'], true)) {
        return 1;
    }
    if (in_array($environment, ['prod', 'production'], true)) {
        return 900;
    }

    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    $hostname = parse_url('http://' . $host, PHP_URL_HOST);
    if (PHP_SAPI === 'cli-server' || in_array($hostname, ['localhost', '127.0.0.1', '::1'], true)) {
        return 1;
    }

    return 900;
}

function getCachedJsonResponse(string $key, ?int $ttl = null): ?string
{
    $ttl ??= getDefaultJsonResponseCacheTtl();

    $cacheDirectory = getJsonResponseCacheDirectory();
    if ($cacheDirectory === null) {
        return null;
    }

    $cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    if (!is_file($cacheFile)) {
        return null;
    }

    $cacheTime = @filemtime($cacheFile);
    if ($cacheTime === false || $cacheTime > time() || $cacheTime <= time() - $ttl) {
        return null;
    }

    $cachedResponse = @file_get_contents($cacheFile);
    if ($cachedResponse !== false && is_array(json_decode($cachedResponse, true))) {
        return $cachedResponse;
    }

    error_log("Unable to read valid JSON response cache: {$cacheFile}");
    return null;
}

function storeJsonResponseCache(string $key, string $response): void
{
    $cacheDirectory = getJsonResponseCacheDirectory();
    if ($cacheDirectory === null) {
        return;
    }

    $cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    $temporaryCacheFile = @tempnam($cacheDirectory, 'response-');
    if ($temporaryCacheFile !== false && dirname($temporaryCacheFile) !== $cacheDirectory) {
        @unlink($temporaryCacheFile);
        $temporaryCacheFile = false;
    }

    if ($temporaryCacheFile === false) {
        error_log("Unable to create temporary JSON response cache file in: {$cacheDirectory}");
        return;
    }

    if (@file_put_contents($temporaryCacheFile, $response, LOCK_EX) === false
        || !@rename($temporaryCacheFile, $cacheFile)
    ) {
        error_log("Unable to write JSON response cache file: {$cacheFile}");
        @unlink($temporaryCacheFile);
    }
}

/**
 * Get a form parameter from POST data or JSON input.
 *
 * @param string $arg The name of the form parameter.
 * @return mixed The value of the form parameter or false if not found.
 */
function getFormParameter(string $arg): mixed
{
    // Check if the form parameter exists in POST data
    if (isset($_POST) && array_key_exists($arg, $_POST)) {
        return $_POST[$arg];
    }

    // Read the raw input data
    $input = file_get_contents('php://input');
    // Decode the JSON input data
    $data = json_decode($input, true);
    // Check if the form parameter exists in the JSON input data
    if ($data !== null && array_key_exists($arg, $data)) {
        return $data[$arg];
    }

    return false;
}

/**
 * Resolve a user-provided relative directory without allowing path traversal.
 *
 * @return string|null A normalized relative path, or null when it is unsafe.
 */
function getSafeRelativeDirectory(string $relativeDirectory): ?string
{
    $relativeDirectory = str_replace('\\', '/', $relativeDirectory);
    if ($relativeDirectory === ''
        || str_contains($relativeDirectory, "\0")
        || str_starts_with($relativeDirectory, '/')
        || preg_match('/^[A-Za-z]:/', $relativeDirectory)
    ) {
        return null;
    }

    $segments = explode('/', $relativeDirectory);
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return null;
        }
    }

    return implode('/', $segments);
}

/**
 * Resolve a safe directory beneath a fixed API root.
 */
function resolveSafeDirectory(string $rootDirectory, string $relativeDirectory): ?string
{
    $relativeDirectory = getSafeRelativeDirectory($relativeDirectory);
    if ($relativeDirectory === null) {
        return null;
    }

    $rootRealPath = realpath($rootDirectory);
    $candidateRealPath = realpath(rtrim($rootDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory));
    if ($rootRealPath === false || $candidateRealPath === false || !is_dir($candidateRealPath)) {
        return null;
    }

    $rootPrefix = rtrim($rootRealPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if ($candidateRealPath !== $rootRealPath && !str_starts_with($candidateRealPath, $rootPrefix)) {
        return null;
    }

    return $candidateRealPath;
}

/**
 * Scan the screenshots directory and return all sources (folders and subfolders).
 *
 * @param string $screenshotsDir The path to the screenshots directory.
 * @return array List of folder paths (e.g., "mainfolder/subfolder" or "mainfolder").
 */
function getSources(string $screenshotsDir): array
{
    // Get all directories in the screenshots directory, excluding '.' and '..'
    $mainFolders = array_filter(
        scandir($screenshotsDir),
        function ($item) use ($screenshotsDir) {
            $path = "{$screenshotsDir}/{$item}";
            return $item !== '.' && $item !== '..' && is_dir($path);
        }
    );

    $resultFolders = [];

    foreach ($mainFolders as $folder) {
        $folderPath = "{$screenshotsDir}/{$folder}";
        // Get all subdirectories in the current main folder
        $subFolders = array_filter(
            scandir($folderPath),
            function ($item) use ($folderPath) {
                $subPath = "{$folderPath}/{$item}";
                return $item !== '.' && $item !== '..' && is_dir($subPath);
            }
        );

        if (!empty($subFolders)) {
            // Add each subfolder as "mainfolder/subfolder"
            foreach ($subFolders as $subfolder) {
                $resultFolders[] = "{$folder}/{$subfolder}";
            }
        } else {
            // If no subfolders, add the main folder itself
            $resultFolders[] = $folder;
        }
    }
    return $resultFolders;
}

/**
 * Get the full paths for a screenshot and its thumbnail, creating the thumbnail if needed.
 *
 * @param string $screenshot The relative path to the screenshot.
 * @return array Array with [screenshot path, thumbnail path].
 * @throws Exception If the screenshot does not exist or its thumbnail cannot be created.
 */
function getFullPaths(string $screenshot): array
{
    // Set error reporting settings
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', '../logs/error.log');

    $host = "../";
    $screenPath = $screenshot;
    $thumbPath = str_replace("screenshots/", "thumbnails/", $screenshot);

    // Check if the screenshot file exists
    if (!file_exists("../" . $screenPath)) {
        throw new Exception("Artwork link not found: {$screenPath}");
    }

    $fullThumbnailPath = "../" . $thumbPath;
    $thumbnailDirectory = dirname($fullThumbnailPath);
    if (!is_dir($thumbnailDirectory)
        && !mkdir($thumbnailDirectory, 0755, true)
        && !is_dir($thumbnailDirectory)
    ) {
        throw new RuntimeException("Unable to create thumbnail directory: {$thumbnailDirectory}");
    }

    clearstatcache(true, $fullThumbnailPath);
    $thumbnailSize = is_file($fullThumbnailPath) ? filesize($fullThumbnailPath) : false;
    if ($thumbnailSize === false || $thumbnailSize === 0) {
        if (file_exists($fullThumbnailPath) && !unlink($fullThumbnailPath)) {
            throw new RuntimeException("Unable to remove invalid thumbnail: {$fullThumbnailPath}");
        }

        $objThumbImage = new ThumbImage($host . $screenPath);
        $objThumbImage->createThumb($host . $thumbPath, 300);
    }

    return [$host . $screenPath, $host . $thumbPath];
}

/**
 * Recursively explore a directory and return all image files.
 * Optionally remove unwanted files/directories.
 *
 * @param string $path The directory path to explore.
 * @param bool $remove Whether to remove unwanted files/directories.
 * @return array List of image file paths.
 * @throws Exception If the path is not a directory.
 */
function explorePath(string $path, bool $remove = false): array
{
    if (!is_dir($path)) {
        throw new Exception("The path provided is not a directory: " . $path);
    }

    $explored = [];
    // Get the list of files in the directory, excluding "." and ".."
    $files = array_filter(@scandir($path), function ($file) {
        return $file !== "." && $file !== "..";
    });

    // Files to remove.
    $toRemove = ["desktop.ini", "Thumbs.db", "@eaDir"];

    foreach ($files as $key => $file) {
        // Check if the file should be removed
        if (in_array($file, $toRemove) && $remove) {
            if (is_dir($path . "/" . $file)) {
                // Remove the directory and its contents
                system('rm -rf -- ' . escapeshellarg($path . "/" . $file), $retval);
            } else {
                // Remove the file
                unlink($path . "/" . $file);
            }
        } else {
            // Get the file extension
            $extension = pathinfo($file, PATHINFO_EXTENSION);

            if (!empty($extension)) {
                if (in_array(strtolower($extension), ["png", "jpg", "jpeg", "gif", "webp", "bmp"])) {
                    // If it's an image file, add to the result
                    $explored[] = $path . "/" . $file;
                }
            } else {
                // If the file has no extension, explore it as a directory
                unset($files[$key]);
                $explored = array_merge($explored, explorePath($path . "/" . $file, $remove));
            }
        }
    }

    return $explored;
}

/**
 * Find the lexicographically first image in a directory tree.
 *
 * @param string $path The directory path to explore.
 * @param bool $remove Whether to remove unwanted files/directories.
 * @return string|null The first image path, or null if none exists.
 * @throws Exception If the path is not a directory or cannot be read.
 */
function getFirstImage(string $path, bool $remove = false): ?string
{
    static $imageExtensions = [
        'png' => true,
        'jpg' => true,
        'jpeg' => true,
        'gif' => true,
        'webp' => true,
        'bmp' => true,
    ];

    if (!is_dir($path)) {
        throw new Exception("The path provided is not a directory: " . $path);
    }

    $files = scandir($path);
    if ($files === false) {
        throw new Exception("Unable to read directory: " . $path);
    }

    $firstImage = null;
    $toRemove = ["desktop.ini", "Thumbs.db", "@eaDir"];

    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }

        $filePath = $path . '/' . $file;
        if ($remove && in_array($file, $toRemove, true)) {
            if (is_dir($filePath)) {
                system('rm -rf -- ' . escapeshellarg($filePath), $retval);
                if ($retval !== 0) {
                    error_log("Unable to remove unwanted directory: {$filePath}");
                }
            } elseif (!unlink($filePath)) {
                error_log("Unable to remove unwanted file: {$filePath}");
            }
            continue;
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($extension !== '') {
            if (isset($imageExtensions[$extension])
                && ($firstImage === null || strcmp($filePath, $firstImage) < 0)
            ) {
                $firstImage = $filePath;
            }
            continue;
        }

        $nestedFirstImage = getFirstImage($filePath, $remove);
        if ($nestedFirstImage !== null
            && ($firstImage === null || strcmp($nestedFirstImage, $firstImage) < 0)
        ) {
            $firstImage = $nestedFirstImage;
        }
    }

    return $firstImage;
}

/**
 * Get the relative folder path from a file path.
 *
 * @param string $file The full file path.
 * @param string $folderName The folder name.
 * @param string $fileName The file name.
 * @return string The relative folder path.
 */
function getRelativeFolderPath($file, $folderName, $fileName)
{
    // 15 = strlen("../screenshots/")
    return substr($file, 15, -strlen($folderName . '/' . $fileName));
}

/**
 * Add folder info to $orderedFiles if not already present.
 * Includes preview image if available.
 *
 * @param array &$orderedFiles The array to add to.
 * @param string $folderName The folder name.
 * @param int $modTime The modification time.
 * @param string $relativeFolder The relative folder path.
 * @param string $preview The preview image filename.
 */
function addFolderIfNotExists(
    &$orderedFiles,
    $folderName,
    $modTime,
    $relativeFolder,
    $preview,
    array &$folderIndexes = [],
    array &$thumbnailDirCache = []
)
{
    $folderPath = rtrim($relativeFolder, '/');

    $tempName = (!in_array($folderName, ['1.SFW', '2.NSFW'])) ? $folderName : basename($folderPath);
    $candidateKey = $tempName . "\0" . $folderPath;

    if (!$folderIndexes && $orderedFiles) {
        foreach ($orderedFiles as $index => $item) {
            $existingKey = $item['name'] . "\0" . $item['folder'];
            $folderIndexes[$existingKey] = [
                'index' => $index,
                'mtime' => strtotime($item['modTime']),
            ];
        }
    }

    if (isset($folderIndexes[$candidateKey])) {
        $index = $folderIndexes[$candidateKey]['index'];
        if ($modTime > $folderIndexes[$candidateKey]['mtime']) {
            $folderIndexes[$candidateKey]['mtime'] = $modTime;
            $formattedModTime = date('Y-m-d H:i:s', $modTime);
            $orderedFiles[$index]['modTime'] = $formattedModTime;
            $thumbnailDir = "{$folderPath}/{$folderName}";
            if (!array_key_exists($thumbnailDir, $thumbnailDirCache)) {
                $thumbnailDirCache[$thumbnailDir] = is_dir("../thumbnails/{$thumbnailDir}");
            }
            $orderedFiles[$index]['preview'] = $thumbnailDirCache[$thumbnailDir]
                ? "thumbnails/{$thumbnailDir}/{$preview}"
                : "./assets/img/folder.png";
        }
        return;
    }

    $formattedModTime = date('Y-m-d H:i:s', $modTime);
    $thumbnailDir = "{$folderPath}/{$folderName}";
    if (!array_key_exists($thumbnailDir, $thumbnailDirCache)) {
        $thumbnailDirCache[$thumbnailDir] = is_dir("../thumbnails/{$thumbnailDir}");
    }

    $folderIndexes[$candidateKey] = [
        'index' => count($orderedFiles),
        'mtime' => $modTime,
    ];
    $orderedFiles[] = [
        'name' => $tempName,
        'modTime' => $formattedModTime,
        'folder' => $folderPath === $tempName ? "{$folderPath}/{$folderName}" : $folderPath,
        // Use folder preview if exists, otherwise fallback to default image
        'preview' => $thumbnailDirCache[$thumbnailDir]
            ? "thumbnails/{$thumbnailDir}/{$preview}"
            : "./assets/img/folder.png"
    ];
}

/**
 * Add file info to $orderedFiles.
 *
 * @param array &$orderedFiles The array to add to.
 * @param string $fileName The file name.
 * @param int $modTime The modification time.
 * @param string $relativeFolder The relative folder path.
 */
function addFile(&$orderedFiles, $fileName, $modTime, $relativeFolder)
{
    $orderedFiles[] = [
        'name' => $fileName,
        'modTime' => date('Y-m-d H:i:s', $modTime),
        'folder' => $relativeFolder,
    ];
}

/**
 * Yield image filenames contained directly in a directory.
 *
 * @param string $dirPath The directory to scan.
 * @return Generator<string>
 */
function getZipImageFiles(string $dirPath): Generator
{
    static $imageExtensions = [
        'jpg' => true,
        'jpeg' => true,
        'png' => true,
        'gif' => true,
        'bmp' => true,
        'webp' => true,
    ];

    foreach (new FilesystemIterator($dirPath, FilesystemIterator::SKIP_DOTS) as $fileInfo) {
        if ($fileInfo->isFile() && isset($imageExtensions[strtolower($fileInfo->getExtension())])) {
            yield $fileInfo->getFilename();
        }
    }
}

function createZip($dirPath, $zipPath, $zipFullPath)
{
    // Check if the source directory exists; if not, return a 404 error
    if (!is_dir($dirPath)) {
        http_response_code(404);
        echo json_encode(['error' => 'Directory not found.']);
        exit;
    }

    // Ensure the output directory for the zip file exists; create it if it doesn't
    if (!is_dir($zipPath)) {
        mkdir($zipPath, 0777, true);
    }

    // Create a new ZipArchive instance
    $zip = new ZipArchive();

    // Attempt to open (create/overwrite) the zip file; return 500 error if it fails
    if ($zip->open($zipFullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        echo json_encode(['error' => "Cannot create ZIP at $zipFullPath"]);
        exit;
    }

    foreach (getZipImageFiles($dirPath) as $file) {
        $filePath = $dirPath . DIRECTORY_SEPARATOR . $file;
        $zip->addFile($filePath, $file);
    }

    // Close the zip archive to finalize it
    return $zip->close();
}

function updateZipIfNeeded($dirPath, $zipPath, $zipFullPath)
{

    if (!file_exists($zipFullPath)) {
        http_response_code(404);
        echo json_encode(['error' => 'No ZIP file found.']);
        exit;
    }

    $zip = new ZipArchive();

    if ($zip->open($zipFullPath) === TRUE) {

        $sourceFileCount = 0;
        foreach (getZipImageFiles($dirPath) as $file) {
            $sourceFileCount++;
        }

        if ($zip->numFiles != $sourceFileCount) {
            unlink($zipFullPath);
            return createZip($dirPath, $zipPath, $zipFullPath);
        } else {
            return true;
        }

    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to open ZIP file.']);
        exit;
    }
}