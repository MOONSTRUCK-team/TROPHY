<?php

namespace Database\Seeders;

use App\Models\ExpertiseArea;
use App\Models\SupportType;
use Illuminate\Database\Seeder;

class MentorTaxonomySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }
        foreach (['Sample product development', 'Sample research'] as $name) {
            ExpertiseArea::firstOrCreate(['name' => $name], ['active' => true]);
        }
        foreach (['Sample strategy guidance', 'Sample technical guidance'] as $name) {
            SupportType::firstOrCreate(['name' => $name], ['active' => true]);
        }
        $this->call(IndustryDomainSeeder::class);
    }
}
