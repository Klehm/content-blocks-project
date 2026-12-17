<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Form;

use ContentBlocks\Form\Type\LinkType;
use ContentBlocks\Kit\Security\SafeLinkConstraint;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The kit's link fields: the core's LinkType (a URL or a page reference),
 * a plain URL on a core that predates it.
 *
 * @see docs/guide/links.md
 */
final class LinkField
{
    /** @return class-string<FormTypeInterface> */
    public static function type(): string
    {
        return class_exists(LinkType::class) ? LinkType::class : UrlType::class;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public static function options(array $options): array
    {
        return $options + [
            'required' => false,
            'default_protocol' => null,
            'constraints' => [
                new Assert\Length(max: 1024),
                new SafeLinkConstraint(references: self::type() !== UrlType::class),
            ],
        ];
    }
}
