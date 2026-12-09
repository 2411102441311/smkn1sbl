<?php

namespace Tests\Feature;

use App\Services\OcrService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class OcrServiceTest extends TestCase
{
    public function test_it_sends_the_image_to_n8n_and_maps_canonical_subjects(): void
    {
        config([
            'services.n8n.ocr_webhook_url' => 'http://n8n.test/webhook/ppdb-rapor',
        ]);

        Http::fake([
            '*' => Http::response([
                'ok' => true,
                'provider' => 'gemini-n8n',
                'subjects' => [
                    ['name' => 'Matematika', 'canonical_key' => 'matematika', 'score' => 88],
                    ['name' => 'IPA', 'canonical_key' => 'ipa', 'score' => 85],
                    ['name' => 'Bahasa Indonesia', 'canonical_key' => 'bahasa_indonesia', 'score' => 90],
                    ['name' => 'Informatika', 'canonical_key' => 'informatika', 'score' => 92],
                ],
                'notes' => '',
            ]),
        ]);

        $imagePath = $this->createPngFixture();

        try {
            $result = app(OcrService::class)->extractFromPath($imagePath);
        } finally {
            @unlink($imagePath);
        }

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://n8n.test/webhook/ppdb-rapor'
            && $request['action'] === 'extract'
            && $request['mime_type'] === 'image/png'
            && base64_decode($request['image_base64'], true) !== false
        );

        $this->assertSame([
            'Matematika' => 88.0,
            'IPA' => 85.0,
            'Bahasa Indonesia' => 90.0,
            'Informatika' => 92.0,
        ], $result['grades']);
        $this->assertSame(60.0, $result['confidence']);
        $this->assertStringContainsString('Informatika: 92', $result['raw_text']);
    }

    public function test_it_surfaces_n8n_ocr_errors(): void
    {
        config([
            'services.n8n.ocr_webhook_url' => 'http://n8n.test/webhook/ppdb-rapor',
        ]);

        Http::fake([
            '*' => Http::response([
                'ok' => false,
                'error' => 'Gemini API Error: bad request',
            ]),
        ]);

        $imagePath = $this->createPngFixture();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Gemini API Error: bad request');

            app(OcrService::class)->extractFromPath($imagePath);
        } finally {
            @unlink($imagePath);
        }
    }

    private function createPngFixture(): string
    {
        $imagePath = tempnam(sys_get_temp_dir(), 'ocr-test-');
        file_put_contents(
            $imagePath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jXioAAAAASUVORK5CYII=', true)
        );

        return $imagePath;
    }
}
