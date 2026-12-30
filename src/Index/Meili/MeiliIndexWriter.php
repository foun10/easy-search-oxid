<?php
declare(strict_types=1);

namespace foun10\EasySearch\Index\Meili;

use foun10\EasySearch\Core\AttributeConfiguration;
use foun10\EasySearch\Core\DatabaseHelper;
use foun10\EasySearch\Core\SynonymConfiguration;
use foun10\EasySearch\Index\CompletenessCheckInterface;
use foun10\EasySearch\Index\IndexDocument;
use foun10\EasySearch\Index\IndexWriterInterface;
use foun10\EasySearch\Index\RebuildResult;
use foun10\EasySearch\Meili\IndexSchema;
use foun10\EasySearch\Meili\MeiliClient;
use foun10\EasySearch\Meili\MeiliConfiguration;
use foun10\EasySearch\Meili\MeiliException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\TableViewNameGenerator;
use RuntimeException;
use Throwable;

/**
 * Writes index documents into Meilisearch.
 *
 * Every rebuild fills a shadow index per scope and swaps the names in one
 * /swap-indexes call. Search traffic keeps hitting the old index until that
 * moment - the document-store counterpart of RENAME TABLE. A scope has an index
 * of its own, so this works for a single shop and language as well.
 *
 * Writes are enqueued and not waited for. Meilisearch applies them in a single
 * ordered task queue, so waiting after every batch would serialise the whole
 * rebuild against the indexer; commit() waits once, for the last task, which
 * implies every earlier one.
 */
class MeiliIndexWriter implements IndexWriterInterface, CompletenessCheckInterface
{
    /**
     * Documents per partial-update request during a category rebuild. Larger
     * than the document batches because these carry two fields, not a long
     * description.
     */
    protected const CATEGORY_BATCH_SIZE = 2000;

    /**
     * Documents read per round trip while walking the index.
     */
    protected const DOCUMENT_READ_BATCH_SIZE = 5000;

    /**
     * Share of what is live that a rebuild has to still hold to be published -
     * the ERP import guard, same rule and same reasoning as
     * MySqlIndexWriter::MIN_RETAINED_RATIO. Applies to the category assignments,
     * and to the products of a rebuild in the admin.
     */
    protected const MIN_RETAINED_RATIO = 0.5;

    protected bool $started = false;

    /**
     * A rebuild that spans several web requests, see resume().
     */
    protected bool $isAdminRun = false;

    protected string $shadowSuffix = MeiliConfiguration::SUFFIX_SHADOW;

    /**
     * What expectDocuments() announced.
     */
    protected int $expectedDocuments = 0;

    /**
     * Scopes this run has written to, keyed "shopId_langId" - what commit()
     * has to swap and rollback() has to throw away.
     *
     * @var array<string, array{shopId: int, langId: int}>
     */
    protected array $touchedScopes = [];

    /**
     * Index UIDs whose settings this run has already pushed.
     *
     * @var array<string, bool>
     */
    protected array $preparedIndexes = [];

    /**
     * The last task Meilisearch handed back. Its queue is ordered, so waiting
     * for this one means every write before it has been applied too.
     */
    protected int $lastTaskUid = 0;

    protected MeiliClient $client;
    protected MeiliConfiguration $configuration;
    protected IndexSchema $schema;
    protected AttributeConfiguration $attributeConfiguration;
    protected SynonymConfiguration $synonymConfiguration;

    public function __construct(
        MeiliClient $client,
        MeiliConfiguration $configuration,
        IndexSchema $schema,
        AttributeConfiguration $attributeConfiguration,
        SynonymConfiguration $synonymConfiguration
    ) {
        $this->client = $client;
        $this->configuration = $configuration;
        $this->schema = $schema;
        $this->attributeConfiguration = $attributeConfiguration;
        $this->synonymConfiguration = $synonymConfiguration;
    }

