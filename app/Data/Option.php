<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * One choice in a menu or list: what's sent back (value) and what people
 * see (label). The gallery's filters, the sort menu, the contact topics,
 * the status buttons, a piece's characters.
 *
 * @implements Arrayable<string, string>
 */
final readonly class Option implements Arrayable
{
    public function __construct(public string $value, public string $label) {}

    /**
     * @return array{value: string, label: string}
     */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label];
    }
}
