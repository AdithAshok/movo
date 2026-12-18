<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class BladeConventionsTest extends TestCase
{
    /**
     * Blade cannot mix inline @php(...) with @php ... @endphp blocks: the block parser starts at the
     * inline "@php(" and runs to the next "@endphp", silently dropping the code between (the dashboard
     * and the duty page both broke this way). Views use the block form only, e.g. @php $x = 1; @endphp.
     */
    public function test_views_use_block_php_only(): void
    {
        $offenders = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/views'));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/(?<!@)@php\(/', $line)) {
                    $offenders[] = basename($file->getPathname()).':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'Write @php ... @endphp instead of @php(...).');
    }
}