    public function begin(array $scopes = []): void
    {
        if ($this->started) {
            throw new RuntimeException('Index write run already started');
        }

        $this->reset();
        $this->started = true;

        if ($scopes === []) {
            // A run that died before its swap leaves shadow indexes behind, and
            // refilling one that already holds documents would mix two
            // catalogues.
            $this->dropShadowIndexes();

            return;
        }

        foreach ($scopes as $scope) {
            $this->touch($scope['shopId'], $scope['langId']);
            $this->deleteExistingIndex($this->getShadowUid($scope['shopId'], $scope['langId']));
        }
    }

    /**
     * Rejoins a rebuild the admin runs in several requests.
     *
     * The scopes are registered right away: the last request may have no
     * documents left to write and still has to publish what the others wrote.
     */
    public function resume(array $scopes = []): void
    {
        $this->reset();
        $this->started = true;
        $this->isAdminRun = true;
        $this->shadowSuffix = MeiliConfiguration::SUFFIX_ADMIN_SHADOW;

        foreach ($scopes as $scope) {
            $this->touch($scope['shopId'], $scope['langId']);
        }
    }

    /**
     * Prepares a rebuild in the admin.
     *
     * The live index stays as it is until the new one replaces it. What has to
     * go is the shadow index of a rebuild somebody did not finish, and that is
     * a single task, so the caller's loop ends with the first call.
     */
    public function clearScopeBatch(int $shopId, int $langId, int $limit): int
    {
        $this->deleteExistingIndex(
            $this->configuration->getShadowIndexUid($shopId, $langId, MeiliConfiguration::SUFFIX_ADMIN_SHADOW)
        );

        return 0;
    }

    public function expectDocuments(int $count): void
    {
        $this->expectedDocuments = $count;
    }

    public function write(array $documents): void
    {
        if (!$this->started) {
            throw new RuntimeException('Index write run not started');
        }

        if ($documents === []) {
            return;
        }

        foreach ($this->groupByScope($documents) as $group) {
            $this->writeScope($group['shopId'], $group['langId'], $group['documents']);
        }
    }

    public function commit(): void
    {
        if (!$this->started) {
            throw new RuntimeException('Index write run not started');
        }

        $this->waitForPendingTasks();

        // Creates the shadow index of a scope without a single product, so its
        // live index ends up empty as well.
        foreach ($this->touchedScopes as $scope) {
            $this->prepareIndex(
                $this->getShadowUid($scope['shopId'], $scope['langId']),
                $scope['shopId'],
                $scope['langId']
            );
        }

        if ($this->isAdminRun) {
            $this->assertComplete();
        }

        $this->swapIndexes();
        $this->reset();
    }

    public function rollback(): void
    {
        foreach ($this->touchedScopes as $scope) {
            $this->deleteIndex($this->getShadowUid($scope['shopId'], $scope['langId']));
        }

        $this->reset();
    }

    public function delete(string $articleId, int $shopId, int $langId): void
    {
        $uid = $this->configuration->getIndexUid($shopId, $langId);

        try {
            // Same rule as DocumentProvider::buildDocumentId(): one article
            // appears once per shop and language, and the ID says which.
            $this->client->delete('/indexes/' . $uid . '/documents/' . md5($articleId . '_' . $shopId . '_' . $langId));
        } catch (MeiliException $exception) {
            if (!$exception->isNotFound()) {
                throw $exception;
            }
        }
    }

