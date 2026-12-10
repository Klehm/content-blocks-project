<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\DependencyInjection;

use ContentBlocks\ContentBlocksBundle;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\Cache\CachingBlockRenderer;
use ContentBlocks\Rendering\Cache\RenderCacheInvalidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Loader\DefinitionFileLoader;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * `content_blocks.render_cache`: off by default, the outermost decorator of
 * the renderer once on.
 */
final class RenderCacheConfigTest extends TestCase
{
    public function testItIsOffByDefault(): void
    {
        $container = $this->build([]);

        $this->assertFalse($container->hasDefinition(CachingBlockRenderer::class));
        $this->assertFalse($container->hasDefinition(RenderCacheInvalidator::class));
    }

    public function testOnItDecoratesTheRendererLast(): void
    {
        $container = $this->build(['render_cache' => true]);

        $definition = $container->getDefinition(CachingBlockRenderer::class);
        $this->assertSame([BlockRendererInterface::class, null, -1024], $definition->getDecoratedService());
        $this->assertEquals(new Reference('cache.app'), $definition->getArgument(2));
        $this->assertSame(86400, $definition->getArgument(8));
        $this->assertTrue(
            $container->getDefinition(RenderCacheInvalidator::class)->hasTag('kernel.event_listener'),
        );
    }

    public function testThePoolAndTheTtlAreTheHosts(): void
    {
        $container = $this->build(['render_cache' => ['pool' => 'cache.pages', 'ttl' => 60]]);

        $definition = $container->getDefinition(CachingBlockRenderer::class);
        $this->assertEquals(new Reference('cache.pages'), $definition->getArgument(2));
        $this->assertSame(60, $definition->getArgument(8));
    }

    // The sandbox turns it on for its browser suite only. Through the real
    // merge: from Symfony 8.2 a canBeEnabled() node resolves the env var
    // there, at compile time, and a container compiled without it is off.
    public function testAnEnvVariableDecidesAtRuntime(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', \dirname(__DIR__, 2));
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter('env(CB_RENDER_CACHE)', '0');
        $container->registerExtension((new ContentBlocksBundle())->getContainerExtension());
        $container->loadFromExtension('content_blocks', [
            'render_cache' => ['enabled' => '%env(bool:CB_RENDER_CACHE)%'],
        ]);

        (new MergeExtensionConfigurationPass())->process($container);

        $enabled = $container->getDefinition(CachingBlockRenderer::class)->getArgument(10);
        $this->assertIsString($enabled);
        $this->assertStringContainsString('CB_RENDER_CACHE', $enabled);
    }

    // Each compile is a new token, so a deploy never serves an old render.
    public function testEachContainerStartsOnNewKeys(): void
    {
        $a = $this->build(['render_cache' => true])->getDefinition(CachingBlockRenderer::class);
        $b = $this->build(['render_cache' => true])->getDefinition(CachingBlockRenderer::class);

        $this->assertNotSame($a->getArgument(7), $b->getArgument(7));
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
     * Runs the raw array through the bundle's own definition, so this test sees
     * exactly what Symfony would hand loadExtension() — defaults filled in and
     * invalid values rejected.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function processConfig(array $config): array
    {
        $configDir = \dirname(__DIR__, 2) . '/config';
        $treeBuilder = new TreeBuilder('content_blocks');
        // configure() never calls import(), so the loader is only here to
        // satisfy the signature.
        $loader = new DefinitionFileLoader($treeBuilder, new FileLocator($configDir));

        (new ContentBlocksBundle())->configure(
            new DefinitionConfigurator($treeBuilder, $loader, $configDir, 'services.php'),
        );

        return (new Processor())->process($treeBuilder->buildTree(), [$config]);
    }
}
