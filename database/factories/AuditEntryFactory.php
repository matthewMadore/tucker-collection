<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AuditAction;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditEntry>
 */
final class AuditEntryFactory extends Factory
{
    /**
     * Define the model's default state: an admin editing a piece's price.
     *
     * @return array<model-property<AuditEntry>, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'user_name' => fake()->name(),
            'action' => AuditAction::PieceEdited,
            'subject_type' => 'ArtPiece',
            'subject_id' => fake()->numberBetween(1, 1000),
            'subject_label' => rtrim(fake()->sentence(3), '.'),
            'changes' => ['price' => ['$250.00', '$200.00']],
            'ip_address' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