    /**
     * Refreshes one scope's category assignments as partial document updates.
     *
     * Which documents exist is asked of Meilisearch, not of the shop. That is
     * the difference to the MySql writer, which derives everything in one
     * INSERT ... SELECT, and it decides two things at once: only documents that
     * are actually indexed are touched - a partial update would otherwise
     * *create* a thin document for an article added since the last rebuild -
     * and the shop side stays a single read of oxobject2category instead of a
     * join against the article view, which on 116k articles is the difference
     * between one second and a minute and a half.
     *
     * Every indexed document is sent, including those that now sit in no
     * category at all: a partial update only touches the documents it names, so
     * leaving those out would keep a product listed in a category it was taken
     * out of.
     *
     * The ERP import guard works on the number of (document, category) pairs -
     * the source is counted before anything is written, and a source holding
     * less than half of what is live reads as a truncated oxobject2category
     * rather than a catalogue that shrank.
     */
    public function rebuildCategories(int $shopId, int $langId, bool $force = false): RebuildResult
    {
        $uid = $this->configuration->getIndexUid($shopId, $langId);

        if (!$this->indexExists($uid)) {
            // Nothing indexed yet - there is no assignment to protect and
            // nothing to write. A document rebuild carries the assignments of
            // its own run anyway.
            return RebuildResult::published('category assignments', 0, 0);
        }

        $assignments = $this->fetchGroupAssignments($shopId, $langId);
        $available = 0;

        foreach ($this->streamDocuments($uid) as $document) {
            $available += count($assignments[$document['groupId']] ?? []);
        }

        $previous = $this->countLiveAssignments($uid);

        if (!$force && $this->isImplausible($available, $previous)) {
            return RebuildResult::skipped('category assignments', $available, $previous);
        }

        $written = 0;
        $batch = [];

        foreach ($this->streamDocuments($uid) as $document) {
            $categoryIds = $assignments[$document['groupId']] ?? [];

            $batch[] = [
                IndexSchema::PRIMARY_KEY => $document['id'],
                'categoryIds' => $categoryIds,
            ];
            $written += count($categoryIds);

            if (count($batch) >= self::CATEGORY_BATCH_SIZE) {
                $this->pushPartialDocuments($uid, $batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->pushPartialDocuments($uid, $batch);
        }

        $this->waitForPendingTasks();

        return RebuildResult::published('category assignments', $written, $previous);
    }

    /**
     * Which categories each product group sits in, read in one go.
     *
     * A whole shop's assignments are a few hundred thousand pairs of two IDs -
     * small enough to hold, and holding them is what turns the rebuild into a
     * lookup per document instead of a join per batch.
     *
     * @return array<string, string[]> Category IDs keyed by group ID
     */
    protected function fetchGroupAssignments(int $shopId, int $langId): array
    {
        $view = $this->getViewName('oxobject2category', $langId, $shopId);
        $assignments = [];

        foreach ($this->fetchRows("SELECT OXOBJECTID, OXCATNID FROM {$view}") as $row) {
            $assignments[(string) $row['OXOBJECTID']][] = (string) $row['OXCATNID'];
        }

        return $assignments;
    }

    /**
     * The IDs of everything in one index, in pages.
     *
     * Only the two fields the category rebuild needs, so a pass over the whole
     * index moves a few megabytes rather than the descriptions.
     *
     * @return \Generator<int, array{id: string, groupId: string}>
     */
    protected function streamDocuments(string $uid): \Generator
    {
        $offset = 0;

        while (true) {
            $response = $this->client->get('/indexes/' . $uid . '/documents', [
                'fields' => 'id,groupId',
                'limit' => self::DOCUMENT_READ_BATCH_SIZE,
                'offset' => $offset,
            ]);

            $results = (array) ($response['results'] ?? []);

            if ($results === []) {
                break;
            }

            foreach ($results as $document) {
                yield [
                    'id' => (string) ($document['id'] ?? ''),
                    'groupId' => (string) ($document['groupId'] ?? ''),
                ];
            }

            $offset += count($results);
        }
    }

    /**
     * The same pairs as they are live in Meilisearch, read as a facet
     * distribution - every document contributes one entry per category it
     * carries, so the sum is comparable with what the source would produce.
     */
    protected function countLiveAssignments(string $uid): int
    {
        try {
            $response = $this->client->post('/indexes/' . $uid . '/search', [
                'q' => '',
                'limit' => 0,
                'facets' => ['categoryIds'],
            ]);
        } catch (MeiliException $exception) {
            return 0;
        }

        $distribution = $response['facetDistribution']['categoryIds'] ?? [];

        return is_array($distribution) ? (int) array_sum($distribution) : 0;
    }

    /**
     * Whether the source looks like it was read mid import. Only ever refuses
     * when something is already published - see MySqlIndexWriter.
     */
    protected function isImplausible(int $available, int $previous): bool
    {
        if ($previous === 0) {
            return false;
        }

        return $available < (int) ceil($previous * self::MIN_RETAINED_RATIO);
    }

    /**
     * @param array<int, array<string, mixed>> $documents
     */
    protected function pushPartialDocuments(string $uid, array $documents): void
    {
        // PUT is Meilisearch's *update*: it merges the fields it is given into
        // the existing document. POST is add-or-replace and would leave every
        // document holding nothing but its ID and its categories - the two
        // verbs are the other way round from what the words suggest.
        $task = $this->client->put(
            '/indexes/' . $uid . '/documents',
            $documents,
            ['primaryKey' => IndexSchema::PRIMARY_KEY]
        );

        $this->rememberTask($task);
    }

    /**
     * @param IndexDocument[] $documents
     */
    protected function writeScope(int $shopId, int $langId, array $documents): void
    {
        $uid = $this->getShadowUid($shopId, $langId);

        $this->touch($shopId, $langId);
        $this->prepareIndex($uid, $shopId, $langId);

        $payload = [];

        foreach ($documents as $document) {
            $payload[] = $this->schema->toDocument($document);
        }

        // POST: add or replace. A rebuild writes the whole document, and
        // replacing is what makes a re-run of the same scope idempotent.
        $task = $this->client->post(
            '/indexes/' . $uid . '/documents',
            $payload,
            ['primaryKey' => IndexSchema::PRIMARY_KEY]
        );

        $this->rememberTask($task);
    }

    /**
     * Creates the index and brings its settings up to date, once per run.
     *
     * Settings are only pushed when they actually differ. Meilisearch treats a
     * settings change as a reason to rebuild the whole index, and the admin
     * reindex writes one batch per web request - pushing the same settings on
     * every tick would have the engine re-index everything fifty times over a
     * rebuild it is already doing once.
     *
     * When they do have to be pushed, they are queued before the documents that
     * follow them, and Meilisearch works its queue in order - so those documents
     * are indexed with the searchable and filterable attributes this scope
     * needs, without anything having to wait.
     */
    protected function prepareIndex(string $uid, int $shopId, int $langId): void
    {
        if (isset($this->preparedIndexes[$uid])) {
            return;
        }

        $this->createIndex($uid);
        $this->preparedIndexes[$uid] = true;

        $settings = $this->schema->buildSettings(
            $this->attributeConfiguration->getFacetAttributeIds($shopId),
            $this->synonymConfiguration->getActiveRules($shopId, $langId)
        );

        if (!$this->settingsDiffer($uid, $settings)) {
            return;
        }

        // A map even when it is empty: PHP encodes an empty array as [], and
        // Meilisearch rejects that - so a shop without a single synonym rule
        // could not build its index at all.
        if (isset($settings['synonyms'])) {
            $settings['synonyms'] = (object) $settings['synonyms'];
        }

        $this->rememberTask($this->client->patch('/indexes/' . $uid . '/settings', $settings));
    }

    /**
     * @param array<string, mixed> $desired
     */
    protected function settingsDiffer(string $uid, array $desired): bool
    {
        try {
            $current = $this->client->get('/indexes/' . $uid . '/settings');
        } catch (MeiliException $exception) {
            // Cannot tell - push, which is the safe direction.
            return true;
        }

        foreach ($desired as $key => $value) {
            $isOrdered = $key === 'searchableAttributes' || $key === 'rankingRules';

            if ($this->normalizeSetting($value, $isOrdered) !== $this->normalizeSetting($current[$key] ?? null, $isOrdered)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Settings compare as values, not as literal JSON: Meilisearch hands most of
     * them back as a set in whatever order it likes. Only the ranked lists -
     * searchable attributes and ranking rules - mean something by their order.
     *
     * @param mixed $value
     * @return mixed
     */
    protected function normalizeSetting($value, bool $isOrdered)
    {
        if (!is_array($value)) {
            return $value;
        }

        $normalized = [];

        foreach ($value as $key => $entry) {
            $normalized[$key] = $this->normalizeSetting($entry, false);
        }

        if ($normalized === array_values($normalized)) {
            if (!$isOrdered) {
                sort($normalized);
            }

            return $normalized;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * Asks first instead of relying on the error: Meilisearch accepts the
     * request for an index that exists and fails its task later. That task was
     * the last one before the swap, so every rebuild after the first ended with
     * an error.
     */
    protected function createIndex(string $uid): void
    {
        if ($this->indexExists($uid)) {
            return;
        }

        $this->rememberTask($this->client->post('/indexes', [
            'uid' => $uid,
            'primaryKey' => IndexSchema::PRIMARY_KEY,
        ]));
    }

    /**
     * Refuses to publish a rebuild in the admin that is not complete.
     *
     * Two windows share one shadow index, and starting the second rebuild
     * removes what the first one has written. The first then ends with a part
     * of the catalogue. The count finds that, and also a batch Meilisearch
     * rejected. The comparison with the live index finds a catalogue that was
     * read in the middle of an import.
     *
     * Not applied on the console, where a real clean-out of the catalogue would
     * block the cron job for good.
     */
    protected function assertComplete(): void
    {
        foreach ($this->touchedScopes as $scope) {
            $shadowUid = $this->getShadowUid($scope['shopId'], $scope['langId']);

            // Earlier requests wrote most of it, and their tasks may still be
            // in the queue.
            $this->waitForIndex($shadowUid);

            $rebuilt = $this->countDocuments($shadowUid);
            $live = $this->countDocuments($this->configuration->getIndexUid($scope['shopId'], $scope['langId']));

            if ($rebuilt < $this->expectedDocuments) {
                throw new RuntimeException(sprintf(
                    'The rebuilt index holds %d of %d products and was not put live. '
                    . 'Is another rebuild running? Start it again.',
                    $rebuilt,
                    $this->expectedDocuments
                ));
            }

            if ($this->isImplausible($rebuilt, $live)) {
                throw new RuntimeException(sprintf(
                    'The rebuilt index holds only %d products instead of %d and was not put live. '
                    . 'If that is right, run foun10:easysearch:reindex on the console.',
                    $rebuilt,
                    $live
                ));
            }
        }
    }

    protected function waitForIndex(string $uid): void
    {
        $this->waitForPendingTasks();

        // Newest first, and the queue is worked in order.
        $response = $this->client->get('/tasks', [
            'indexUids' => $uid,
            'statuses' => 'enqueued,processing',
            'limit' => 1,
        ]);
        $taskUid = $response['results'][0]['uid'] ?? null;

        if ($taskUid !== null) {
            $this->client->waitForTask((int) $taskUid);
        }
    }

    protected function getShadowUid(int $shopId, int $langId): string
    {
        return $this->configuration->getShadowIndexUid($shopId, $langId, $this->shadowSuffix);
    }

    protected function touch(int $shopId, int $langId): void
    {
        $this->touchedScopes[$shopId . '_' . $langId] = ['shopId' => $shopId, 'langId' => $langId];
    }

    /**
     * Puts every shadow index this run filled in place of its live counterpart.
     *
     * One call for all scopes: /swap-indexes takes a list and applies it as a
     * single task, so four subshops go live together rather than one at a time.
     */
    protected function swapIndexes(): void
    {
        if ($this->touchedScopes === []) {
            return;
        }

        $pairs = [];
        $shadowUids = [];

        foreach ($this->touchedScopes as $scope) {
            $liveUid = $this->configuration->getIndexUid($scope['shopId'], $scope['langId']);
            $shadowUid = $this->getShadowUid($scope['shopId'], $scope['langId']);

            // A swap needs both sides to exist. On the very first rebuild the
            // live index does not, so it is created empty and swapped into the
            // shadow name, where it is dropped a moment later.
            $this->createIndex($liveUid);

            $pairs[] = ['indexes' => [$shadowUid, $liveUid]];
            $shadowUids[] = $shadowUid;
        }

        $this->waitForPendingTasks();
        $task = $this->client->post('/swap-indexes', $pairs);
        $this->client->waitForTask((int) ($task['taskUid'] ?? 0));

        foreach ($shadowUids as $shadowUid) {
            $this->deleteIndex($shadowUid);
        }
    }

    /**
     * Removes shadow indexes left behind by a run that never committed.
     */
    protected function dropShadowIndexes(): void
    {
        foreach ($this->listIndexUids() as $uid) {
            if ($this->configuration->isShadowIndexUid($uid)) {
                $this->deleteIndex($uid);
            }
        }
    }

    /**
     * @return string[]
     */
    protected function listIndexUids(): array
    {
        try {
            $response = $this->client->get('/indexes', ['limit' => 1000]);
        } catch (MeiliException $exception) {
            return [];
        }

        $uids = [];
        $prefix = $this->configuration->getIndexPrefix();

        foreach ((array) ($response['results'] ?? []) as $index) {
            $uid = (string) ($index['uid'] ?? '');

            if ($uid !== '' && strpos($uid, $prefix) === 0) {
                $uids[] = $uid;
            }
        }

        return $uids;
    }

    protected function deleteIndex(string $uid): void
    {
        try {
            $task = $this->client->delete('/indexes/' . $uid);
            $this->client->waitForTask((int) ($task['taskUid'] ?? 0));
        } catch (Throwable $exception) {
            // Deleting what is not there is the outcome that was wanted.
        }
    }

    /**
     * Unlike deleteIndex() this does not hide a failure: writing into what is
     * left of an earlier rebuild would mix two catalogues.
     */
    protected function deleteExistingIndex(string $uid): void
    {
        if (!$this->indexExists($uid)) {
            return;
        }

        $task = $this->client->delete('/indexes/' . $uid);
        $this->client->waitForTask((int) ($task['taskUid'] ?? 0));
    }

    /**
     * Only a 404 means that there is no index. A server that did not answer has
     * not said so.
     */
    protected function indexExists(string $uid): bool
    {
        try {
            $this->client->get('/indexes/' . $uid);
        } catch (MeiliException $exception) {
            if (!$exception->isNotFound()) {
                throw $exception;
            }

            return false;
        }

        return true;
    }

    /**
     * Fails when the server does not answer. Zero would switch off the
     * comparison that protects the live index.
     */
    protected function countDocuments(string $uid): int
    {
        try {
            $stats = $this->client->get('/indexes/' . $uid . '/stats');
        } catch (MeiliException $exception) {
            if (!$exception->isNotFound()) {
                throw $exception;
            }

            return 0;
        }

        return (int) ($stats['numberOfDocuments'] ?? 0);
    }

    /**
     * @param array<mixed> $task
     */
    protected function rememberTask(array $task): void
    {
        $this->lastTaskUid = max($this->lastTaskUid, (int) ($task['taskUid'] ?? 0));
    }

    protected function waitForPendingTasks(): void
    {
        if ($this->lastTaskUid > 0) {
            $this->client->waitForTask($this->lastTaskUid);
            $this->lastTaskUid = 0;
        }
    }

    /**
     * Documents of one write() call, split by the index they belong in.
     *
     * @param IndexDocument[] $documents
     *
     * @return array<string, array{shopId: int, langId: int, documents: IndexDocument[]}>
     */
    protected function groupByScope(array $documents): array
    {
        $groups = [];

        foreach ($documents as $document) {
            $key = $document->getShopId() . '_' . $document->getLangId();

            $groups[$key] ??= [
                'shopId' => $document->getShopId(),
                'langId' => $document->getLangId(),
                'documents' => [],
            ];

            $groups[$key]['documents'][] = $document;
        }

        return $groups;
    }

    protected function reset(): void
    {
        $this->started = false;
        $this->isAdminRun = false;
        $this->shadowSuffix = MeiliConfiguration::SUFFIX_SHADOW;
        $this->expectedDocuments = 0;
        $this->touchedScopes = [];
        $this->preparedIndexes = [];
        $this->lastTaskUid = 0;
    }

    /*
     * The two shop touch points. Everything else this class does goes through
     * the injected MeiliClient, which is what makes the rebuild logic - what
     * is written where, in which order, and what is refused - checkable
     * without either a shop or a search server.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchRows(string $sql): array
    {
        return DatabaseHelper::fetchAll($sql);
    }

    protected function getViewName(string $table, int $langId, int $shopId): string
    {
        return Registry::get(TableViewNameGenerator::class)->getViewName($table, $langId, $shopId);
    }
}
