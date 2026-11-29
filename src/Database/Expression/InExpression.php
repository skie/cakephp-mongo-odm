<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Expression;

use Closure;
use InvalidArgumentException;
use Override;

class InExpression extends AbstractExpression
{
    /**
     * The field name
     *
     * @var string
     */
    protected string $field;

    /**
     * The values to compare against.
     *
     * Stays uncompiled until `compile()` runs so a non-list value
     * (for example a subquery, which BSON cannot express inline)
     * fails there with a clear message instead of degrading
     * silently during traversal.
     *
     * @var \Crustum\Mongo\Database\Expression\MongoExpressionInterface|array<int, mixed>
     */
    protected array|MongoExpressionInterface $values;

    /**
     * The Mongo operator (`$in` or `$nin`)
     *
     * @var string
     */
    protected string $operator;

    /**
     * Constructor
     *
     * @param string $field Field name
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|array<int, mixed> $values Array of values, or an expression the BSON layer resolves
     * @param string $operator The Mongo operator (`$in` or `$nin`)
     */
    public function __construct(string $field, array|MongoExpressionInterface $values, string $operator = '$in')
    {
        $this->field = $field;
        $this->values = $values;
        $this->operator = $operator;
    }

    /**
     * Traverse the expression tree
     *
     * @param \Closure $callback Callback function
     * @return $this
     */
    #[Override]
    public function traverse(Closure $callback): static
    {
        $callback($this);

        if (is_array($this->values)) {
            foreach ($this->values as $value) {
                if ($value instanceof MongoExpressionInterface) {
                    $value->traverse($callback);
                }
            }
        }

        return $this;
    }

    /**
     * Compile the expression to MongoDB query format.
     *
     * A non-list value (for example a subquery, which has no BSON
     * `$in` form) fails here with a clear message instead of
     * degrading into an unencodable fragment downstream.
     *
     * @return array<string, mixed>
     */
    protected function compile(): array
    {
        if (!is_array($this->values)) {
            throw new InvalidArgumentException(
                'IN conditions require a value list. Resolve sub-finds to lists before use, ' .
                'or scope the subquery with whereExists()/whereInQuery() for a server-side semi-join.',
            );
        }

        $values = array_map(
            function (mixed $value): mixed {
                if ($value instanceof MongoExpressionInterface) {
                    return $value->getConditions();
                }

                return $value;
            },
            $this->values,
        );

        $this->conditions = [
            $this->field => [
                $this->operator => $values,
            ],
        ];

        return $this->conditions;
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
