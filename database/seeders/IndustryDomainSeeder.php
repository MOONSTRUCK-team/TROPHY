<?php

namespace Database\Seeders;

use App\Models\IndustryDomain;
use Illuminate\Database\Seeder;

class IndustryDomainSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        } foreach (['Sample technology', 'Sample education', 'Sample sustainability'] as $name) {
            IndustryDomain::firstOrCreate(['name' => $name], ['active' => true]);
        }
    }
}
