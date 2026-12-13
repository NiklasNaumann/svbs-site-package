<?php

declare(strict_types=1);

namespace TYPO3\CMS\Core\Resource {
    class Exception extends \Exception {}
    enum FileType { case IMAGE; case TEXT; }

    final class File
    {
        public function __construct(
            private string $extension,
            private FileType $type = FileType::IMAGE,
            private bool $missing = false,
        ) {}
        public function isType(FileType $type): bool { return $this->type === $type; }
        public function getExtension(): string { return $this->extension; }
        public function isMissing(): bool { return $this->missing; }
    }

    final class Folder
    {
        public function __construct(private array $files, private bool $public = true) {}
        public function getStorage(): self { return $this; }
        public function isOnline(): bool { return true; }
        public function isPublic(): bool { return $this->public; }
        public function getFiles(): array { return $this->files; }
    }

    final class ResourceFactory
    {
        public function __construct(private array $folders) {}
        public function getFolderObjectFromCombinedIdentifier(string $id): Folder
        {
            return $this->folders[$id] ?? throw new Exception();
        }
    }
}

namespace TYPO3\CMS\Frontend\ContentObject {
    interface DataProcessorInterface {}
    final class ContentObjectRenderer
    {
        public array $sources = [];
        public function getRecords(string $table, array $query): array
        {
            if ($table !== 'tx_svbadschwartau_image_source'
                || $query['where'] !== 'parent_uid=42' || $query['pidInList'] !== '3') {
                throw new \RuntimeException('Incorrect source selection');
            }
            return $this->sources;
        }
    }
}

namespace {
    use SvBadSchwartau\SvBadSchwartau\DataProcessing\RandomImageProcessor;
    use TYPO3\CMS\Core\Resource\{File, FileType, Folder, ResourceFactory};
    use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

    require __DIR__ . '/../../Classes/DataProcessing/RandomImageProcessor.php';

    $a = new File('JPG');
    $b = new File('webp');
    $processor = new RandomImageProcessor(new ResourceFactory([
        '1:/a/' => new Folder([$a]),
        '2:/b/' => new Folder([$b]),
        '1:/empty/' => new Folder([]),
        '1:/private/' => new Folder([$a], false),
        '1:/invalid/' => new Folder([new File('jpg', FileType::TEXT), new File('png', missing: true), new File('svg')]),
    ]));
    $renderer = new ContentObjectRenderer();
    $data = ['data' => ['uid' => 42, 'pid' => 3]];
    $render = static fn() => $processor->process($renderer, [], [], $data);
    foreach (['1:/gone/', '1:/empty/', '1:/private/', '1:/invalid/'] as $folder) {
        $renderer->sources[] = ['folder' => $folder, 'link_target' => 'https://example.org/invalid'];
    }
    if ($render() !== $data) {
        throw new RuntimeException('Invalid sources must not produce an image');
    }
    $renderer->sources[] = ['folder' => '2:/b/', 'link_target' => ''];
    if ($render() !== $data + ['randomImage' => $b, 'randomImageLink' => '']) {
        throw new RuntimeException('Unlinked fallback failed');
    }
    $renderer->sources[4]['link_target'] = 'https://example.org/b';
    $renderer->sources[] = ['folder' => '1:/a/', 'link_target' => 't3://page?uid=7'];
    for ($i = 0; $i < 50; ++$i) {
        $result = $render();
        $expected = match ($result['randomImage']) {
            $a => 't3://page?uid=7',
            $b => 'https://example.org/b',
        };
        if ($result['randomImageLink'] !== $expected) {
            throw new RuntimeException('Image and link do not belong to the same folder');
        }
    }
    foreach (['1:/a/,1:/empty/' => $a, '1:/gone/, 2:/b/,1:/private/' => $b] as $folders => $image) {
        $renderer->sources = [['folder' => $folders, 'link_target' => 't3://page?uid=93']];
        if ($render() !== $data + ['randomImage' => $image, 'randomImageLink' => 't3://page?uid=93']) {
            throw new RuntimeException('Multi-folder source lost its image or shared link');
        }
    }
    echo "Random image checks passed (controlled API doubles)\n";
}
