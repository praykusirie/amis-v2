<?php

namespace App\Modules\Imports\Factories;

use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportRow>
 */
class ImportRowFactory extends Factory
{
    protected $model = ImportRow::class;

    public function definition(): array
    {
        return [
            'import_id' => Import::factory(),
            'row_number' => 1,
            'payload' => ['admission_number' => 'AMI001', 'first_name' => 'Test', 'last_name' => 'Student'],
            'status' => 'new',
            'messages' => [],
            'result' => null,
        ];
    }
}
