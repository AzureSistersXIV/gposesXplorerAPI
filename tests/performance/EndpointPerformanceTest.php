<?php

use PHPUnit\Framework\TestCase;

final class EndpointPerformanceTest extends TestCase
{
    private static ?int $serverPid = null;
    private const BASE_URL = 'http://127.0.0.1:18768';

    public static function setUpBeforeClass(): void
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:18768 -t ' . escapeshellarg($root),
            [
                0 => ['pipe', 'r'],
                1 => ['file', '/tmp/gposes-performance-test.log', 'a'],
                2 => ['file', '/tmp/gposes-performance-test.log', 'a'],
            ],
            $pipes
        );
        $status = proc_get_status($process);
        self::$serverPid = $status['pid'];
        for ($attempt = 0; $attempt < 30; $attempt++) {
            if (@file_get_contents(self::BASE_URL . '/api/stats.php') !== false) {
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

    public function testCachedStatsEndpointMeetsResponseTimeThreshold(): void
    {
        file_get_contents(self::BASE_URL . '/api/stats.php');
        $durations = [];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $start = hrtime(true);
            $body = file_get_contents(self::BASE_URL . '/api/stats.php');
            $durations[] = (hrtime(true) - $start) / 1e6;
            $this->assertNotFalse($body);
        }

        $this->assertLessThan(1500.0, max($durations), 'Stats response exceeded 1.5 seconds.');
    }

    public function testSourcesEndpointHandlesRepeatedRequests(): void
    {
        $started = hrtime(true);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $body = file_get_contents(self::BASE_URL . '/api/sources.php');
            $this->assertNotFalse($body);
        }
        $elapsedMilliseconds = (hrtime(true) - $started) / 1e6;

        $this->assertLessThan(5000.0, $elapsedMilliseconds, '20 sources requests exceeded 5 seconds.');
    }
}
