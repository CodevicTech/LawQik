<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

abstract class LegalCodeSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/'.static::DATASET), true, flags: JSON_THROW_ON_ERROR);
        if (array_column($data['sections'], 'number') !== range(1, static::SECTION_COUNT)) {
            throw new RuntimeException('The legal code dataset has missing or out-of-order sections.');
        }

        DB::transaction(function () use ($data): void {
            $author = User::query()->firstOrCreate(
                ['email' => 'legal-library@lawqik.invalid'],
                ['name' => 'LawQik Legal Library', 'account_type' => 'staff', 'status' => 'suspended', 'password' => Str::password(48)],
            );
            $rows = [];
            $sourceNote = "\n\nSource: English ".static::ACT
                .(isset($data['edition']) ? ', as on '.$data['edition'] : '')
                ."\n".$data['source'];
            foreach ($data['sections'] as $section) {
                $number = $section['number'];
                $rows[] = [
                    'user_id' => $author->id,
                    'demo_key' => 'legal-import-'.strtolower(static::ACT).'-'.$number,
                    'section' => 'codes',
                    'title' => static::ACT.' Section '.$number,
                    'body' => $section['body'].$sourceNote,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            foreach (array_chunk($rows, 50) as $batch) {
                DB::table('community_posts')->insertOrIgnore($batch);
            }
        });
    }
}
