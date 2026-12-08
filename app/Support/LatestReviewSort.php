<?php

namespace App\Support;

use Closure;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Table filter that keeps only reviewed (approved or declined) records and orders them by their latest review time.
 */
final class LatestReviewSort
{
    public const NAME = 'latest_review';

    /**
     * Build the filter for a table whose own `reviewed_at` column holds the review time.
     */
    public static function forColumn(string $column = 'reviewed_at'): SelectFilter
    {
        return self::using(
            constrainReviewed: fn (Builder $query): Builder => $query->whereNotNull($query->qualifyColumn($column)),
            orderByReview: fn (Builder $query, string $direction): Builder => $query->orderBy($query->qualifyColumn($column), $direction),
        );
    }

    /**
     * Build the filter with a custom constraint and ordering.
     *
     * Ordering is applied to the base query because Filament nests filter constraints inside a `where` group, which drops any `orderBy`.
     *
     * @param  Closure(Builder): Builder  $constrainReviewed
     * @param  Closure(Builder, 'asc'|'desc'): Builder  $orderByReview
     */
    public static function using(Closure $constrainReviewed, Closure $orderByReview): SelectFilter
    {
        return SelectFilter::make(self::NAME)
            ->label('ترتيب حسب آخر اعتماد / رفض')
            ->placeholder('بدون')
            ->options([
                'desc' => 'الأحدث أولاً',
                'asc' => 'الأقدم أولاً',
            ])
            ->query(fn (Builder $query, array $data): Builder => self::direction($data) === null
                ? $query
                : $constrainReviewed($query))
            ->baseQuery(function (Builder $query, array $data) use ($orderByReview): Builder {
                $direction = self::direction($data);

                return $direction === null ? $query : $orderByReview($query, $direction);
            });
    }

    /**
     * @param  array{value?: mixed}  $data
     * @return 'asc'|'desc'|null
     */
    private static function direction(array $data): ?string
    {
        $direction = $data['value'] ?? null;

        return in_array($direction, ['asc', 'desc'], true) ? $direction : null;
    }
}
