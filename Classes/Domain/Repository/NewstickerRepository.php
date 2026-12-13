<?php

declare(strict_types=1);

namespace SvBadSchwartau\SvBadSchwartau\Domain\Repository;

use Doctrine\DBAL\ArrayParameterType;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class NewstickerRepository
{
    public const TABLE = 'tx_svbadschwartau_ticker_message';
    public const SETTING = 'svbs.newsticker.storagePid';

    public function __construct(private ConnectionPool $connectionPool) {}

    public function getStoragePid(Site $site): int
    {
        return max(0, (int) $site->getSettings()->get(self::SETTING, 0));
    }

    public function findByStoragePid(int $pid, bool $includeHidden = false, array $categoryIds = []): array
    {
        if ($pid <= 0) {
            return [];
        }

        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        if (!$includeHidden) {
            $query->getRestrictions()->add(GeneralUtility::makeInstance(HiddenRestriction::class));
        }

        $records = $query->select('*')->from(self::TABLE)->where(
            $query->expr()->eq('pid', $query->createNamedParameter($pid, Connection::PARAM_INT)),
        )->orderBy('crdate', 'DESC')->addOrderBy('uid', 'DESC')->executeQuery()->fetchAllAssociative();

        if ($categoryIds === []) {
            return $records;
        }

        return array_values(array_filter($records, static fn (array $record): bool =>
            array_intersect($categoryIds, self::categoryIds($record['categories'] ?? '')) !== []
        ));
    }

    public static function categoryIds(?string $value): array
    {
        $ids = [];
        foreach (explode(',', $value ?? '') as $id) {
            $id = trim($id);
            if (ctype_digit($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public function findCategories(): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('sys_category');
        $query->getRestrictions()->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        return $query->select('*')->from('sys_category')->where(
            $query->expr()->in('sys_language_uid', $query->createNamedParameter([-1, 0], ArrayParameterType::INTEGER)),
            $query->expr()->eq('t3ver_wsid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            $query->expr()->neq('pid', $query->createNamedParameter(-1, Connection::PARAM_INT)),
        )->orderBy('title')->addOrderBy('uid')->executeQuery()->fetchAllAssociative();
    }
}
