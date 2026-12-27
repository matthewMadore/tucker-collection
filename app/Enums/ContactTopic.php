<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a contact form message is about, chosen by the visitor.
 */
enum ContactTopic: string
{
    case Question = 'question';
    case Buy = 'buy';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Question => __('A question about a piece'),
            self::Buy => __("I'd like to buy something"),
            self::Other => __('Something else'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $topic): array => [
            'value' => $topic->value,
            'label' => $topic->label(),
        ], self::cases());
    }
}
