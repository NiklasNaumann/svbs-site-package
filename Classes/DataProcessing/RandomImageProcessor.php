<?php

declare(strict_types=1);

namespace SvBadSchwartau\SvBadSchwartau\DataProcessing;

use TYPO3\CMS\Core\Resource\Exception as ResourceException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

final class RandomImageProcessor implements DataProcessorInterface
{
    public function __construct(private readonly ResourceFactory $resourceFactory) {}

    public function process(
        ContentObjectRenderer $cObj,
        array $contentObjectConfiguration,
        array $processorConfiguration,
        array $processedData
    ): array {
        $data = $processedData['data'];
        $sources = $cObj->getRecords('tx_svbadschwartau_image_source', [
            'pidInList' => (string)(int)$data['pid'],
            'where' => 'parent_uid=' . (int)$data['uid'],
        ]);

        // Give each source equal weight and only scan further folders if necessary.
        shuffle($sources);
        foreach ($sources as $source) {
            $identifier = trim((string)$source['folder']);
            if ($identifier === '') {
                continue;
            }
            try {
                $folder = $this->resourceFactory->getFolderObjectFromCombinedIdentifier($identifier);
                $storage = $folder->getStorage();
                if (!$storage->isOnline() || !$storage->isPublic()) {
                    continue;
                }
                $images = array_filter($folder->getFiles(), static fn(File $file): bool =>
                    $file->isType(FileType::IMAGE)
                    && in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)
                    && !$file->isMissing()
                );
            } catch (ResourceException) {
                // A folder may have been moved or removed since the element was saved.
                continue;
            }
            if ($images !== []) {
                $processedData['randomImage'] = $images[array_rand($images)];
                $processedData['randomImageLink'] = (string)$source['link_target'];
                break;
            }
        }

        return $processedData;
    }
}
