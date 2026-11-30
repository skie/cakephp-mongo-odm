<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Enum;

/**
 * Defines the operations supported by deferred condition predicates.
 *
 * Own vocabulary mirror with the identical upstream case set, so
 * predicate spelling stays aligned with CakePHP. The vendor 5.4 has
 * no equivalent (upstream `@since 6.0.0`) and conditional framework
 * use is banned — hence the mirror instead of a reuse. Resolution
 * is BSON-native (see {@see Predicate}).
 *
 * @ported-from \Cake\Database\Enum\PredicateOperation
 */
enum PredicateOperation
{
    /**
     * Equality comparison.
     */
    case EQUALS;

    /**
     * Inequality comparison.
     */
    case NOT_EQUALS;

    /**
     * Greater-than comparison.
     */
    case GREATER_THAN;

    /**
     * Greater-than-or-equal comparison.
     */
    case GREATER_THAN_OR_EQUALS;

    /**
     * Less-than comparison.
     */
    case LESS_THAN;

    /**
     * Less-than-or-equal comparison.
     */
    case LESS_THAN_OR_EQUALS;

    /**
     * Pattern matching (`$regex`).
     */
    case LIKE;

    /**
     * Negated pattern matching.
     */
    case NOT_LIKE;

    /**
     * Raw regex matching (`$regex` verbatim, no `%` / `_` translation).
     */
    case REGEX;

    /**
     * Negated raw regex matching.
     */
    case NOT_REGEX;

    /**
     * Membership in a value list.
     */
    case IN;

    /**
     * Exclusion from a value list.
     */
    case NOT_IN;

    /**
     * Membership or a null field.
     */
    case IN_OR_NULL;

    /**
     * Exclusion or a null field.
     */
    case NOT_IN_OR_NULL;

    /**
     * Inclusive range comparison.
     */
    case BETWEEN;

    /**
     * Exclusion from an inclusive range.
     */
    case NOT_BETWEEN;

    /**
     * Unconditional null check.
     */
    case IS_NULL;

    /**
     * Unconditional non-null check.
     */
    case IS_NOT_NULL;

    /**
     * Null-safe inequality comparison (`$ne` semantics, documented).
     */
    case IS_DISTINCT_FROM;

    /**
     * Null-safe equality comparison (bare equality, documented).
     */
    case IS_NOT_DISTINCT_FROM;

    /**
     * Comparison using an explicit trusted BSON operator.
     */
    case COMPARISON;
}
