<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Controller;

use ContentBlocks\Controller\LinkController;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkSuggestion;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use ContentBlocks\Tests\Link\FakeLinkProvider;
use Symfony\Component\HttpFoundation\Request;

final class LinkControllerTest extends ControllerTestCase
{
    /** @param list<LinkProviderInterface> $providers */
    private function controller(array $providers, ?AccessCheckerInterface $access = null): LinkController
    {
        return new LinkController(
            $this->makeEm([$this->makeArea(1)]),
            $access ?? $this->makeAccessChecker(),
            new LinkProviderRegistry($providers),
        );
    }

    /**
     * @param array<string, string> $extra
     *
     * @return array<string, mixed>
     */
    private function json(LinkController $controller, string $query = '', array $extra = []): array
    {
        $response = $controller->suggestions(1, new Request(['q' => $query] + $extra));
        $this->assertSame(200, $response->getStatusCode());

        return json_decode((string) $response->getContent(), true);
    }

    public function testSuggestionsAreGroupedByProviderWithTheirToken(): void
    {
        $payload = $this->json($this->controller([
            new FakeLinkProvider('page'),
            new FakeLinkProvider('product', ['SKU:1' => 'about-chair']),
        ]), 'about');

        $this->assertSame([
            ['key' => 'page', 'label' => 'Pages', 'items' => [
                ['token' => 'cb-link:page:42', 'label' => 'About', 'hint' => '/about'],
            ]],
            ['key' => 'product', 'label' => 'Pages', 'items' => [
                ['token' => 'cb-link:product:SKU%3A1', 'label' => 'About-chair', 'hint' => '/about-chair'],
            ]],
        ], $payload['groups']);
    }

    public function testAProviderWithNothingToSuggestHasNoGroup(): void
    {
        $this->assertSame([], $this->json($this->controller([new FakeLinkProvider()]), 'nothing')['groups']);
    }

    public function testOneProviderCanBeAsked(): void
    {
        $payload = $this->json($this->controller([
            new FakeLinkProvider('page'),
            new FakeLinkProvider('product', ['7' => 'chair']),
        ]), '', ['provider' => 'product']);

        $this->assertSame(['product'], array_column($payload['groups'], 'key'));
    }

    public function testAProviderThatThrowsIsLeftOut(): void
    {
        $broken = new FakeLinkProvider('page');
        $broken->throws = true;

        $payload = $this->json($this->controller([$broken, new FakeLinkProvider('product', ['7' => 'chair'])]));

        $this->assertSame(['product'], array_column($payload['groups'], 'key'));
    }

    public function testResultsAreCappedAndTheContextIsThePreviewOfTheArea(): void
    {
        $spy = new SpyLinkProvider();

        $payload = $this->json($this->controller([$spy]));

        $this->assertCount(LinkController::LIMIT, $payload['groups'][0]['items']);
        $this->assertSame(RenderMode::PREVIEW, $spy->context?->mode);
        $this->assertSame(1, $spy->context?->area?->getId());
    }

    public function testALongerListCanBeAskedWithinBounds(): void
    {
        $spy = new SpyLinkProvider();
        $count = fn (string $limit): int => \count(
            $this->json($this->controller([$spy]), '', ['limit' => $limit])['groups'][0]['items'],
        );

        $this->assertSame(30, $count('30'));
        $this->assertSame(LinkController::MAX_LIMIT, $count('500'));
        $this->assertSame(1, $count('0'));
    }

    public function testTheAreaMustBeEditable(): void
    {
        $deny = $this->createMock(AccessCheckerInterface::class);
        $deny->method('canEdit')->willReturn(false);

        $this->expectException(ContentBlocksAccessDeniedException::class);
        $this->controller([new FakeLinkProvider()], $deny)->suggestions(1, new Request());
    }

    public function testAnUnknownAreaIsA404(): void
    {
        $response = $this->controller([new FakeLinkProvider()])->suggestions(2, new Request());

        $this->assertSame(404, $response->getStatusCode());
    }
}

/**
 * Returns more than asked, to check the controller caps it.
 */
final class SpyLinkProvider implements LinkProviderInterface
{
    public ?LinkContext $context = null;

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
        $this->context = $context;

        return array_map(
            static fn (int $i): LinkSuggestion => new LinkSuggestion((string) $i, 'Page ' . $i),
            range(1, $limit + 5),
        );
    }

    public function resolveMany(array $ids, LinkContext $context): array
    {
        return [];
    }
}
