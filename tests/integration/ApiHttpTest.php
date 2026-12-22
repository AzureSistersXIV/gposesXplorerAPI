<?php

use PHPUnit\Framework\TestCase;

final class ApiHttpTest extends TestCase
{
    private static ?int $serverPid = null;
    private const BASE_URL = 'http://127.0.0.1:18765';

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $command = escapeshellarg(PHP_BINARY)
            . ' -S 127.0.0.1:18765 -t '
            . escapeshellarg($root);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', '/tmp/gposes-api-test.log', 'a'],
            2 => ['file', '/tmp/gposes-api-test.log', 'a'],
        ];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start PHP test server.');
        }
        $status = proc_get_status($process);
        self::$serverPid = $status['pid'];

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $probe = @file_get_contents(self::BASE_URL . '/api/stats.php');
            if ($probe !== false) {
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

    private function request(string $path, array $options = []): array
    {
        $context = stream_context_create([
            'http' => array_merge([
                'method' => 'GET',
                'ignore_errors' => true,
                'timeout' => 10,
            ], $options),
        ]);
        $body = @file_get_contents(self::BASE_URL . $path, false, $context);
        $status = 200;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
                $status = (int)$matches[1];
            }
        }
        return [$status, $body === false ? null : $body];
    }

    public function testSourcesEndpointReturnsJson(): void
    {
        [$status, $body] = $this->request('/api/sources.php');
        $this->assertSame(200, $status);
        $this->assertIsArray(json_decode($body, true));
    }

    public function testFoldersEndpointValidatesRequiredSource(): void
    {
        [$status, $body] = $this->request('/api/folders.php', [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => '{}',
        ]);
        $this->assertSame(400, $status);
        $this->assertSame('Source directory is required.', json_decode($body, true)['error']);
    }

    public function testFoldersEndpointReturnsExistingFolder(): void
    {
        [$status, $body] = $this->request('/api/folders.php', [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode(['source' => 'Gifts']),
        ]);
        $this->assertSame(200, $status);
        $this->assertIsArray(json_decode($body, true));
    }

    public function testStatsEndpointShape(): void
    {
        [$status, $body] = $this->request('/api/stats.php');
        $json = json_decode($body, true);

        $this->assertSame(200, $status);
        $this->assertArrayHasKey('total', $json);
        $this->assertArrayHasKey('kind', $json);
        $this->assertArrayHasKey('sourceFolders', $json);
        $this->assertArrayHasKey('types', $json);
        $this->assertArrayHasKey('resolutions', $json);
    }

    public function testThumbnailsEndpointValidatesSource(): void
    {
        [$status, $body] = $this->request('/api/thumbnails.php', [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode(['source' => 'missing']),
        ]);
        $this->assertSame(404, $status);
        $this->assertSame('Directory not found.', json_decode($body, true)['error']);
    }

    public function testLastEndpointSupportsAllFilter(): void
    {
        [$status, $body] = $this->request('/api/last.php?isNsfw=all');
        $this->assertSame(200, $status);
        $this->assertIsArray(json_decode($body, true));
    }
}
