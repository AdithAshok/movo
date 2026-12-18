<?php

namespace Tests\Unit;

use App\Support\Images;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class ImagesTest extends TestCase
{
    /** A PNG header that declares the given size; getimagesize() reads only the header. */
    private function pngHeader(int $width, int $height): UploadedFile
    {
        $ihdr = 'IHDR'.pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $bytes = "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr));
        $path = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    public function test_photos_over_the_megapixel_limit_are_detected_without_decoding_them(): void
    {
        $this->assertTrue(Images::tooLarge($this->pngHeader(6000, 5000)));   // 30 MP, e.g. a phone's 50 MP mode
        $this->assertFalse(Images::tooLarge($this->pngHeader(4000, 3000)));  // 12 MP, a normal phone photo
    }
}
