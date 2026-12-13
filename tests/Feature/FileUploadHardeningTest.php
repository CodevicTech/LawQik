<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FileUploadHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');
    }

    public function test_valid_jpg_and_pdf_uploads_are_accepted_and_stored_privately(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $files = [
            'contract.pdf' => $this->pdfContent(),
            'portrait.jpg' => $this->jpegContent(),
        ];

        foreach ($files as $fileName => $content) {
            $response = $this->actingAs($lawyer, 'sanctum')
                ->withHeaders($this->idempotencyHeader())
                ->postJson('/api/v1/lawyer/documents', [
                    'file' => UploadedFile::fake()->createWithContent($fileName, $content),
                    'purpose' => 'identity',
                ])
                ->assertCreated()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.original_file_name', $fileName)
                ->assertJsonPath('data.is_private', true)
                ->assertJsonStructure(['data' => ['public_id', 'url']]);

            $attachment = Attachment::query()->where('public_id', $response->json('data.public_id'))->firstOrFail();

            Storage::disk('private')->assertExists($attachment->disk_path);
            $this->assertStringStartsWith('users/'.$lawyer->id.'/identity/', $attachment->disk_path);
            $this->assertSame(hash('sha256', $content), $attachment->checksum_sha256);
        }

        $this->assertSame(count($files), Attachment::query()->count());
    }

    public function test_executable_mime_spoof_svg_and_double_extension_uploads_are_rejected_without_writes(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $payloads = [
            'executable PHP' => ['shell.php', '<?php echo "pwned";', null],
            'PDF extension with PHP content' => ['spoof.pdf', '<?php echo "pwned";', 'text/x-php'],
            'SVG script' => ['payload.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', null],
            'double extension' => ['passport.pdf.php', '<?php echo "pwned";', null],
        ];

        foreach ($payloads as $description => [$fileName, $content, $detectedMime]) {
            $fakeFile = UploadedFile::fake()->createWithContent($fileName, $content);

            if (is_string($detectedMime)) {
                $fakeFile->mimeType($detectedMime);
            }

            $response = $this->actingAs($lawyer, 'sanctum')
                ->withHeaders($this->idempotencyHeader())
                ->postJson('/api/v1/lawyer/documents', [
                    'file' => $fakeFile,
                    'purpose' => 'identity',
                ]);

            $this->assertSame(422, $response->status(), $description.' returned '.$response->status().'.');
            $response->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                ->assertJsonStructure(['error' => ['code', 'message', 'details' => ['file']]]);

            $this->assertSame(0, Attachment::query()->count(), $description.' wrote an attachment.');
            $this->assertSame([], Storage::disk('private')->allFiles(), $description.' wrote a file.');
        }
    }

    public function test_oversize_upload_is_rejected_and_does_not_write_storage(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $maxKilobytes = (int) ceil(((int) config('document.max_bytes', 5242880)) / 1024);
        $file = UploadedFile::fake()
            ->createWithContent('oversize.pdf', $this->pdfContent())
            ->size($maxKilobytes + 1);

        $response = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => $file,
                'purpose' => 'identity',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['file']]]);

        $this->assertStringContainsString('must not be greater than', json_encode($response->json('error.details.file')) ?: '');
        $this->assertSame(0, Attachment::query()->count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_path_traversal_filename_is_stored_without_a_traversal_path(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $response = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->createWithContent('../../etc/passwd.png', $this->pngContent()),
                'purpose' => 'identity',
            ]);

        if ($response->status() === 422) {
            $response->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED');
            $this->assertSame(0, Attachment::query()->count());
            $this->assertSame([], Storage::disk('private')->allFiles());

            return;
        }

        $response->assertCreated()->assertJsonPath('success', true);
        $attachment = Attachment::query()->where('public_id', $response->json('data.public_id'))->firstOrFail();

        $this->assertStringStartsWith('users/'.$lawyer->id.'/identity/', $attachment->disk_path);
        $this->assertStringNotContainsString('..', $attachment->disk_path);
        $this->assertStringNotContainsString('etc/passwd', $attachment->disk_path);
        $this->assertSame([$attachment->disk_path], Storage::disk('private')->allFiles());
        Storage::disk('private')->assertExists($attachment->disk_path);
    }

    public function test_non_owner_cannot_view_or_download_another_lawyers_document(): void
    {
        $owner = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($owner);

        $upload = $this->actingAs($owner, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->createWithContent('private-note.pdf', $this->pdfContent()),
                'purpose' => 'identity',
            ])
            ->assertCreated();

        $publicId = $upload->json('data.public_id');
        $attachment = Attachment::query()->where('public_id', $publicId)->firstOrFail();

        $otherLawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($otherLawyer);

        $this->actingAs($otherLawyer, 'sanctum')
            ->getJson('/api/v1/lawyer/documents/'.$publicId)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($otherLawyer, 'sanctum')
            ->getJson('/api/v1/documents/'.$publicId.'/download')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->get($upload->json('data.url'))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=private-note.pdf');

        Storage::disk('private')->assertExists($attachment->disk_path);
    }

    public function test_signed_url_exposes_configured_ttl_and_expired_links_are_not_publicly_usable(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $this->lawyerProfile($lawyer);

        $upload = $this->actingAs($lawyer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/lawyer/documents', [
                'file' => UploadedFile::fake()->createWithContent('signed.pdf', $this->pdfContent()),
                'purpose' => 'identity',
            ])
            ->assertCreated();

        $url = (string) $upload->json('data.url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $ttlMinutes = (int) config('document.signed_url_ttl_minutes', 10);

        $this->assertArrayHasKey('expires', $query);
        $this->assertGreaterThanOrEqual(now()->addMinutes($ttlMinutes)->subMinute()->timestamp, (int) $query['expires']);
        $this->assertLessThanOrEqual(now()->addMinutes($ttlMinutes)->addMinute()->timestamp, (int) $query['expires']);

        $expiredUrl = URL::temporarySignedRoute(
            'api.v1.documents.download',
            now()->subMinute(),
            ['document' => $upload->json('data.public_id')],
        );
        parse_str((string) parse_url($expiredUrl, PHP_URL_QUERY), $expiredQuery);
        $this->assertLessThan(now()->timestamp, (int) $expiredQuery['expires']);
        $this->assertFalse(app('url')->hasValidSignature(Request::create($expiredUrl)));

        $this->app['auth']->forgetGuards();

        $this->get($expiredUrl)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        $this->actingAs($lawyer, 'sanctum')
            ->get($expiredUrl)
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    private function jpegContent(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwcJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPDs0NDT/wAALCAABAAEBAREA/8QAFAABAQAAAAAAAAAAAAAAAAAAAAv/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AmAA//9k=', true);
    }

    private function pdfContent(): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    private function pngContent(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    }
}
