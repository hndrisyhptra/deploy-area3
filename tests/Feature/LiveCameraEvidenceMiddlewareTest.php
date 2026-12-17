<?php

namespace Tests\Feature;

use App\Services\LiveCameraPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LiveCameraEvidenceMiddlewareTest extends TestCase
{
    private const ENDPOINT = '/_test/live-camera-evidence';

    protected function setUp(): void
    {
        parent::setUp();

        config(['evidence.live_camera_required' => true]);
        Route::middleware(['web', 'live.camera'])->post(self::ENDPOINT, fn () => response()->json(['ok' => true]));
    }

    private function liveCapture(string $name = 'IMPACT_LIVE_20261217_102105_3f2b8c1e.jpg'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'live');
        copy(dirname(__DIR__).'/Fixtures/live-camera.jpg', $path);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public function test_gallery_photo_is_rejected_for_json_upload(): void
    {
        $this->postJson(self::ENDPOINT, ['photos' => [UploadedFile::fake()->image('galeri.jpg')]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos.0' => LiveCameraPhoto::REJECTION_MESSAGE]);
    }

    public function test_live_camera_photo_passes(): void
    {
        $this->postJson(self::ENDPOINT, ['photos' => [$this->liveCapture()]])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_renaming_a_gallery_photo_does_not_bypass_the_check(): void
    {
        $this->postJson(self::ENDPOINT, ['file' => UploadedFile::fake()->image('IMPACT_LIVE_palsu.jpg')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_nested_evidence_fields_are_reported_per_file(): void
    {
        $this->postJson(self::ENDPOINT, [
            'evidences' => [
                'power_in' => [$this->liveCapture()],
                'power_out' => [UploadedFile::fake()->image('screenshot.png')],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('evidences.power_out.0')
            ->assertJsonMissingValidationErrors('evidences.power_in.0');
    }

    public function test_non_image_documents_are_not_affected(): void
    {
        $this->postJson(self::ENDPOINT, [
            'photos' => [UploadedFile::fake()->create('hasil-ukur.pdf', 20, 'application/pdf')],
        ])->assertOk();
    }

    public function test_form_post_redirects_back_with_error_message(): void
    {
        $this->from('/teknisi/pt2/survey/1/eviden')
            ->post(self::ENDPOINT, ['file' => UploadedFile::fake()->image('galeri.jpg')])
            ->assertRedirect('/teknisi/pt2/survey/1/eviden')
            ->assertSessionHas('error', LiveCameraPhoto::REJECTION_MESSAGE)
            ->assertSessionHasErrors('file');
    }

    public function test_requirement_can_be_switched_off(): void
    {
        config(['evidence.live_camera_required' => false]);

        $this->postJson(self::ENDPOINT, ['photos' => [UploadedFile::fake()->image('galeri.jpg')]])
            ->assertOk();
    }

    public function test_field_upload_routes_use_the_live_camera_middleware(): void
    {
        $routes = [
            'waspang.evidence.upload',
            'waspang.evidence.replace',
            'waspang.projects.labeling.store',
            'waspang.projects.issues.store',
            'waspang.projects.issues.resume',
            'waspang.material-delivery.finish',
            'waspang.kronologi.store',
            'teknisi.pt2.storeStep1Eviden',
            'teknisi.pt2.storeStep2Eviden',
            'teknisi.pt2.storeStep3Eviden',
            'teknisi.pt2.storeStep4Eviden',
            'teknisi.pt2.replaceEvidence',
        ];

        foreach ($routes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Route {$name} tidak ditemukan.");
            $this->assertContains('live.camera', $route->gatherMiddleware(), "Route {$name} belum memakai live.camera.");
        }
    }
}
