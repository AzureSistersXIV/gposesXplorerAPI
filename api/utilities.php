<?php

require_once "./thumbimage.class.php";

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
 * Resolve a user-provided directory without allowing paths outside a trusted root.
 */
function resolveSafeDirectory(string $root, mixed $relativeDir): string|false
{
    if (!is_string($relativeDir) || $relativeDir === '' || str_contains($relativeDir, "\0")) {
        return false;
    }

    if (str_contains($relativeDir, '\\') || str_starts_with($relativeDir, '/')) {
        return false;
    }

    $segments = explode('/', $relativeDir);
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }

    $base = realpath($root);
    if ($base === false) {
        return false;
    }

    $resolved = realpath(rtrim($root, '/') . '/' . $relativeDir);
    if ($resolved === false || !is_dir($resolved)) {
        return false;
    }

    if ($resolved !== $base && !str_starts_with($resolved, $base . DIRECTORY_SEPARATOR)) {
        return false;
    }

    return $resolved;
}

/**
 * Scan the screenshots directory and return all sources (folders and subfolders).
 *
 * @param string $screenshotsDir The path to the screenshots directory.
 * @return array List of folder paths (e.g., "mainfolder/subfolder" or "mainfolder").
 */
function getSources(string $screenshotsDir): array
{
    $base = realpath($screenshotsDir);
    if ($base === false) {
        return [];
    }

    $resultFolders = [];
    $walk = function (string $directory) use (&$walk, &$resultFolders, $base): void {
        $hasDirectImages = false;

        foreach (scandir($directory) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_file($path)) {
                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'], true)) {
                    $hasDirectImages = true;
                }
            } elseif (is_dir($path) && !is_link($path)) {
                $walk($path);
            }
        }

        if ($hasDirectImages) {
            $relative = str_replace($base . DIRECTORY_SEPARATOR, '', realpath($directory));
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $resultFolders[] = $relative;
        }
    };

    $walk($base);
    return array_values(array_unique($resultFolders));
}

