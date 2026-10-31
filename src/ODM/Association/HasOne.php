<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM\Association;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\QueryInterface;
use Cake\Utility\Inflector;
use Closure;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\Loader\LookupLoader;
use Crustum\Mongo\ODM\Association\Loader\SelectLoader;
use Override;

/**
 * Represents a one-to-one relationship from the source document.
 *
 * @inspired-by \Cake\ORM\Association\HasOne
 */
class HasOne extends Association
{
    /** Valid loading strategies for this association. */
    /**
     * @var array<string>
     */
    protected array $validStrategies = [self::STRATEGY_SELECT, self::STRATEGY_LOOKUP];

    /**
     * Gets the relationship type.
     *
     * @return string
     */
    public function type(): string
    {
        return self::ONE_TO_ONE;
    }

    /**
     * Gets the default loading strategy.
     *
     * @return string
     */
    #[Override]
    protected function defaultStrategy(): string
    {
        return self::STRATEGY_LOOKUP;
    }

    /**
     * The source document owns the foreign key.
     *
     * @return bool
     */
    #[Override]
    public function isOwningSide(): bool
    {
        return true;
    }

    /**
     * Saves the associated target document and back-fills the foreign key.
     *
     * @param \Cake\Datasource\EntityInterface $document The source document.
     * @param array<string, mixed> $options Save options.
     * @return \Cake\Datasource\EntityInterface|false
     */
    #[Override]
    public function saveAssociated(EntityInterface $document, array $options = []): EntityInterface|false
    {
        $targetEntity = $document->get($this->getProperty());
        if (!$targetEntity instanceof EntityInterface) {
            return $document;
        }

        $foreignKeys = array_values(array_filter(
            (array)$this->getForeignKey(),
            is_string(...),
        ));
        $properties = array_combine(
            $foreignKeys,
            $document->extract((array)$this->getBindingKey()),
        );
        $targetEntity->patch($properties, ['guard' => false]);

        if (!$this->getTarget()->save($targetEntity, $options)) {
            $targetEntity->unset(array_keys($properties));

            return false;
        }

        return $document;
    }

    /**
     * Gets the target foreign key.
     *
     * @return array<string>|string|null
     */
    #[Override]
    public function getForeignKey(): string|array|false|null
    {
        return $this->foreignKey ??= $this->_modelKey($this->repositoryAlias($this->getSource()));
    }

    /**
     * Gets the target property name.
     *
     * @return string
     */
    #[Override]
    public function getProperty(): string
    {
        return $this->propertyName ??= Inflector::underscore(Inflector::singularize($this->name));
    }

    /**
     * Builds the has-one eager-loader callable.
     *
     * @param array<string, mixed> $options Loader options.
     * @return \Closure
     */
    public function eagerLoader(array $options): Closure
    {
        $loaderOptions = [
            'finder' => fn(): QueryInterface => $this->getTarget()->find(),
            'foreignKey' => $this->getForeignKey(),
            'bindingKey' => $this->getBindingKey(),
            'nestKey' => $this->getProperty(),
            'associationType' => $this->type(),
            'strategy' => $this->getStrategy(),
            'conditions' => $this->getConditions(),
        ];
        if ($this->usesLookup($options)) {
            return (new LookupLoader(['association' => $this]))->buildEagerLoader($options + $loaderOptions);
        }

        return (new SelectLoader($loaderOptions))->buildEagerLoader($options);
    }

    /**
     * Builds a lookup pipeline for the association.
     *
     * @param array<string, mixed> $options Pipeline options.
     * @return list<array<string, mixed>>
     */
    public function buildPipeline(array $options = []): array
    {
        $builder = $this->buildAggregation();
        $property = $this->getProperty();
        $lookupAlias = $this->containedLookupAlias($property, $options);
        $pipelineOptions = $this->mergePipelineConditions($options);
        $disableForeignKey = ($options['foreignKey'] ?? $this->getForeignKey()) === false;

        $lookup = $builder->lookup($this->getTarget()->getCollection())->alias($lookupAlias);

        if ($disableForeignKey) {
            [$subPipelineOptions, $parentLet] = $this->subPipelineParentScope($pipelineOptions);
            if ($parentLet !== []) {
                $lookup->let($parentLet);
            }

            $lookup->pipeline(function (AggregationBuilder $sub) use ($subPipelineOptions): void {
                $this->applyLookupSubPipeline($sub, $subPipelineOptions, true);
            });
        } else {
            $foreignKey = $options['foreignKey'] ?? $this->getForeignKey();
            $this->assertJoinKeyCounts($foreignKey, $this->getBindingKey());
            $this->attachLookupKeys(
                $lookup,
                $this->prefixLookupFields($this->fieldNames($this->getBindingKey()), $options),
                $this->fieldNames($foreignKey),
                $pipelineOptions,
                true,
                true,
            );
        }

        $builder->unwind('$' . $lookupAlias, [
            'preserveNullAndEmptyArrays' => $this->unwindPreservesNull($options),
        ]);
        $this->nestContainedLookup($builder, $property, $options, $lookupAlias);

        $postOptions = $options;
        if (!empty($options['matching']) && !empty($options['conditions'])) {
            $postOptions['conditions'] = $this->prefixMatchConditions($options['conditions'], $lookupAlias);
            $this->applyPipelineOptions($builder, $postOptions);
        } elseif (!empty($options['matching'])) {
            $this->applyPipelineOptions($builder, $postOptions);
        }

        if (!empty($options['negateMatch']) && empty($options['deferNegateMatch'])) {
            $builder->match([$lookupAlias => null]);
        }

        return $builder->getPipeline();
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function cascadeDelete(EntityInterface $document, array $options = []): bool
    {
        return (new DependentDeleteHelper())->cascadeDelete($this, $document, $options);
    }
}
