<?php

namespace Database\Factories\Master;

use App\Enums\ActiveStatus;
use App\Enums\LocationType;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'code' => 'VT'.$this->faker->unique()->numberBetween(1000, 9999),
            'name' => $this->faker->unique()->words(2, true),
            'parent_id' => null,
            'type' => LocationType::Internal->value,
            'note' => $this->faker->optional()->sentence(),
            'status' => ActiveStatus::Active->value,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => ActiveStatus::Inactive->value]);
    }

    public function virtual(): static
    {
        return $this->state(fn () => [
            'type' => LocationType::Virtual->value,
            'parent_id' => null,
        ]);
    }

    public function forWarehouse(Warehouse $warehouse): static
    {
        return $this->state(fn () => ['warehouse_id' => $warehouse->id]);
    }

    public function withParent(Location $parent): static
    {
        return $this->state(fn () => [
            'parent_id' => $parent->id,
            'warehouse_id' => $parent->warehouse_id,
        ]);
    }
}
