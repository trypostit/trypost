<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SavedReply;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedReply>
 */
class SavedReplyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->words(2, true),
            'content' => 'Thanks for your comment, {first_name}! '.fake()->sentence(),
        ];
    }
}
