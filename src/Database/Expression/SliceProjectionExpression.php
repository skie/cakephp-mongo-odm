<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Expression;

use Closure;
use Override;

class SliceProjectionExpression extends AbstractExpression
{
    /**
     * The array field name
     *
     * @var string
     */
    protected string $field;

    /**
     * The number of elements to skip first
     *
     * @var int
     */
    protected int $skip;

    /**
     * The number of elements to return
     *
     * @var int
     */
    protected int $limit;

    /**
     * Constructor
     *
     * @param string $field Array field name
     * @param int $skip The number of elements to skip first
     * @param int $limit The number of elements to return
     */
    public function __construct(string $field, int $skip, int $limit)
    {
        $this->field = $field;
        $this->skip = $skip;
        $this->limit = $limit;
    }

    /**
     * Traverse the expression tree
     *
     * A `$slice` spec carries no nested expressions (field name plus two
     * integers), so traversal visits this node only.
     *
     * @param \Closure $callback Callback function
     * @return $this
     */
    #[Override]
    public function traverse(Closure $callback): static
    {
        $callback($this);

        return $this;
    }

    /**
     * Compile the expression to MongoDB query format
     *
     * The find-projection form (`{field: {$slice: [skip, limit]}}`) for
     * `options.projection` — not the aggregation-expression form
     * (`{$slice: [<array>, <pos>, <n>]}`), which is built by
     * {@see \Crustum\Mongo\Database\FunctionsBuilder::slice()}.
     *
     * @return array<string, mixed>
     */
    protected function compile(): array
    {
        return [
            $this->field => [
                '$slice' => [$this->skip, $this->limit],
            ],
        ];
    }

    /**
     * Get the compiled conditions
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function getConditions(): array
    {
        return $this->compile();
    }
}
