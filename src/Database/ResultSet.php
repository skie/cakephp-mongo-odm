<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use Cake\Collection\Collection;
use Cake\Collection\Iterator\BufferedIterator;
use Cake\Datasource\ResultSetInterface;

/**
 * Generic database result set for raw MongoDB rows.
 *
 * Mongo cursors are single-pass iterators, so rows are buffered on
 * construction: `first()` / `count()` / `toArray()` can be combined on one
 * result set (mirrors `ODM\ResultSet`).
 *
 * @template TKey
 * @template TValue
 * @implements \Cake\Datasource\ResultSetInterface<TKey, TValue>
 * @extends \Cake\Collection\Collection<TKey, TValue>
 */
class ResultSet extends Collection implements ResultSetInterface
{
    /**
     * @param iterable<array-key, mixed> $items Raw cursor rows.
     */
    public function __construct(iterable $items)
    {
        parent::__construct(new BufferedIterator($items));
    }
}
