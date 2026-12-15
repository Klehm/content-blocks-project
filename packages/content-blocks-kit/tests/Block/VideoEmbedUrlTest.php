<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Kit\Block\VideoBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/** A YouTube page pasted as the video file is refused with its block's name. */
final class VideoEmbedUrlTest extends TestCase
{
    #[DataProvider('embedUrls')]
    public function testAYoutubeOrVimeoPageIsRefused(string $url): void
    {
        $errors = $this->errors($url);

        $this->assertSame(['cb_kit.block.video.embed_url'], $errors);
    }

    /** @return iterable<string, array{string}> */
    public static function embedUrls(): iterable
    {
        yield 'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ'];
        yield 'short link' => ['https://youtu.be/dQw4w9WgXcQ'];
        yield 'vimeo' => ['https://vimeo.com/76979871'];
    }

    public function testAFileOrNothingPasses(): void
    {
        $this->assertSame([], $this->errors('/uploads/content-blocks/clip.mp4'));
        $this->assertSame([], $this->errors('https://cdn.example.test/clip.webm'));
        // A bare 11-character id is an Embed shortcut, not a file path.
        $this->assertSame([], $this->errors('dQw4w9WgXcQ'));
        $this->assertSame([], $this->errors(''));
    }

    /** @return list<string> */
    private function errors(string $src): array
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addTypeExtension(new \ContentBlocks\Form\Extension\TranslatableFieldTypeExtension())
            ->addTypeExtension(new \ContentBlocks\Form\Extension\SidebarLayoutTypeExtension())
            ->getFormFactory();
        $block = new VideoBlock();
        $builder = $factory->createBuilder(FormType::class, $block->getDefaultData());
        $block->buildForm($builder, $block->getDefaultData());
        $form = $builder->getForm();
        $form->submit(['src' => $src] + $block->getDefaultData(), false);

        $messages = [];
        foreach ($form->get('src')->getErrors() as $error) {
            $messages[] = $error->getMessageTemplate();
        }

        return $messages;
    }
}
