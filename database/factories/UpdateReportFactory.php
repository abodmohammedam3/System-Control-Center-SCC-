<?php

namespace Database\Factories;

use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpdateReport>
 */
class UpdateReportFactory extends Factory
{
    protected $model = UpdateReport::class;

    public function definition(): array
    {
        $release = Release::factory()->released()->create();

        return [
            'installation_id' => Installation::factory()->active()->create()->id,
            'component_id' => $release->component_id,
            'from_release_id' => null,
            'to_release_id' => $release->id,
            'update_approval_id' => null,
            'status' => UpdateReport::STATUS_STARTED,
            'error_summary' => null,
            'source' => 'connector',
            'reported_at' => now(),
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateReport::STATUS_SUCCEEDED,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateReport::STATUS_FAILED,
            'error_summary' => 'فشل استخراج الحزمة',
        ]);
    }

    public function forInstallation(Installation $installation): static
    {
        return $this->state(fn (array $attributes) => [
            'installation_id' => $installation->id,
        ]);
    }

    public function forComponent(ProductComponent $component): static
    {
        return $this->state(fn (array $attributes) => [
            'component_id' => $component->id,
        ]);
    }
}
