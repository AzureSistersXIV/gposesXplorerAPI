<?php

if (getenv('CI') !== 'true') {
    throw new RuntimeException('CI fixtures may only be prepared in a CI environment.');
}

$repositoryRoot = dirname(__DIR__);
$screenshotRoot = $repositoryRoot . '/screenshots/Gifts';
$fixtureFiles = [
    $screenshotRoot . '/1.SFW/CI Fixture/ci-alpha.png',
    $screenshotRoot . '/2.NSFW/CI Fixture/ci-beta.png',
];

foreach ($fixtureFiles as $fixtureFile) {
    $directory = dirname($fixtureFile);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException("Unable to create CI fixture directory: {$directory}");
    }

    if (file_put_contents($fixtureFile, 'CI test fixture') === false) {
        throw new RuntimeException("Unable to create CI fixture file: {$fixtureFile}");
    }
}

$folderConfiguration = [
    'Gifts/1.SFW' => true,
    'Gifts/2.NSFW' => false,
];
$configurationPath = $repositoryRoot . '/api/sfw.json';
if (file_put_contents($configurationPath, json_encode($folderConfiguration, JSON_UNESCAPED_SLASHES)) === false) {
    throw new RuntimeException("Unable to write CI folder configuration: {$configurationPath}");
}
