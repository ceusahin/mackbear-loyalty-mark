<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\LoyaltySetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        LoyaltySetting::firstOrCreate(['id' => 1], [
            'stamp_goal' => 10,
            'reward_name' => '1 ücretsiz içecek',
            'request_ttl_minutes' => 5,
            'cooldown_seconds' => 60,
        ]);

        $branches = [
            ['name' => 'Serdivan', 'slug' => 'serdivan', 'address' => 'Kemalpaşa, Bağlar Cd. 96/1, Serdivan / Sakarya', 'phone' => '+90 554 744 11 45', 'instagram' => 'mackbearcoffee', 'website' => 'https://www.mackbearcoffee.com/'],
            ['name' => 'Çark', 'slug' => 'cark', 'address' => 'Cumhuriyet, Hüseyinrahmi Sok. No:8, Adapazarı / Sakarya', 'phone' => '+90 545 879 06 71', 'instagram' => 'mackbearcoffee', 'working_hours' => 'Her gün 07:00 – 23:30', 'website' => 'https://www.mackbearcoffee.com/'],
        ];

        foreach ($branches as $branch) {
            Branch::firstOrCreate(['slug' => $branch['slug']], $branch + [
                'qr_token' => Str::random(32),
                'is_active' => true,
            ]);
        }
    }
}
