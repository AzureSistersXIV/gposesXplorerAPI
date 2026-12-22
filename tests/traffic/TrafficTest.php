<?php

use PHPUnit\Framework\TestCase;

final class TrafficTest extends TestCase
{
    private static ?int $serverPid = null;
    private const BASE_URL = 'http://127.0.0.1:18769';

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:18769 -t ' . escapeshellarg($root),
            [
                0 => ['pipe', 'r'],
                1 => ['file', '/tmp/gposes-traffic-test.log', 'a'],
                2 => ['file', '/tmp/gposes-traffic-test.log', 'a'],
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

    public function testConcurrentStyleSequentialTrafficReturnsSuccessfulResponses(): void
    {
        $paths = [
            '/api/sources.php',
            '/api/stats.php',
            '/api/last.php?isNsfw=all',
            '/api/sources.php?isNsfw=true',
        ];
        $successes = 0;

        for ($request = 0; $request < 40; $request++) {
            $path = $paths[$request % count($paths)];
            $body = @file_get_contents(self::BASE_URL . $path);
            if ($body !== false) {
                $successes++;
            }
        }

        $this->assertSame(40, $successes, 'Expected every traffic request to succeed.');
    }

    public function testMalformedTrafficDoesNotCrashServer(): void
    {
        for ($request = 0; $request < 20; $request++) {
            $body = @file_get_contents(
                self::BASE_URL . '/api/folders.php',
                false,
                stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => "Content-Type: application/json\r\n",
                        'content' => json_encode(['source' => str_repeat('../', $request)]),
                        'ignore_errors' => true,
                    ],
                ])
            );
            $this->assertIsString($body);
        }

        $this->assertNotFalse(@file_get_contents(self::BASE_URL . '/api/sources.php'));
    }
}
