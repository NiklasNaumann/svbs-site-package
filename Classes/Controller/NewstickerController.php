<?php

declare(strict_types=1);

namespace SvBadSchwartau\SvBadSchwartau\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SvBadSchwartau\SvBadSchwartau\Domain\Repository\NewstickerRepository;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class NewstickerController
{
    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private UriBuilder $uriBuilder,
        private NewstickerRepository $repository,
        private FormProtectionFactory $formProtectionFactory,
        private SiteFinder $siteFinder,
        private CacheManager $cacheManager,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'];
        $sites = $this->findAccessibleSites($user);
        $categories = $this->findSelectableCategories($user);
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $requestedSite = $request->getMethod() === 'POST'
            ? ($body['site'] ?? null)
            : ($request->getQueryParams()['site'] ?? null);
        $identifier = is_string($requestedSite)
            ? $requestedSite
            : ($request->getMethod() === 'POST' ? '' : (array_key_first($sites) ?? ''));
        // Never fall back to a different site's folder for an invalid submitted identifier.
        $site = $sites[$identifier] ?? null;
        $pid = $site['pid'] ?? 0;
        $messages = [];
        if ($site !== null) {
            foreach ($this->repository->findByStoragePid($pid, true) as $record) {
                if ($user->recordEditAccessInternals(NewstickerRepository::TABLE, $record)) {
                    $messages[(int) $record['uid']] = $record;
                }
            }
        }
        $canCreate = $site !== null && $user->recordEditAccessInternals(
            NewstickerRepository::TABLE,
            ['pid' => $pid],
            true,
        );
        $formProtection = $this->formProtectionFactory->createFromRequest($request);
        $error = '';
        $newMessage = '';
        $editDraft = null;
        $editUid = 0;
        $newCategoryIds = [];
        $editCategoryIds = null;

