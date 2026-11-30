<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

/**
 * Sets (or clears) the `$jsonSchema` validator of a collection.
 */
class SetValidator extends Action
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param array<string, mixed>|null $validator The `$jsonSchema` rules or null
     * @param array<string, mixed>|null $previousValidator Pre-image captured at record time for inversion
     * @param bool $previousCaptured Whether the pre-image was actually captured
     *   (`previousValidator` being null is ambiguous: it can mean "no validator",
     *   which restores as a clear, or "not captured", which is irreversible)
     */
    public function __construct(
        protected string $collection,
        protected ?array $validator,
        protected ?array $previousValidator = null,
        protected bool $previousCaptured = false,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'setValidator';
    }

    /**
     * Returns the collection name.
     *
     * @return string
     */
    public function getCollectionName(): string
    {
        return $this->collection;
    }

    /**
     * Returns the validator.
     *
     * @return array<string, mixed>|null
     */
    public function getValidator(): ?array
    {
        return $this->validator;
    }

    /**
     * Returns the pre-image validator captured at record time, if any.
     *
     * `Plan::executeInverse()` and `RecordingAdapter` replay this value
     * instead of nulling the validator.
     *
     * @return array<string, mixed>|null
     */
    public function getPreviousValidator(): ?array
    {
        return $this->previousValidator;
    }

    /**
     * Whether a pre-image was captured for inversion.
     *
     * @return bool
     */
    public function hasPreviousValidator(): bool
    {
        return $this->previousCaptured;
    }
}
