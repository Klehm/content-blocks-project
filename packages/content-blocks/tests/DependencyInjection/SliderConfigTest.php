<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\DependencyInjection;

use ContentBlocks\ContentBlocksBundle;
use ContentBlocks\Form\Type\SectionSettingsType;
use ContentBlocks\Form\Type\SliderOptionsType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Loader\DefinitionFileLoader;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * `content_blocks.slider.hidden_options` reaches the two forms that offer
 * the slider options.
 */
final class SliderConfigTest extends TestCase
{
    public function testNothingIsHiddenByDefault(): void
    {
        $this->assertSame([], $this->build([])->getParameter('content_blocks.slider.hidden_options'));
    }

    public function testBothFormsReceiveTheList(): void
    {
        $container = $this->build(['slider' => ['hidden_options' => ['drag', 'hoverSpeed']]]);

        $this->assertSame(['drag', 'hoverSpeed'], $container->getParameter('content_blocks.slider.hidden_options'));
        foreach ([SectionSettingsType::class, SliderOptionsType::class] as $type) {
            $value = $container->getDefinition($type)->getBindings()['array $hiddenSliderOptions']->getValues()[0];
            $this->assertSame(['drag', 'hoverSpeed'], $container->getParameterBag()->resolveValue($value), $type);
        }
    }

    // A slider without its switch or its slide count is not a slider.
    public function testAnOptionThatCannotBeHiddenIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->build(['slider' => ['hidden_options' => ['perView']]]);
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
        $treeBuilder = new TreeBuilder('content_blocks');
        $definitions = new DefinitionFileLoader($treeBuilder, new FileLocator($configDir));
        (new ContentBlocksBundle())->configure(
            new DefinitionConfigurator($treeBuilder, $definitions, $configDir, 'services.php'),
        );

        (new ContentBlocksBundle())->loadExtension(
            (new Processor())->process($treeBuilder->buildTree(), [$config]),
            new ContainerConfigurator($container, $loader, $instanceof, $configDir, 'services.php'),
            $container,
        );

        return $container;
    }
}
