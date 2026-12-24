<?php

namespace Tests\Feature;

use App\Services\BannerImageService;
use App\Services\CloudinaryStorage;
use App\Services\DocumentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class CloudinaryStorageTest extends AdminTestCase
{
    private function settings(): array
    {
        return ['settings' => ['object_cloud' => ['driver' => 'cloudinary', 'cloudinary_cloud' => 'example', 'cloudinary_key' => 'fake-api-key', 'cloudinary_secret' => 'fake-api-secret']]];
    }

    public function test_storage_round_trip_and_legacy_reads(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin);
        $objects = [];
        Http::preventStrayRequests();
        Http::fake(function ($req) use (&$objects) {
            $url = $req->url();
            if ($req->method() === 'GET') {
                $this->assertMatchesRegularExpression('~^https://res.cloudinary.com/example/raw/authenticated/s--[a-zA-Z0-9_-]{8}--/lawqik/private/~', $url);
                $id = 'lawqik/private/'.basename($url);
                $sig = substr(strtr(base64_encode(hash('sha256', $id.'fake-api-secret', true)), '+/', '-_'), 0, 8);
                $this->assertStringContainsString('/s--'.$sig.'--/', $url);

                return Http::response($objects[$id]);
            }
            $this->assertStringStartsWith('https://api.cloudinary.com/v1_1/example/', $url);
            if (str_ends_with($url, '/destroy')) {
                $this->assertEquals('authenticated', $req['type']);
                unset($objects[$req['public_id']]);

                return Http::response(['result' => 'ok']);
            }
            preg_match_all('/name="([^"]+)"[^\r]*\r\n(?:[^\r]+\r\n)*\r\n(.*?)\r\n--/s', $req->body(), $parts);
            $fields = array_combine($parts[1], $parts[2]);
            $id = $fields['public_id'];
            $this->assertSame('fake-api-key', $fields['api_key']);
            $this->assertSame(hash('sha256', 'overwrite=false&public_id='.$id.'&timestamp='.$fields['timestamp'].'&type='.$fields['type'].'fake-api-secret'), $fields['signature']);
            if (str_ends_with($url, '/raw/upload')) {
                $this->assertStringEndsWith('.txt', $id);
                $this->assertStringContainsString('filename="asset.txt"', $req->body());
                $this->assertSame('authenticated', $fields['type']);
                $this->assertStringNotContainsString('confidential', $fields['file']);
                $objects[$id] = $fields['file'];
            } else {
                $this->assertSame('upload', $fields['type']);
            }

            return Http::response(['type' => $fields['type'], 'public_id' => $id, 'secure_url' => 'https://res.cloudinary.com/example/image/upload/'.$id.'.jpg']);
        });
        $this->put(route('admin.api-settings.update'), $this->settings() + ['cloudinary_check' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(CloudinaryStorage::enabled());
        $this->assertEmpty($objects);
        $this->put(route('admin.api-settings.update'), $this->settings())->assertSessionHasNoErrors();
        $this->assertTrue(CloudinaryStorage::enabled());
        $this->get(route('admin.api-settings.index'))->assertOk()->assertSee('Cloudinary API key')->assertDontSee('fake-api-secret')->assertDontSee('fake-api-key');
        Storage::fake('private')->put('old.txt', 'prior');
        $cloud = app(CloudinaryStorage::class);
        $this->assertSame('prior', $cloud->read('old.txt'));
        $documents = app(DocumentService::class);
        $file = UploadedFile::fake()->createWithContent('test.pdf', '%PDF confidential');
        $row = $documents->upload($admin, $file, 'document_support');
        $this->assertTrue(CloudinaryStorage::remote($row->disk_path));
        $this->assertCount(1, $objects);
        $response=$documents->download($row);
        ob_start();
        $response->sendContent();
        $this->assertSame('%PDF confidential',ob_get_clean());
        $draft=$cloud->writeText('draft.txt','confidential text');
        $this->assertSame('confidential text',$cloud->read($draft));
        $cloud->remove($draft);
        $this->assertStringStartsWith('https://res.cloudinary.com/', app(BannerImageService::class)->store(UploadedFile::fake()->create('image.jpg', 2, 'image/jpeg'), $admin));
        $this->put(route('admin.api-settings.update'), ['settings' => ['object_cloud' => ['driver' => 'local']]])->assertSessionHasNoErrors();
        $this->assertFalse(CloudinaryStorage::enabled());
        $this->assertSame('%PDF confidential', $cloud->read($row->disk_path));
        $documents->delete($row);
        $this->assertEmpty($objects);
    }

    public function test_masked_secret_is_rejected_before_upload_or_save(): void
    {
        Http::fake();
        $data = $this->settings();
        $data['settings']['object_cloud']['cloudinary_secret'] = '**********';
        $this->actingAs($this->adminUser())->put(route('admin.api-settings.update'), $data)->assertSessionHasErrors('object_cloud');
        Http::assertNothingSent();
        $this->assertFalse(CloudinaryStorage::enabled());
    }

    public function test_failed_check_keeps_previous_driver(): void
    {
        Http::fake(['*' => Http::response([], 401)]);
        $this->actingAs($this->adminUser())->put(route('admin.api-settings.update'), $this->settings())->assertSessionHasErrors('object_cloud');
        $this->assertFalse(CloudinaryStorage::enabled());
        $this->assertDatabaseHas('api_service_settings',['key' => 'object_cloud.cloudinary_secret', 'secret_enc' => null]);
    }
}
