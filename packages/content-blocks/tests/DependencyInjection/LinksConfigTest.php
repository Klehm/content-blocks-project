<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\DependencyInjection;

use ContentBlocks\ContentBlocksBundle;
use ContentBlocks\Link\AreaLinkProvider;
use ContentBlocks\Link\LinkTokenResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Loader\DefinitionFileLoader;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * `content_blocks.links`: the area provider is opt-in, the resolver always on.
 */
final class LinksConfigTest extends TestCase
{
    public function testTheAreaProviderIsOffByDefault(): void
    {
        $this->assertFalse($this->build([])->hasDefinition(AreaLinkProvider::class));
    }

    public function testTheAreaProviderIsTaggedWhenEnabled(): void
    {
        $definition = $this->build(['links' => ['areas' => true]])->getDefinition(AreaLinkProvider::class);

        $this->assertTrue($definition->hasTag('content_blocks.link_provider'));
    }

    public function testTheTokenResolverRunsLastInTheChain(): void
    {
        $tags = $this->build([])->getDefinition(LinkTokenResolver::class)->getTag('content_blocks.block_data_resolver');

        $this->assertSame([['priority' => LinkTokenResolver::PRIORITY]], $tags);
        $this->assertLessThan(0, LinkTokenResolver::PRIORITY);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function build(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
        $instanceof = [];

        $configDir = \dirname(__DIR__, 2) . '/config';
        $loader = new PhpFileLoader($container, new FileLocator($configDir));

        (new ContentBlocksBundle())->loadExtension(
            $this->processConfig($config),
            new ContainerConfigurator($container, $loader, $instanceof, $configDir, 'services.php'),
            $container,
        );

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function processConfig(array $config): array
    {
        $configDir = \dirname(__DIR__, 2) . '/config';
        $treeBuilder = new TreeBuilder('content_blocks');
        $loader = new DefinitionFileLoader($treeBuilder, new FileLocator($configDir));

        (new ContentBlocksBundle())->configure(
            new DefinitionConfigurator($treeBuilder, $loader, $configDir, 'services.php'),
        );

        return (new Processor())->process($treeBuilder->buildTree(), [$config]);
    }
}