/**
 * Get the full paths for a screenshot and its thumbnail, creating the thumbnail if needed.
 *
 * @param string $screenshot The relative path to the screenshot.
 * @return array Array with [screenshot path, thumbnail path].
 * @throws Exception If the screenshot does not exist.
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
        throw new Exception("Artwork link not found: " . $screenPath);
    }

    $dirPath = "";
    // Split the thumbnail path into directories and create them if needed
    $words = explode("/", "../" . $thumbPath);
    foreach ($words as $key => $word) {
        $dirPath .= $word . ($key < count($words) - 1 ? "/" : "");
        // Create the directory if it does not exist
        if (!is_dir($dirPath) && $key < count($words) - 1) {
            mkdir($dirPath, 0755, false);
        }
    }

    // Check if the thumbnail file exists, create it if not
    if (!file_exists("../" . $thumbPath)) {
        $lockPath = "../" . $thumbPath . ".lock";
        $lock = fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new Exception("Unable to lock thumbnail creation: " . $thumbPath);
        }

        if (file_exists("../" . $thumbPath)) {
            flock($lock, LOCK_UN);
            fclose($lock);
            return [$host . $screenPath, $host . $thumbPath];
        }

        // Create the directory for the thumbnail if it does not exist
        $temp = explode("/", $thumbPath);
        unset($temp[count($temp) - 1]);
        $temp = "../" . implode("/", $temp);
        if (!is_dir($temp))
            mkdir($temp, 0777, false);

        // Create the thumbnail image
        $objThumbImage = new ThumbImage($host . $screenPath);
        $objThumbImage->createThumb($host . $thumbPath, 300);
        if (!file_exists("../" . $thumbPath)) {
            flock($lock, LOCK_UN);
            fclose($lock);
            throw new Exception("Unable to create thumbnail: " . $thumbPath);
        }

        flock($lock, LOCK_UN);
        fclose($lock);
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
        if (in_array($file, $toRemove, true)) {
            continue;
        }

        $itemPath = $path . "/" . $file;
        $extension = pathinfo($file, PATHINFO_EXTENSION);

        if (is_file($itemPath) && in_array(strtolower($extension), ["png", "jpg", "jpeg", "gif", "webp", "bmp"], true)) {
            $explored[] = $itemPath;
        } elseif (is_dir($itemPath) && !is_link($itemPath)) {
            $explored = array_merge($explored, explorePath($itemPath, false));
        }
    }

    return $explored;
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
    $base = realpath("../screenshots");
    if ($base === false) {
        return '';
    }

    $relative = str_replace($base . DIRECTORY_SEPARATOR, '', realpath(dirname($file)));
    $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
    $parts = explode('/', $relative);
    array_pop($parts);
    return implode('/', $parts) . '/';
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
function addFolderIfNotExists(&$orderedFiles, $folderName, $modTime, $relativeFolder, $preview)
{
    $folderPath = substr($relativeFolder, 0, -1);
    $thumbnailRelative = trim($folderPath . '/' . $folderName, '/');
    $thumbnailDir = "../thumbnails/" . $thumbnailRelative;
    $thumbnailPreview = $thumbnailDir . "/" . $preview;
    $previewUrl = is_file($thumbnailPreview)
        ? "thumbnails/" . $thumbnailRelative . "/" . $preview
        : "./assets/img/folder.png";

    $tempName = (!in_array($folderName, ['1.SFW', '2.NSFW'])) ? $folderName : basename($folderPath);

    foreach ($orderedFiles as &$item) {
        if ($item['name'] === $tempName && $item['folder'] === $folderPath) {
            // If the new modTime is more recent, update modTime and preview
            if (strtotime($item['modTime']) < $modTime) {
                $item['modTime'] = date('Y-m-d H:i:s', $modTime);
                $item['preview'] = $previewUrl;
            }
            return;
        }
    }
    unset($item);

    $orderedFiles[] = [
        'name' => $tempName,
        'modTime' => date('Y-m-d H:i:s', $modTime),
        'folder' => $folderPath === $tempName ? "{$folderPath}/{$folderName}" : $folderPath,
        // Use folder preview if exists, otherwise fallback to default image
        'preview' => $previewUrl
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

function getSourceImageFiles(string $dirPath): array
{
    $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
    $files = [];
    $base = rtrim(realpath($dirPath), DIRECTORY_SEPARATOR);

    $walk = function (string $directory) use (&$walk, &$files, $base, $imageExtensions): void {
        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $filePath = $directory . DIRECTORY_SEPARATOR . $file;
            if (is_file($filePath) && !is_link($filePath)) {
                $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                if (in_array($extension, $imageExtensions, true)) {
                    $relativeName = str_replace($base . DIRECTORY_SEPARATOR, '', $filePath);
                    $relativeName = str_replace(DIRECTORY_SEPARATOR, '/', $relativeName);
                    $files[$relativeName] = $filePath;
                }
            } elseif (is_dir($filePath) && !is_link($filePath)) {
                $walk($filePath);
            }
        }
    };

    $walk($base);

    ksort($files, SORT_STRING);
    return $files;
}

function zipMatchesSourceFiles(string $dirPath, string $zipFullPath): bool
{
    if (!file_exists($zipFullPath)) {
        return false;
    }

    $sourceFiles = getSourceImageFiles($dirPath);
    $zip = new ZipArchive();
    if ($zip->open($zipFullPath) !== true) {
        $zip->close();
        return false;
    }
    if ($zip->numFiles !== count($sourceFiles)) {
        $zip->close();
        return false;
    }

    $archiveNames = [];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $entry = $zip->statIndex($index);
        if ($entry === false) {
            $zip->close();
            return false;
        }
        $archiveNames[$entry['name']] = $entry['size'];
    }

    ksort($archiveNames, SORT_STRING);
    foreach ($sourceFiles as $name => $filePath) {
        if (!array_key_exists($name, $archiveNames)) {
            $zip->close();
            return false;
        }

        $sourceSize = filesize($filePath);
        $stream = $zip->getStream($name);
        if ($sourceSize !== $archiveNames[$name] || $stream === false) {
            $zip->close();
            return false;
        }
        $archiveHash = hash_init('sha256');
        while (!feof($stream)) {
            hash_update($archiveHash, fread($stream, 1024 * 1024));
        }
        fclose($stream);
        if (hash_file('sha256', $filePath) !== hash_final($archiveHash)) {
            $zip->close();
            return false;
        }
    }

    $zip->close();
    return true;
}

function createZipLocked(string $dirPath, string $zipFullPath): bool
{
    $tempZipPath = tempnam(dirname($zipFullPath), '.zip-');
    if ($tempZipPath === false) {
        return false;
    }

    $zip = new ZipArchive();
    if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        unlink($tempZipPath);
        return false;
    }

    foreach (getSourceImageFiles($dirPath) as $name => $filePath) {
        if (!$zip->addFile($filePath, $name)) {
            $zip->close();
            unlink($tempZipPath);
            return false;
        }
    }

    if (!$zip->close()) {
        unlink($tempZipPath);
        return false;
    }

    if (!rename($tempZipPath, $zipFullPath)) {
        unlink($tempZipPath);
        return false;
    }

    return true;
}

function createZip($dirPath, $zipPath, $zipFullPath)
{
    // Check if the source directory exists; if not, return a 404 error
    if (!is_dir($dirPath)) {
        http_response_code(404);
        echo json_encode(['error' => 'Directory not found.']);
        exit;
    }

    if (!is_dir($zipPath) && !mkdir($zipPath, 0777, true) && !is_dir($zipPath)) {
        http_response_code(500);
        echo json_encode(['error' => "Cannot create ZIP directory"]);
        exit;
    }

    $lock = fopen($zipFullPath . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        http_response_code(500);
        echo json_encode(['error' => "Cannot lock ZIP archive"]);
        exit;
    }

    $result = createZipLocked($dirPath, $zipFullPath);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}

function updateZipIfNeeded($dirPath, $zipPath, $zipFullPath)
{
    if (!is_dir($zipPath) && !mkdir($zipPath, 0777, true) && !is_dir($zipPath)) {
        http_response_code(500);
        echo json_encode(['error' => "Cannot create ZIP directory"]);
        exit;
    }

    $lock = fopen($zipFullPath . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        http_response_code(500);
        echo json_encode(['error' => "Cannot lock ZIP archive"]);
        exit;
    }

    $needsRebuild = !zipMatchesSourceFiles($dirPath, $zipFullPath);
    $result = $needsRebuild ? createZipLocked($dirPath, $zipFullPath) : true;

    flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}