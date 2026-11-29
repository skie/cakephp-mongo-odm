<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Expression;

use InvalidArgumentException;

/**
 * Marks a reference to the outer query row inside a subquery filter.
 *
 * An `OuterRef` value is never a literal: it is only valid inside a
 * `whereExists()` / `whereNotExists()` / `whereInQuery()` /
 * `whereNotInQuery()` subquery, where the compiler allocates one `$lookup`
 * `let` variable per distinct outer path and resolves the marker to the
 * `$$variable`. Any other use (executing or compiling the subquery
 * standalone, nesting it inside operators the semi-join does not support)
 * throws loudly instead of degrading into an unencodable fragment.
 */
final readonly class OuterRef
{
    /**
     * @param string $path Bare outer field path (for example `_id` or `shop`).
     */
    public function __construct(
        public string $path,
    ) {
        if (trim($path) === '') {
            throw new InvalidArgumentException('outerRef() requires a non-empty field path.');
        }

        if (str_starts_with($path, '$')) {
            throw new InvalidArgumentException(
                'outerRef() expects a bare field path without a `$` prefix.',
            );
        }
    }
}
