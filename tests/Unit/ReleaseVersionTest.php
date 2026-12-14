<?php

namespace Tests\Unit;

use App\Support\ReleaseVersion;
use PHPUnit\Framework\TestCase;

class ReleaseVersionTest extends TestCase
{
    private string $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->package = tempnam(sys_get_temp_dir(), 'impact-release-test-');
    }

    protected function tearDown(): void
    {
        unlink($this->package);

        parent::tearDown();
    }

    public function test_the_footer_label_follows_the_package_release(): void
    {
        file_put_contents($this->package, '{"version":"1.0.0+my-build"}');
        $this->assertSame('v1.0.0', ReleaseVersion::label($this->package));

        file_put_contents($this->package, '{"version":"1.0.1"}');
        $this->assertSame('v1.0.1', ReleaseVersion::label($this->package));
    }

    public function test_an_invalid_package_does_not_display_a_version(): void
    {
        file_put_contents($this->package, '{}');
        $this->assertNull(ReleaseVersion::label($this->package));

        file_put_contents($this->package, '{"version":"invalid"}');
        $this->assertNull(ReleaseVersion::label($this->package));
    }
}
