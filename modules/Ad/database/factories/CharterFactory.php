<?php

declare(strict_types=1);

namespace AcMarche\Ad\Database\Factories;

use AcMarche\Ad\Models\Charter;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<Charter>
 */
final class CharterFactory extends Factory
{
    #[Override]
    protected $model = Charter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Charte des petites annonces',
            'body' => '<p>'.fake()->paragraph().'</p>',
        ];
    }
}
