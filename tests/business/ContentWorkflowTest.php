<?php

use PHPUnit\Framework\TestCase;

final class ContentWorkflowTest extends TestCase
{
    private static ?int $serverPid = null;
    private const BASE_URL = 'http://127.0.0.1:18766';

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:18766 -t ' . escapeshellarg($root),
            [
                0 => ['pipe', 'r'],
                1 => ['file', '/tmp/gposes-business-test.log', 'a'],
                2 => ['file', '/tmp/gposes-business-test.log', 'a'],
            ],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start PHP test server.');
        }
        $status = proc_get_status($process);
        self::$serverPid = $status['pid'];
        for ($attempt = 0; $attempt < 30; $attempt++) {
            if (@file_get_contents(self::BASE_URL . '/api/sources.php') !== false) {
                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('PHP test server did not become ready.');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$serverPid !== null) {
            @exec('kill ' . (int)self::$serverPid);
            self::$serverPid = null;
        }
    }

    private function getJson(string $path): array
    {
        $body = file_get_contents(self::BASE_URL . $path);
        $this->assertNotFalse($body);
        $json = json_decode($body, true);
        $this->assertIsArray($json);
        return $json;
    }

    public function testSfwAndNsfwSourcesAreMutuallyExclusive(): void
    {
        $sfw = $this->getJson('/api/sources.php?isNsfw=false');
        $nsfw = $this->getJson('/api/sources.php?isNsfw=true');

        $this->assertNotEmpty($sfw);
        $this->assertNotEmpty($nsfw);
        $this->assertSame([], array_intersect(array_keys($sfw), array_keys($nsfw)));
    }

    public function testSfwSourceCanBeExpandedToFolders(): void
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => json_encode(['source' => 'Gifts']),
                'ignore_errors' => true,
            ],
        ]);
        $body = file_get_contents(self::BASE_URL . '/api/folders.php', false, $context);
        $this->assertNotFalse($body);
        $folders = json_decode($body, true);
        $this->assertIsArray($folders);
        $this->assertContains('1.SFW', array_keys($folders));
        $this->assertContains('2.NSFW', array_keys($folders));
    }

    public function testLatestEndpointGroupAndFileModesAgreeOnData(): void
    {
        $grouped = $this->getJson('/api/last.php?isNsfw=all&folder=true');
        $files = $this->getJson('/api/last.php?isNsfw=all&folder=false');

        $this->assertNotEmpty($grouped);
        $this->assertNotEmpty($files);
        foreach ($grouped as $folder) {
            $this->assertArrayHasKey('name', $folder);
            $this->assertArrayHasKey('folder', $folder);
            $this->assertArrayHasKey('preview', $folder);
        }
        foreach ($files as $file) {
            $this->assertArrayHasKey('name', $file);
            $this->assertArrayHasKey('folder', $file);
            $this->assertArrayHasKey('modTime', $file);
        }
    }
}
