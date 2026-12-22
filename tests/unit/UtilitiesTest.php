<?php

use PHPUnit\Framework\TestCase;

final class UtilitiesTest extends TestCase
{
    public function testQueryParameterReturnsGetValueOrFalse(): void
    {
        $_GET = ['isNsfw' => 'true'];
        $this->assertSame('true', getQueryParameter('isNsfw'));
        $this->assertFalse(getQueryParameter('missing'));
        $_GET = [];
    }

    public function testSafeRelativeDirectoryRejectsTraversal(): void
    {
        $this->assertNull(getSafeRelativeDirectory('../README.md'));
        $this->assertNull(getSafeRelativeDirectory('/etc/passwd'));
        $this->assertNull(getSafeRelativeDirectory('C:\\Windows'));
        $this->assertNull(getSafeRelativeDirectory("Gifts/\0/1.SFW"));
        $this->assertSame('Gifts/1.SFW', getSafeRelativeDirectory('Gifts/1.SFW'));
    }

    public function testGetSourcesReturnsMainFoldersAndSubfolders(): void
    {
        $root = sys_get_temp_dir() . '/gposes-unit-' . bin2hex(random_bytes(4));
        mkdir($root . '/Alpha/1.SFW', 0777, true);
        mkdir($root . '/Beta', 0777, true);

        $sources = getSources($root);
        sort($sources);

        $this->assertContains('Alpha/1.SFW', $sources);
        $this->assertContains('Beta', $sources);

        rmdir($root . '/Alpha/1.SFW');
        rmdir($root . '/Alpha');
        rmdir($root . '/Beta');
        rmdir($root);
    }

    public function testGetFirstImageUsesLexicographicOrder(): void
    {
        $root = sys_get_temp_dir() . '/gposes-images-' . bin2hex(random_bytes(4));
        mkdir($root);
        file_put_contents($root . '/z.png', 'z');
        file_put_contents($root . '/a.jpg', 'a');

        $first = getFirstImage($root);

        $this->assertSame($root . '/a.jpg', $first);

        unlink($root . '/z.png');
        unlink($root . '/a.jpg');
        rmdir($root);
    }

    public function testResolveSafeDirectoryAllowsOnlyExistingDescendants(): void
    {
        $root = dirname(__DIR__, 2) . '/screenshots';
        $resolved = resolveSafeDirectory($root, 'Gifts/1.SFW');

        $this->assertNotNull($resolved);
        $this->assertStringStartsWith(realpath($root), $resolved);
        $this->assertNull(resolveSafeDirectory($root, '../README.md'));
        $this->assertNull(resolveSafeDirectory($root, 'missing-folder'));
    }
}
