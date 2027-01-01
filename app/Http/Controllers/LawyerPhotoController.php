<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class LawyerPhotoController extends Controller
{
    public function __invoke(string $filename): Response
    {
        $photo = Attachment::query()
            ->where('disk_path', 'storage/object/lawyer-photos/'.$filename)
            ->where('purpose', 'lawyer_profile_photo')
            ->where('is_private', false)
            ->firstOrFail();
        abort_unless(in_array($photo->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        $encoded = DB::table('lawyer_photo_contents')->where('attachment_id', $photo->id)->value('image_base64');
        abort_unless(is_string($encoded), 404);

        return response(base64_decode($encoded, true), 200, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