        if ($request->getMethod() === 'POST') {
            $action = is_string($body['operation'] ?? null) ? $body['operation'] : '';
            $uid = is_scalar($body['uid'] ?? null) ? (int) $body['uid'] : 0;
            $record = $messages[$uid] ?? null;
            $instance = $identifier . ':' . $pid . ':' . ($action === 'create' ? 0 : $uid);
            $text = is_string($body['message'] ?? null) ? $body['message'] : null;
            $selectedCategories = $this->submittedCategoryIds($body['categories'] ?? [], $categories);
            if ($action === 'create') {
                $newMessage = $text ?? '';
                $newCategoryIds = $selectedCategories ?? [];
            } elseif ($action === 'update') {
                $editDraft = $text;
                $editUid = $uid;
                $editCategoryIds = $selectedCategories;
            }

            if ($site === null || !in_array($action, ['create', 'update', 'toggle', 'delete'], true)) {
                $error = 'Kein zugänglicher Speicherordner oder ungültige Aktion.';
            } elseif (!is_string($body['formToken'] ?? null)
                || !$formProtection->validateToken($body['formToken'], 'svbs_newsticker', $action, $instance)
            ) {
                $error = 'Das Formular ist abgelaufen. Bitte die Eingabe prüfen und erneut speichern.';
            } elseif (($action === 'create' && !$canCreate) || ($action !== 'create' && $record === null)) {
                $error = 'Für diese Kurzmeldung fehlen die Bearbeitungsrechte.';
            } elseif ($action !== 'create' && (!is_string($body['revision'] ?? null)
                || !hash_equals($this->revision($record), $body['revision']))
            ) {
                $error = 'Die Meldung wurde zwischenzeitlich geändert. Bitte den aktuellen Text mit deiner Eingabe vergleichen.';
            } else {
                $normalized = $text === null ? '' : (preg_replace('/\s+/u', ' ', trim($text)) ?? '');
                if (in_array($action, ['create', 'update'], true)
                    && ($normalized === '' || mb_strlen($normalized, 'UTF-8') > 1000)
                ) {
                    $error = 'Bitte eine Kurzmeldung mit 1 bis 1000 Zeichen eingeben.';
                } elseif (in_array($action, ['create', 'update'], true) && $selectedCategories === null) {
                    $error = 'Bitte nur freigegebene Kategorien auswählen.';
                } else {
                    // Categories outside this user's selection scope must survive text edits.
                    $preserved = array_diff(NewstickerRepository::categoryIds($record['categories'] ?? ''), array_keys($categories));
                    $assignedCategories = array_values(array_unique(array_merge($selectedCategories ?? [], $preserved)));
                    sort($assignedCategories, SORT_NUMERIC);
                    $this->writeMessage($action, $pid, $uid, $normalized, $assignedCategories, $record, $error);
                    if ($error === '') {
                        $this->cacheManager->flushCachesInGroupByTag('pages', 'svbs_newsticker_pid_' . $pid);
                        return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute(
                            'web_svbs_newsticker',
                            ['site' => $identifier, 'saved' => 1],
                        ), 303);
                    }
                }
            }
        }

        foreach ($messages as &$message) {
            $instance = $identifier . ':' . $pid . ':' . $message['uid'];
            foreach (['update', 'toggle', 'delete'] as $action) {
                $message['tokens'][$action] = $formProtection->generateToken('svbs_newsticker', $action, $instance);
            }
            $message['revision'] = $this->revision($message);
            $message['editMessage'] = $editUid === (int) $message['uid'] && $editDraft !== null
                ? $editDraft
                : $message['message'];
            $assigned = NewstickerRepository::categoryIds($message['categories'] ?? '');
            $message['hasCategories'] = $assigned !== [];
            $message['categoryOptions'] = $this->categoryOptions(
                $categories,
                $editUid === (int) $message['uid'] && $editCategoryIds !== null ? $editCategoryIds : $assigned,
            );
            $message['categoryLabels'] = array_values(array_map(
                static fn (int $id): string => $categories[$id]['title'],
                array_values(array_intersect($assigned, array_keys($categories))),
            ));
            $message['restrictedCategoryCount'] = count(array_diff($assigned, array_keys($categories)));
        }
        unset($message);

        foreach ($sites as &$website) {
            $website['uri'] = (string) $this->uriBuilder->buildUriFromRoute('web_svbs_newsticker', ['site' => $website['identifier']]);
            $website['selected'] = $website['identifier'] === $identifier;
        }
        unset($website);

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle('Newsticker');
        $view->assignMultiple([
            'sites' => $sites,
            'selectedSite' => $identifier,
            'storage' => $site,
            'messages' => $messages,
            'canCreate' => $canCreate,
            'newMessage' => $newMessage,
            'newCategoryOptions' => $this->categoryOptions($categories, $newCategoryIds),
            'moduleUri' => (string) $this->uriBuilder->buildUriFromRoute('web_svbs_newsticker'),
            'createToken' => $formProtection->generateToken('svbs_newsticker', 'create', $identifier . ':' . $pid . ':0'),
            'error' => $error,
            'saved' => $site !== null && ($request->getQueryParams()['saved'] ?? '') === '1',
        ]);
        return $view->renderResponse('Backend/Newsticker');
    }

    private function findAccessibleSites(BackendUserAuthentication $user): array
    {
        if ($user->workspace !== 0 || !$user->check('tables_modify', NewstickerRepository::TABLE)) {
            return [];
        }
        $sites = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $pid = $this->repository->getStoragePid($site);
            if ($pid <= 0) {
                continue;
            }
            $folder = BackendUtility::readPageAccess($pid, $user->getPagePermsClause(Permission::CONTENT_EDIT));
            if (!$folder) {
                continue;
            }
            $identifier = $site->getIdentifier();
            $sites[$identifier] = [
                'identifier' => $identifier,
                'title' => ($site->getConfiguration()['websiteTitle'] ?? '') ?: $identifier,
                'pid' => $pid,
                'folderTitle' => $folder['title'] ?? '',
            ];
        }
        return $sites;
    }

    private function findSelectableCategories(BackendUserAuthentication $user): array
    {
        if (!$user->check('tables_select', 'sys_category')) {
            return [];
        }
        $categories = array_column($this->repository->findCategories(), null, 'uid');
        if ($user->isAdmin()) {
            return $categories;
        }
        $allowed = array_fill_keys(array_map('intval', $user->getCategoryMountPoints()), true);
        if ($allowed === []) {
            return $categories;
        }
        do {
            $previousCount = count($allowed);
            foreach ($categories as $id => $category) {
                if (isset($allowed[(int) $category['parent']])) {
                    $allowed[$id] = true;
                }
            }
        } while (count($allowed) !== $previousCount);
        return array_intersect_key($categories, $allowed);
    }

    private function categoryOptions(array $categories, array $selected): array
    {
        foreach ($categories as $id => &$category) {
            $category['selected'] = in_array((int) $id, $selected, true);
        }
        unset($category);
        return $categories;
    }

    private function submittedCategoryIds(mixed $submitted, array $categories): ?array
    {
        if (!is_array($submitted)) {
            return null;
        }
        $selected = [];
        foreach ($submitted as $id) {
            if ((!is_string($id) && !is_int($id))
                || !ctype_digit((string) $id)
                || !isset($categories[(int) $id])
            ) {
                return null;
            }
            $selected[] = (int) $id;
        }
        return array_values(array_unique($selected));
    }

    private function revision(array $record): string
    {
        return hash('sha256', serialize([
            $record['message'],
            (int) $record['hidden'],
            (int) $record['tstamp'],
            NewstickerRepository::categoryIds($record['categories'] ?? ''),
        ]));
    }

    private function writeMessage(string $action, int $pid, int $uid, string $text, array $categoryIds, ?array $record, string &$error): void
    {
        $data = [];
        $commands = [];
        if ($action === 'delete') {
            $commands = [NewstickerRepository::TABLE => [$uid => ['delete' => 1]]];
        } elseif ($action === 'create') {
            $data = [NewstickerRepository::TABLE => ['NEWsvbsTicker' => ['pid' => $pid, 'message' => $text, 'hidden' => 0, 'categories' => implode(',', $categoryIds)]]];
        } else {
            $fields = $action === 'toggle' ? ['hidden' => (int) !$record['hidden']] : ['message' => $text, 'categories' => implode(',', $categoryIds)];
            $data = [NewstickerRepository::TABLE => [$uid => $fields]];
        }
        // TYPO3 handles permissions, history, soft deletion and the normal record cache tags.
        $handler = GeneralUtility::makeInstance(DataHandler::class);
        $handler->start($data, $commands);
        if ($commands !== []) {
            $handler->process_cmdmap();
        } else {
            $handler->process_datamap();
        }
        if ($handler->errorLog !== []) {
            $error = 'Die Änderung konnte nicht gespeichert werden. Bitte Berechtigungen und Datensatzsperren prüfen.';
        }
    }
}
