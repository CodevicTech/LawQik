<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class BnsEnglishSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/bns-2023-en.json'), true, flags: JSON_THROW_ON_ERROR);
        if (array_column($data['sections'], 'number') !== range(1, 358)) {
            throw new RuntimeException('Expected English BNS sections 1 through 358.');
        }

        DB::transaction(function () use ($data): void {
            $author = User::query()->firstOrCreate(
                ['email' => 'legal-library@lawqik.invalid'],
                ['name' => 'LawQik Legal Library', 'account_type' => 'staff', 'status' => 'suspended', 'password' => Str::password(48)],
            );
            $rows = [];
            foreach ($data['sections'] as $section) {
                $number = $section['number'];
                $rows[] = [
                    'user_id' => $author->id,
                    'demo_key' => 'legal-import-bns-'.$number,
                    'section' => 'codes',
                    'title' => 'BNS Section '.$number,
                    'body' => $section['body']."\n\nSource: English BNS, as on ".$data['edition']."\n".$data['source'],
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
