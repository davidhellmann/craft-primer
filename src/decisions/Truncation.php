<?php

namespace davidhellmann\primer\decisions;

/**
 * Fits a preset's elements or Matrix blocks into a field with a maximum number of them: the first ones, in preset
 * order.
 */
final class Truncation
{
    /**
     * @template T
     * @param T[] $items
     * @param int|null $maximum The field's `maxRelations` or `maxEntries`; null or 0 means no limit.
     * @return list<T>
     */
    public static function toMaximum(array $items, ?int $maximum): array
    {
        $items = array_values($items);

        return $maximum ? array_slice($items, 0, $maximum) : $items;
    }
}
