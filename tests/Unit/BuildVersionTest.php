<?php

namespace Tests\Unit;

use App\Support\BuildVersion;
use DateTimeImmutable;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

class BuildVersionTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/impact-build-test-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_it_creates_and_reads_a_build_number_without_repository_metadata(): void
    {
        $this->assertNull(BuildVersion::current($this->directory));

        $build = BuildVersion::stamp($this->directory, new DateTimeImmutable('2026-12-14T01:02:03Z'));

        $this->assertSame('20261214.080203', $build);
        $this->assertSame($build, BuildVersion::current($this->directory));
    }

    public function test_build_numbers_increase_when_two_builds_start_in_the_same_second(): void
    {
        $time = new DateTimeImmutable('2026-12-14T23:59:59+07:00');
        BuildVersion::stamp($this->directory, $time);

        $this->assertSame('20261215.000000', BuildVersion::stamp($this->directory, $time));
    }

    public function test_it_skips_invalid_metadata_and_writes_a_valid_number_on_the_next_build(): void
    {
        file_put_contents($this->directory.'/impact-build.version', "20260231.111111\n");
        $this->assertNull(BuildVersion::current($this->directory));

        $build = BuildVersion::stamp($this->directory, new DateTimeImmutable('2026-04-03T00:05:01+07:00'));

        $this->assertSame('20260403.000501', BuildVersion::current($this->directory));
        $this->assertSame($build, BuildVersion::current($this->directory));
    }
}
