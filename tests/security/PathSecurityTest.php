<?php

use PHPUnit\Framework\TestCase;

final class PathSecurityTest extends TestCase
{
    private static ?int $serverPid = null;
    private const BASE_URL = 'http://127.0.0.1:18767';

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:18767 -t ' . escapeshellarg($root),
            [
                0 => ['pipe', 'r'],
                1 => ['file', '/tmp/gposes-security-test.log', 'a'],
                2 => ['file', '/tmp/gposes-security-test.log', 'a'],
            ],
            $pipes
        );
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

    private function request(string $path, array $post = null): array
    {
        $options = ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true, 'timeout' => 10];
        if ($post !== null) {
            $options['header'] = "Content-Type: application/json\r\n";
            $options['content'] = json_encode($post);
        }
        $context = stream_context_create(['http' => $options]);
        $body = @file_get_contents(self::BASE_URL . $path, false, $context);
        $status = 200;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
                $status = (int)$matches[1];
            }
        }
        return [$status, $body];
    }

    public function testTraversalIsRejectedByFolderEndpoint(): void
    {
        [$status] = $this->request('/api/folders.php', ['source' => '../README.md']);
        $this->assertSame(400, $status);
    }

    public function testEncodedTraversalIsRejectedByThumbnailEndpoint(): void
    {
        [$status] = $this->request('/api/thumbnails.php', ['source' => '..%2F..%2FREADME.md']);
        $this->assertContains($status, [400, 404]);
    }

    public function testTraversalIsRejectedByZipEndpoints(): void
    {
        [$downloadStatus] = $this->request('/api/download.php?folder=../README.md');
        [$zipStatus] = $this->request('/api/zip.php?folder=../README.md');

        $this->assertSame(400, $downloadStatus);
        $this->assertSame(400, $zipStatus);
    }

    public function testResponseDoesNotExposeServerErrorsForMissingDirectory(): void
    {
        [$status, $body] = $this->request('/api/thumbnails.php', ['source' => 'missing']);
        $this->assertSame(404, $status);
        $this->assertStringNotContainsString('Warning', $body);
        $this->assertStringNotContainsString('Fatal', $body);
    }
}
