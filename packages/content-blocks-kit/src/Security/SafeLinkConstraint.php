<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Security;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Refuses a link whose scheme {@see SafeLink} does not allow.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class SafeLinkConstraint extends Constraint
{
    public string $message = 'cb_kit.link.unsafe_scheme';

    /**
     * @param bool $references let a `cb-link:` reference through: the core's
     *      LinkType checks it, and it is resolved before any view reads it
     * @param list<string>|null $groups
     */
    #[HasNamedArguments]
    public function __construct(
        public bool $references = false,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    public function validatedBy(): string
    {
        return SafeLinkConstraintValidator::class;
    }
}
