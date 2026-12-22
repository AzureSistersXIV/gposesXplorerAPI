<?php

use PHPUnit\Framework\TestCase;

final class ZipTest extends TestCase
{
    public function testGetZipImageFilesExcludesNonImages(): void
    {
        $root = sys_get_temp_dir() . '/gposes-zip-' . bin2hex(random_bytes(4));
        mkdir($root);
        file_put_contents($root . '/a.png', 'a');
        file_put_contents($root . '/b.txt', 'b');

        $files = iterator_to_array(getZipImageFiles($root), false);

        $this->assertSame(['a.png'], $files);

        unlink($root . '/a.png');
        unlink($root . '/b.txt');
        rmdir($root);
    }
}
