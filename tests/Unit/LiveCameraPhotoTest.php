<?php

namespace Tests\Unit;

use App\Services\LiveCameraPhoto;
use PHPUnit\Framework\TestCase;

/**
 * Fixture live-camera.jpg dibuat oleh penulis EXIF JavaScript
 * (resources/js/live-camera/exif.js), sehingga test ini sekaligus menjaga
 * kecocokan format antara klien dan server.
 */
class LiveCameraPhotoTest extends TestCase
{
    private function fixture(string $name): string
    {
        return dirname(__DIR__).'/Fixtures/'.$name;
    }

    public function test_reads_capture_metadata_written_by_the_live_camera(): void
    {
        $metadata = LiveCameraPhoto::metadata($this->fixture('live-camera.jpg'));

        $this->assertIsArray($metadata);
        $this->assertSame('live_camera', $metadata['source']);
        $this->assertSame('3f2b8c1e-9a4d-4c2e-8f1a-2b7c9d0e1f23', $metadata['capture_id']);
        $this->assertSame(-7.2501234, $metadata['gps']['lat']);
        $this->assertSame(112.7520123, $metadata['gps']['lon']);
        $this->assertSame('+07:00', $metadata['tz_offset']);

        $exif = exif_read_data($this->fixture('live-camera.jpg'), 'IFD0,EXIF,GPS', true);
        $this->assertSame('2026:12:17 10:21:05', $exif['EXIF']['DateTimeOriginal']);
        $this->assertSame('S', $exif['GPS']['GPSLatitudeRef']);
        $this->assertSame('E', $exif['GPS']['GPSLongitudeRef']);
    }

    public function test_plain_photo_without_marker_is_not_a_live_capture(): void
    {
        $this->assertNull(LiveCameraPhoto::metadata($this->fixture('plain-camera.jpg')));
        $this->assertFalse(LiveCameraPhoto::isLiveCapture($this->fixture('plain-camera.jpg')));
    }

    public function test_other_software_or_broken_metadata_is_rejected(): void
    {
        $bytes = file_get_contents($this->fixture('live-camera.jpg'));

        $otherApp = tempnam(sys_get_temp_dir(), 'lc');
        file_put_contents($otherApp, str_replace('IMPACT Live Camera', 'OtherApp Live Cam1', $bytes));
        $this->assertNull(LiveCameraPhoto::metadata($otherApp));

        $brokenJson = tempnam(sys_get_temp_dir(), 'lc');
        file_put_contents($brokenJson, str_replace('"source":"live_camera"', '"source":"gallery_pic"', $bytes));
        $this->assertNull(LiveCameraPhoto::metadata($brokenJson));

        @unlink($otherApp);
        @unlink($brokenJson);
    }
}
