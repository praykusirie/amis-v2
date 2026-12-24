<?php

namespace App\Modules\Reporting\Factories;

use App\Modules\Reporting\Models\ReportAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportAsset>
 */
class ReportAssetFactory extends Factory
{
    protected $model = ReportAsset::class;

    public function definition(): array
    {
        return [
            'kind' => 'logo',
            'slot' => 'logo',
            'owner_user_id' => null,
            'path' => 'report-assets/'.fake()->uuid().'.png',
            'mime' => 'image/png',
            'size' => 100,
            'width' => 10,
            'height' => 10,
            'sha256' => hash('sha256', fake()->uuid()),
            'uploaded_by' => null,
        ];
    }
}
