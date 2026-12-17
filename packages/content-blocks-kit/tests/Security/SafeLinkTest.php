<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Security;

use ContentBlocks\Form\Type\LinkType;
use ContentBlocks\Kit\Block\ButtonBlock;
use ContentBlocks\Kit\Security\SafeLink;
use ContentBlocks\Kit\Security\SafeLinkConstraint;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Link\ResolvedLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

final class SafeLinkTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function safeLinks(): iterable
    {
        yield 'https' => ['https://example.com/a?b=c'];
        yield 'http' => ['http://example.com'];
        yield 'mailto' => ['mailto:hello@example.com'];
        yield 'tel' => ['tel:+33100000000'];
        yield 'relative' => ['/shop'];
        yield 'anchor' => ['#top'];
        yield 'protocol-relative' => ['//cdn.example.com/x'];
        yield 'bare path with a colon later' => ['page?at=12:30'];
        yield 'empty' => [''];
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeLinks(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'upper case' => ['JaVaScRiPt:alert(1)'];
        yield 'tab inside the scheme' => ["java\tscript:alert(1)"];
        yield 'newline inside the scheme' => ["java\nscript:alert(1)"];
        yield 'leading spaces' => ['   javascript:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
    }

    #[DataProvider('safeLinks')]
    public function testASafeLinkIsKept(string $url): void
    {
        $this->assertTrue(SafeLink::isSafe($url));
        $this->assertSame($url, SafeLink::filter($url));
    }

    #[DataProvider('unsafeLinks')]
    public function testAnUnsafeLinkIsEmptied(string $url): void
    {
        $this->assertFalse(SafeLink::isSafe($url));
        $this->assertSame('', SafeLink::filter($url));
    }

    public function testANonStringIsEmptied(): void
    {
        $this->assertSame('', SafeLink::filter(['javascript:alert(1)']));
    }

    // The form refuses what the render would have emptied anyway.
    public function testTheButtonFormRefusesAJavascriptLink(): void
    {
        $this->assertTrue($this->submitButton('/contact'));
        $this->assertFalse($this->submitButton('javascript:alert(1)'));
    }

    // Resolved before any view: one left over is never printed.
    public function testAReferenceIsNotALinkTheViewPrints(): void
    {
        $this->assertSame('', SafeLink::filter('cb-link:page:1'));
    }

    public function testTheConstraintLetsAReferenceThroughOnlyWhenAsked(): void
    {
        $validator = Validation::createValidator();

        $this->assertCount(1, $validator->validate('cb-link:page:1', new SafeLinkConstraint()));
        $this->assertCount(0, $validator->validate('cb-link:page:1', new SafeLinkConstraint(references: true)));
        $this->assertCount(1, $validator->validate('javascript:x', new SafeLinkConstraint(references: true)));
    }

    public function testTheButtonFormTakesAReferenceToAKnownPage(): void
    {
        $this->assertTrue($this->submitButton('cb-link:page:42', withPages: true));
        $this->assertFalse($this->submitButton('cb-link:page:99', withPages: true));
        $this->assertFalse($this->submitButton('javascript:alert(1)', withPages: true));
    }

    public function testWithoutAProviderAReferenceIsRefused(): void
    {
        $this->assertFalse($this->submitButton('cb-link:page:42'));
    }

    private function submitButton(string $url, bool $withPages = false): bool
    {
        $block = new ButtonBlock();
        $builder = Forms::createFormFactoryBuilder();
        if ($withPages) {
            $providers = new LinkProviderRegistry([new class () implements LinkProviderInterface {
                public function getKey(): string
                {
                    return 'page';
                }

                public function getLabel(): string
                {
                    return 'Pages';
                }

                public function search(string $query, LinkContext $context, int $limit): array
                {
                    return [];
                }

                public function resolveMany(array $ids, LinkContext $context): array
                {
                    return \in_array('42', $ids, true) ? ['42' => new ResolvedLink('/about')] : [];
                }
            }]);
            $builder->addType(new LinkType($providers, new LinkResolver($providers)));
        }
        $factory = $builder
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new \ContentBlocks\Form\Extension\TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->getFormFactory();
        $builder = $factory->createBuilder(FormType::class, $block->getDefaultData());
        $block->buildForm($builder, $block->getDefaultData());
        $form = $builder->getForm();
        $form->submit(['url' => $url] + $block->getDefaultData(), false);

        return $form->get('url')->isValid();
    }
}
