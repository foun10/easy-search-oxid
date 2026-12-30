<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Index\Meili;

use foun10\EasySearch\Core\AttributeConfiguration;
use foun10\EasySearch\Core\SynonymConfiguration;
use foun10\EasySearch\Index\IndexDocument;
use foun10\EasySearch\Meili\IndexSchema;
use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Tests\Unit\Double\SpyMeiliClient;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliConfiguration;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliIndexWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Writing the index into Meilisearch.
 *
 * The same two strategies as the MySql writer, in what a document store has
 * instead of tables: a full rebuild fills a shadow index per scope and swaps
 * the names in one call, a scoped rebuild clears that scope's index and
 * refills it. What has to be pinned is the same as there - order, and what the
 * class refuses to do - plus two things that are specific to talking to a
 * search server over HTTP: writes are enqueued rather than waited for, and
 * settings are only pushed when they actually differ, because Meilisearch
 * treats a settings change as a reason to re-index everything.
 *
 * The client is a transcript (SpyMeiliClient), so every assertion here is
 * about the requests the writer makes.
 */
class MeiliIndexWriterTest extends TestCase
{
    private SpyMeiliClient $client;

    private TestableMeiliIndexWriter $writer;

    /** @var array<string, mixed> */
    private array $settings = ['searchableAttributes' => ['title', 'brand'], 'filterableAttributes' => ['a', 'b']];

    private const LIVE = 'foun10easysearch_s1_l0';
    private const SHADOW = 'foun10easysearch_s1_l0_tmp';
    private const ADMIN = 'foun10easysearch_s1_l0_admin';

    protected function setUp(): void
    {
        $this->client = new SpyMeiliClient();

        $schema = $this->createMock(IndexSchema::class);
        $schema->method('toDocument')->willReturnCallback(
            static fn (IndexDocument $document): array => [
                'id' => $document->getId(),
                'groupId' => $document->getGroupId(),
            ]
        );
        $schema->method('buildSettings')->willReturnCallback(fn (): array => $this->settings);

        $this->writer = new TestableMeiliIndexWriter(
            $this->client,
            new TestableMeiliConfiguration(),
            $schema,
            $this->createMock(AttributeConfiguration::class),
            $this->createMock(SynonymConfiguration::class)
        );
    }

    private function document(
        string $id = 'doc-1',
        int $shopId = 1,
        int $langId = 0,
        string $articleId = 'a-1',
        string $groupId = 'a-1'
    ): IndexDocument {
        return new IndexDocument(
            $id,
            $shopId,
            $langId,
            $articleId,
            '',
            $groupId,
            'Titel',
            '4711',
            '',
            '',
            'Marke',
            'm-1',
            [],
            [],
            'search text',
            'boost text',
            19.99,
            3.0,
            7,
            '2024-01-05',
            true,
            []
        );
    }

    /**
     * @return array<int, array{shopId: int, langId: int}>
     */
    private function scope(int $shopId = 1, int $langId = 0): array
    {
        return [['shopId' => $shopId, 'langId' => $langId]];
    }

    /**
     * Scripts what an index answers when it is paged through.
     *
     * @param array<int, array{id: string, groupId: string}> $documents
     */
    private function indexHolds(string $uid, array $documents): void
    {
        $this->client->answers['GET /indexes/' . $uid . '/documents'] =
            static function (array $call) use ($documents): array {
                return [
                    'results' => array_slice(
                        $documents,
                        (int) ($call['query']['offset'] ?? 0),
                        (int) ($call['query']['limit'] ?? 5000)
                    ),
                ];
            };
    }

    private function indexIsMissing(string $uid): void
    {
        $this->client->answers['GET /indexes/' . $uid] = new MeiliException('Index not found', 404);
    }

    // ---------------------------------------------------------------
    // starting a run
    // ---------------------------------------------------------------

    /**
     * A run that died before its swap leaves shadow indexes behind, and
     * refilling one that still holds documents would mix two catalogues.
     */
    public function testAFullRebuildThrowsAwayShadowIndexesLeftBehind(): void
    {
        $this->client->answers['GET /indexes'] = [
            'results' => [
                ['uid' => self::LIVE],
                ['uid' => self::SHADOW],
                ['uid' => 'foun10easysearch_s2_l0_tmp'],
            ],
        ];

        $this->writer->begin();

        $this->assertSame(
            [
                'GET /indexes',
                'DELETE /indexes/' . self::SHADOW,
                'WAIT 1',
                'DELETE /indexes/foun10easysearch_s2_l0_tmp',
                'WAIT 2',
            ],
            $this->client->trace(),
            'the live indexes keep serving'
        );
        $this->assertSame(
            ['limit' => 1000],
            $this->client->firstCallTo('GET', '/indexes')['query'],
            'without a limit the server answers with its default page of 20'
        );
    }

    /**
     * Another installation may share the Meilisearch instance - that is what
     * the prefix is for, and it has to be respected in both directions.
     */
    public function testIndexesOfAnotherInstallationAreLeftAlone(): void
    {
        $this->client->answers['GET /indexes'] = [
            'results' => [['uid' => 'someoneelse_s1_l0_tmp'], ['uid' => self::SHADOW]],
        ];

        $this->writer->begin();

        $this->assertSame(['DELETE /indexes/' . self::SHADOW, 'WAIT 1'], array_slice($this->client->trace(), 1));
    }

    public function testAnUnreachableServerDoesNotStopTheRunFromStarting(): void
    {
        $this->client->answers['GET /indexes'] = new MeiliException('Connection refused', 0);

        $this->writer->begin();

        $this->assertSame(['GET /indexes'], $this->client->trace());
    }

    /**
     * One index per scope, so a single language can be swapped as well. Its
     * live index is not touched, and neither is the shadow index of another
     * scope.
     */
    public function testAScopedRebuildOnlyRemovesItsOwnLeftovers(): void
    {
        $this->writer->begin($this->scope());

        $this->assertSame(
            ['GET /indexes/' . self::SHADOW, 'DELETE /indexes/' . self::SHADOW, 'WAIT 1'],
            $this->client->trace()
        );
    }

    public function testAScopeWithoutLeftoversHasNothingToRemove(): void
    {
        $this->indexIsMissing(self::SHADOW);

        $this->writer->begin($this->scope());

        $this->assertSame(['GET /indexes/' . self::SHADOW], $this->client->trace());
    }

    public function testAStartedRunCannotBeStartedAgain(): void
    {
        $this->writer->begin();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already started');

        $this->writer->begin();
    }

    public function testWritingWithoutStartingIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not started');

        $this->writer->write([$this->document()]);
    }

    public function testCommittingWithoutStartingIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not started');

        $this->writer->commit();
    }

    /**
     * A name of its own: a console rebuild that starts in the meantime removes
     * every index ending in "_tmp".
     */
    public function testARebuildInTheAdminWritesIntoItsOwnShadowIndex(): void
    {
        $this->writer->resume($this->scope());
        $this->assertSame([], $this->client->calls, 'rejoining is free');

        $this->writer->write([$this->document()]);

        $this->assertNotNull($this->client->firstCallTo('POST', '/indexes/' . self::ADMIN . '/documents'));
        $this->assertNull($this->client->firstCallTo('POST', '/indexes/' . self::LIVE . '/documents'));
    }

    public function testAConsoleRebuildLeavesTheShadowIndexOfTheAdminAlone(): void
    {
        $this->client->answers['GET /indexes'] = ['results' => [['uid' => self::ADMIN], ['uid' => self::LIVE]]];

        $this->writer->begin();

        $this->assertSame(['GET /indexes'], $this->client->trace());
    }

    /**
     * The writer is shared within a request, so the name must not stick.
     */
    public function testTheConsoleNameIsBackAfterARebuildInTheAdmin(): void
    {
        $this->adminIndexHolds(1, 1);
        $this->writer->resume($this->scope());
        $this->writer->commit();

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertNotNull($this->client->firstCallTo('POST', '/indexes/' . self::SHADOW . '/documents'));
    }

    // ---------------------------------------------------------------
    // publishing a rebuild in the admin
    // ---------------------------------------------------------------

    private function adminIndexHolds(int $rebuilt, int $live): void
    {
        $this->client->answers['GET /indexes/' . self::ADMIN . '/stats'] = ['numberOfDocuments' => $rebuilt];
        $this->client->answers['GET /indexes/' . self::LIVE . '/stats'] = ['numberOfDocuments' => $live];
    }

    /**
     * The article count can be a multiple of the batch size, and then the last
     * request has nothing left to write.
     */
    public function testARequestWithoutDocumentsStillPublishes(): void
    {
        $this->adminIndexHolds(200, 200);

        $this->writer->resume($this->scope());
        $this->writer->write([]);
        $this->writer->expectDocuments(200);
        $this->writer->commit();

        $this->assertSame(
            [['indexes' => [self::ADMIN, self::LIVE]]],
            $this->client->firstCallTo('POST', '/swap-indexes')['payload']
        );
        $this->assertNotNull($this->client->firstCallTo('DELETE', '/indexes/' . self::ADMIN));
    }

    /**
     * Most documents come from earlier requests, and this object knows nothing
     * of their tasks. Counting before they are done would refuse a complete
     * index.
     */
    public function testTheTasksOfEarlierRequestsAreWaitedForBeforeCounting(): void
    {
        $this->adminIndexHolds(200, 200);
        $this->client->answers['GET /tasks'] = ['results' => [['uid' => 77]]];

        $this->writer->resume($this->scope());
        $this->writer->commit();

        $trace = $this->client->trace();
        $this->assertSame(
            ['indexUids' => self::ADMIN, 'statuses' => 'enqueued,processing', 'limit' => 1],
            $this->client->firstCallTo('GET', '/tasks')['query']
        );
        $this->assertLessThan(
            array_search('GET /indexes/' . self::ADMIN . '/stats', $trace, true),
            array_search('WAIT 77', $trace, true)
        );
    }

    /**
     * Two windows, or a batch Meilisearch rejected.
     */
    public function testAnIndexWithMissingDocumentsIsNotPublished(): void
    {
        $this->adminIndexHolds(199, 150);
        $this->writer->resume($this->scope());
        $this->writer->expectDocuments(200);

        try {
            $this->writer->commit();
            $this->fail('an incomplete index went live');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('199 of 200', $exception->getMessage());
        }

        $this->assertSame([], $this->client->callsTo('POST', '/swap-indexes'));
    }

    /**
     * @dataProvider retainedProvider
     */
    public function testACatalogueThatLostHalfIsNotPublished(int $rebuilt, int $live, bool $isPublished): void
    {
        $this->adminIndexHolds($rebuilt, $live);
        $this->writer->resume($this->scope());
        $this->writer->expectDocuments($rebuilt);

        try {
            $this->writer->commit();
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('only ' . $rebuilt, $exception->getMessage());
        }

        $this->assertCount($isPublished ? 1 : 0, $this->client->callsTo('POST', '/swap-indexes'));
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    public function retainedProvider(): array
    {
        return [
            'half is enough' => [50, 100, true],
            'less than half' => [49, 100, false],
            'nothing is left' => [0, 100, false],
            'first rebuild' => [10, 0, true],
            'a shop without products' => [0, 0, true],
        ];
    }

    /**
     * Counting a server that does not answer as zero would switch the
     * comparison off.
     */
    public function testAnUnreadableLiveCountStopsTheSwap(): void
    {
        $this->adminIndexHolds(10, 100);
        $this->client->answers['GET /indexes/' . self::LIVE . '/stats'] = new MeiliException('timeout', 0);
        $this->writer->resume($this->scope());

        try {
            $this->writer->commit();
            $this->fail('swapped without knowing what is live');
        } catch (MeiliException $exception) {
            $this->assertSame([], $this->client->callsTo('POST', '/swap-indexes'));
        }
    }

    /**
     * A catalogue that was cleaned out on purpose must not stop the cron job.
     */
    public function testTheConsoleIsNotComparedWithWhatIsLive(): void
    {
        $this->client->answers['GET /indexes/' . self::LIVE . '/stats'] = ['numberOfDocuments' => 1000];

        $this->writer->begin($this->scope());
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $this->assertCount(1, $this->client->callsTo('POST', '/swap-indexes'));
    }

    /**
     * Swapping needs both indexes, and the live one has to end up empty.
     */
    public function testAScopeWithoutProductsGetsAnEmptyIndex(): void
    {
        $this->indexIsMissing(self::SHADOW);

        $this->writer->begin($this->scope());
        $this->writer->commit();

        $this->assertSame(self::SHADOW, $this->client->firstCallTo('POST', '/indexes')['payload']['uid']);
        $this->assertCount(1, $this->client->callsTo('POST', '/swap-indexes'));
    }

    // ---------------------------------------------------------------
    // writing documents
    // ---------------------------------------------------------------

    public function testAnEmptyBatchIsNoRequest(): void
    {
        $this->writer->begin($this->scope());
        $this->client->calls = [];

        $this->writer->write([]);

        $this->assertSame([], $this->client->calls);
    }

    /**
     * A rebuild writes whole documents, and replacing is what makes re-running
     * the same scope idempotent - so POST (add or replace), not PUT.
     */
    public function testDocumentsAreAddedOrReplacedWithTheirPrimaryKey(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document(id: 'doc-1'), $this->document(id: 'doc-2')]);

        $call = $this->client->firstCallTo('POST', '/indexes/' . self::SHADOW . '/documents');

        $this->assertNotNull($call);
        $this->assertSame(['primaryKey' => 'id'], $call['query']);
        $this->assertSame(
            [['id' => 'doc-1', 'groupId' => 'a-1'], ['id' => 'doc-2', 'groupId' => 'a-1']],
            $call['payload']
        );
    }

    /**
     * One index holds exactly one shop and language, so a mixed batch is split
     * before it is sent.
     */
    public function testAMixedBatchIsSplitByShopAndLanguage(): void
    {
        $this->writer->begin();
        $this->writer->write([
            $this->document(id: 'doc-1', shopId: 1, langId: 0),
            $this->document(id: 'doc-2', shopId: 2, langId: 1),
            $this->document(id: 'doc-3', shopId: 1, langId: 0),
        ]);

        $first = $this->client->firstCallTo('POST', '/indexes/' . self::SHADOW . '/documents');
        $second = $this->client->firstCallTo('POST', '/indexes/foun10easysearch_s2_l1_tmp/documents');

        $this->assertSame(['doc-1', 'doc-3'], array_column((array) $first['payload'], 'id'));
        $this->assertSame(['doc-2'], array_column((array) $second['payload'], 'id'));
    }

    public function testTheIndexIsCreatedWithItsPrimaryKey(): void
    {
        $this->indexIsMissing(self::SHADOW);

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame(
            ['uid' => self::SHADOW, 'primaryKey' => 'id'],
            $this->client->firstCallTo('POST', '/indexes')['payload']
        );
    }

    /**
     * The admin rebuild writes one batch per web request. Preparing the index
     * on every one of them would have Meilisearch re-index everything over and
     * over, so it happens once per run.
     */
    public function testAnIndexIsPreparedOncePerRun(): void
    {
        $this->indexIsMissing(self::SHADOW);

        $this->writer->begin();
        $this->writer->write([$this->document(id: 'doc-1')]);
        $this->writer->write([$this->document(id: 'doc-2')]);

        $this->assertCount(1, $this->client->callsTo('POST', '/indexes'));
        $this->assertCount(1, $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
        $this->assertCount(2, $this->client->callsTo('POST', '/indexes/' . self::SHADOW . '/documents'));
    }

    /**
     * Meilisearch accepts the request and fails its task later. As the last
     * task before the swap, that ended every rebuild after the first.
     */
    public function testAnIndexThatExistsIsNotCreatedAgain(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $this->assertSame([], $this->client->callsTo('POST', '/indexes'));
        $this->assertCount(1, $this->client->callsTo('POST', '/swap-indexes'));
    }

    /**
     * "No answer" is not "no index".
     */
    public function testAServerThatDoesNotAnswerIsNotAMissingIndex(): void
    {
        $this->client->answers['GET /indexes/' . self::SHADOW] = new MeiliException('timeout', 0);
        $this->writer->begin();

        $this->expectException(MeiliException::class);
        $this->expectExceptionMessage('timeout');

        $this->writer->write([$this->document()]);
    }

    public function testAnyOtherFailureToCreateAnIndexIsReported(): void
    {
        $this->indexIsMissing(self::SHADOW);
        $this->client->answers['POST /indexes'] = new MeiliException('bad uid', 400, 'invalid_index_uid');

        $this->writer->begin();

        $this->expectException(MeiliException::class);
        $this->expectExceptionMessage('bad uid');

        $this->writer->write([$this->document()]);
    }

    // ---------------------------------------------------------------
    // settings
    // ---------------------------------------------------------------

    public function testSettingsArePushedWhenTheIndexDoesNotHaveThemYet(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame(
            $this->settings,
            $this->client->firstCallTo('PATCH', '/indexes/' . self::SHADOW . '/settings')['payload']
        );
    }

    /**
     * Meilisearch hands most settings back as a set in whatever order it
     * likes, so they are compared as values. Pushing them again would have the
     * engine re-index the whole catalogue for nothing.
     */
    public function testSettingsThatOnlyDifferInOrderAreNotPushed(): void
    {
        $this->client->answers['GET /indexes/' . self::SHADOW . '/settings'] = [
            'filterableAttributes' => ['b', 'a'],
            'searchableAttributes' => ['title', 'brand'],
            'somethingElse' => ['not ours'],
        ];

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame([], $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
    }

    /**
     * ... but the ranked lists mean something by their order, so a reordering
     * there is a real change.
     */
    public function testReorderedSearchableAttributesArePushed(): void
    {
        $this->client->answers['GET /indexes/' . self::SHADOW . '/settings'] = [
            'filterableAttributes' => ['a', 'b'],
            'searchableAttributes' => ['brand', 'title'],
        ];

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertCount(1, $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
    }

    /**
     * The comparison reaches into nested values too - synonyms come back as a
     * map of word to replacements, and the replacements are a set like any
     * other list.
     */
    public function testNestedListsAreComparedAsSetsAsWell(): void
    {
        $this->settings = ['synonyms' => ['bh' => ['bustier', 'korsage'], 'slip' => ['panty']]];
        $this->client->answers['GET /indexes/' . self::SHADOW . '/settings'] = [
            // The same synonyms, with both the map and its lists in another
            // order - which is all Meilisearch promises.
            'synonyms' => ['slip' => ['panty'], 'bh' => ['korsage', 'bustier']],
        ];

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame([], $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
    }

    public function testAChangedValueIsPushed(): void
    {
        $this->client->answers['GET /indexes/' . self::SHADOW . '/settings'] = [
            'filterableAttributes' => ['a'],
            'searchableAttributes' => ['title', 'brand'],
        ];

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertCount(1, $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
    }

    /**
     * Meilisearch answers 400 to "synonyms": [] - and every shop starts out
     * without a synonym rule.
     */
    public function testNoSynonymsAreSentAsAnEmptyMap(): void
    {
        $this->settings = ['synonyms' => [], 'filterableAttributes' => ['a']];

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $calls = $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings');
        $this->assertSame(
            '{"synonyms":{},"filterableAttributes":["a"]}',
            json_encode($calls[0]['payload'])
        );
    }

    /**
     * If the current settings cannot be read there is no way to tell, and
     * pushing is the safe direction.
     */
    public function testUnreadableSettingsArePushedAnyway(): void
    {
        $this->client->answers['GET /indexes/' . self::SHADOW . '/settings'] =
            new MeiliException('gone', 404);

        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertCount(1, $this->client->callsTo('PATCH', '/indexes/' . self::SHADOW . '/settings'));
    }

    /**
     * Settings are queued before the documents that follow them, and
     * Meilisearch works its queue in order - so those documents are indexed
     * with the attributes this scope needs, without anything having to wait.
     */
    public function testSettingsAreQueuedBeforeTheDocumentsTheyApplyTo(): void
    {
        $this->indexIsMissing(self::SHADOW);
        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame(
            [
                'GET /indexes/' . self::SHADOW,
                'POST /indexes',
                'GET /indexes/' . self::SHADOW . '/settings',
                'PATCH /indexes/' . self::SHADOW . '/settings',
                'POST /indexes/' . self::SHADOW . '/documents',
            ],
            array_slice($this->client->trace(), 1)
        );
    }

    // ---------------------------------------------------------------
    // waiting, committing, rolling back
    // ---------------------------------------------------------------

    /**
     * Meilisearch applies its queue in order, so waiting after every batch
     * would serialise the whole rebuild against the indexer.
     */
    public function testWritingDoesNotWaitForTheIndexer(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);

        $this->assertSame([], $this->client->waitedFor);
    }

    /**
     * One wait, for the last task - which implies every earlier one.
     */
    public function testCommitWaitsOnceForTheLastTask(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document(id: 'doc-1')]);
        $this->writer->write([$this->document(id: 'doc-2')]);

        $lastTask = $this->client->nextTaskUid - 1;
        $this->writer->commit();

        $this->assertSame(
            [$lastTask, $lastTask + 1, $lastTask + 2],
            $this->client->waitedFor,
            'the documents once, then the swap and the removal'
        );
    }

    /**
     * All scopes in one /swap-indexes call, so four subshops go live together
     * rather than one after another.
     */
    public function testEveryFilledShadowIndexGoesLiveInOneCall(): void
    {
        $this->writer->begin();
        $this->writer->write([
            $this->document(id: 'doc-1', shopId: 1, langId: 0),
            $this->document(id: 'doc-2', shopId: 2, langId: 0),
        ]);
        $this->writer->commit();

        $this->assertSame(
            [
                ['indexes' => [self::SHADOW, self::LIVE]],
                ['indexes' => ['foun10easysearch_s2_l0_tmp', 'foun10easysearch_s2_l0']],
            ],
            $this->client->firstCallTo('POST', '/swap-indexes')['payload']
        );
    }

    /**
     * A swap needs both sides to exist, and on the very first rebuild the live
     * index does not.
     */
    public function testTheLiveIndexIsCreatedIfTheScopeWasNeverIndexed(): void
    {
        $this->indexIsMissing(self::SHADOW);
        $this->indexIsMissing(self::LIVE);

        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $this->assertSame(
            [['uid' => self::SHADOW, 'primaryKey' => 'id'], ['uid' => self::LIVE, 'primaryKey' => 'id']],
            array_column($this->client->callsTo('POST', '/indexes'), 'payload')
        );
    }

    public function testTheShadowIndexIsRemovedAfterTheSwap(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $trace = $this->client->trace();

        $this->assertLessThan(
            array_search('DELETE /indexes/' . self::SHADOW, $trace, true),
            array_search('POST /swap-indexes', $trace, true),
            'the swap happens first - the shadow name holds the retired index afterwards'
        );
    }

    public function testTheSwapIsWaitedForBeforeAnythingIsDeleted(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $this->assertNotEmpty($this->client->waitedFor);
        $this->assertContains(
            'POST /swap-indexes',
            array_slice($this->client->trace(), 0, (int) array_search(
                'DELETE /indexes/' . self::SHADOW,
                $this->client->trace(),
                true
            ))
        );
    }

    public function testAScopedRunSwapsItsOwnScope(): void
    {
        $this->writer->begin($this->scope());
        $this->writer->write([$this->document()]);
        $this->writer->commit();

        $this->assertSame(
            [['indexes' => [self::SHADOW, self::LIVE]]],
            $this->client->firstCallTo('POST', '/swap-indexes')['payload']
        );
        $this->assertSame([], $this->client->callsTo('DELETE', '/indexes/' . self::LIVE . '/documents'));
    }

    public function testARunThatWroteNothingSwapsNothing(): void
    {
        $this->writer->begin();
        $this->writer->commit();

        $this->assertSame([], $this->client->callsTo('POST', '/swap-indexes'));
        $this->assertSame([], $this->client->waitedFor, 'and waits for no task either');
    }

    /**
     * The whole commit, in order. Two waits carry it: the documents have to be
     * indexed and the live index has to exist before the swap, and the swap
     * has to have happened before the shadow index - which now holds the
     * retired one - is thrown away.
     */
    public function testTheCommitSequenceIsWaitSwapWaitDrop(): void
    {
        $this->indexIsMissing(self::SHADOW);
        $this->indexIsMissing(self::LIVE);
        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->client->calls = [];

        $this->writer->commit();

        $this->assertSame(
            [
                'WAIT 3',
                'GET /indexes/' . self::LIVE,
                'POST /indexes',
                'WAIT 4',
                'POST /swap-indexes',
                'WAIT 5',
                'DELETE /indexes/' . self::SHADOW,
                'WAIT 6',
            ],
            $this->client->trace()
        );
    }

    /**
     * Shop 1 in language 12 and shop 11 in language 2 are different scopes,
     * and would be the same one if the key were the two numbers written next
     * to each other.
     */
    public function testScopesThatWriteTheSameDigitsStayApart(): void
    {
        $this->writer->begin();
        $this->writer->write([
            $this->document(id: 'doc-1', shopId: 1, langId: 12),
            $this->document(id: 'doc-2', shopId: 11, langId: 2),
        ]);
        $this->writer->commit();

        $this->assertSame(
            ['doc-1'],
            array_column(
                (array) $this->client->firstCallTo('POST', '/indexes/foun10easysearch_s1_l12_tmp/documents')['payload'],
                'id'
            )
        );
        $this->assertSame(
            ['doc-2'],
            array_column(
                (array) $this->client->firstCallTo('POST', '/indexes/foun10easysearch_s11_l2_tmp/documents')['payload'],
                'id'
            )
        );
        $this->assertCount(2, (array) $this->client->firstCallTo('POST', '/swap-indexes')['payload']);
    }

    /**
     * Two languages of one shop are two indexes - the shop alone does not
     * identify a scope.
     */
    public function testTwoLanguagesOfOneShopAreTwoIndexes(): void
    {
        $this->writer->begin();
        $this->writer->write([
            $this->document(id: 'doc-1', shopId: 1, langId: 0),
            $this->document(id: 'doc-2', shopId: 1, langId: 1),
        ]);
        $this->writer->commit();

        $this->assertNotNull($this->client->firstCallTo('POST', '/indexes/' . self::SHADOW . '/documents'));
        $this->assertNotNull($this->client->firstCallTo('POST', '/indexes/foun10easysearch_s1_l1_tmp/documents'));
        $this->assertSame(
            [
                ['indexes' => [self::SHADOW, self::LIVE]],
                ['indexes' => ['foun10easysearch_s1_l1_tmp', 'foun10easysearch_s1_l1']],
            ],
            $this->client->firstCallTo('POST', '/swap-indexes')['payload']
        );
    }

    public function testTheRunIsOverAfterACommit(): void
    {
        $this->writer->begin();
        $this->writer->commit();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not started');

        $this->writer->write([$this->document()]);
    }

    public function testRollbackThrowsAwayTheShadowIndexesItFilled(): void
    {
        $this->writer->begin();
        $this->writer->write([$this->document()]);
        $this->client->calls = [];

        $this->writer->rollback();

        $this->assertSame(['DELETE /indexes/' . self::SHADOW, 'WAIT 3'], $this->client->trace());
    }

    public function testRollingBackAScopedRunLeavesTheLiveIndexAlone(): void
    {
        $this->writer->begin($this->scope());
        $this->writer->write([$this->document()]);
        $this->client->calls = [];

        $this->writer->rollback();

        $this->assertSame(['DELETE /indexes/' . self::SHADOW], array_slice($this->client->trace(), 0, 1));
        $this->assertNull($this->client->firstCallTo('DELETE', '/indexes/' . self::LIVE));
    }

    public function testTheRunIsOverAfterARollback(): void
    {
        $this->writer->begin();
        $this->writer->rollback();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not started');

        $this->writer->write([$this->document()]);
    }

    // ---------------------------------------------------------------
    // incremental delete
    // ---------------------------------------------------------------

    public function testDeletingAnArticleRemovesTheDocumentOfThatScope(): void
    {
        $this->writer->delete('a-1', 1, 0);

        $this->assertSame(
            ['DELETE /indexes/' . self::LIVE . '/documents/' . md5('a-1_1_0')],
            $this->client->trace()
        );
    }

    public function testDeletingSomethingThatIsNotIndexedIsFine(): void
    {
        $this->client->answers['DELETE /indexes/' . self::LIVE . '/documents/' . md5('a-1_1_0')] =
            new MeiliException('unknown document', 404);

        $this->writer->delete('a-1', 1, 0);

        $this->assertCount(1, $this->client->calls);
    }

    public function testAServerErrorOnDeleteIsReported(): void
    {
        $this->client->answers['DELETE /indexes/' . self::LIVE . '/documents/' . md5('a-1_1_0')] =
            new MeiliException('internal error', 500);

        $this->expectException(MeiliException::class);

        $this->writer->delete('a-1', 1, 0);
    }

    // ---------------------------------------------------------------
    // clearing a scope
    // ---------------------------------------------------------------

    /**
     * The shop had no products until the rebuild was done.
     */
    public function testClearingLeavesTheLiveIndexAlone(): void
    {
        $this->assertSame(0, $this->writer->clearScopeBatch(1, 0, 500), 'one call is enough');
        $this->assertSame(
            ['GET /indexes/' . self::ADMIN, 'DELETE /indexes/' . self::ADMIN, 'WAIT 1'],
            $this->client->trace()
        );
    }

    public function testClearingWithoutLeftoversRemovesNothing(): void
    {
        $this->indexIsMissing(self::ADMIN);

        $this->assertSame(0, $this->writer->clearScopeBatch(1, 0, 500));
        $this->assertSame(['GET /indexes/' . self::ADMIN], $this->client->trace());
    }

    /**
     * Writing into what is left would mix two catalogues.
     */
    public function testLeftoversThatCannotBeRemovedStopTheRebuild(): void
    {
        $this->client->answers['DELETE /indexes/' . self::ADMIN] = new MeiliException('nope', 500);

        $this->expectException(MeiliException::class);

        $this->writer->clearScopeBatch(1, 0, 500);
    }

    // ---------------------------------------------------------------
    // deriving the category assignments
    // ---------------------------------------------------------------

    public function testNothingIndexedMeansNothingToDerive(): void
    {
        $this->indexIsMissing(self::LIVE);

        $result = $this->writer->rebuildCategories(1, 0);

        $this->assertTrue($result->isPublished());
        $this->assertSame(0, $result->getWritten());
        $this->assertSame(0, $result->getPrevious());
        $this->assertSame([], $this->writer->queries, 'the shop was not even asked');
    }

    /**
     * Which documents exist is asked of Meilisearch, not of the shop: a
     * partial update would otherwise create a thin document for an article
     * added since the last rebuild.
     */
    public function testEveryIndexedDocumentIsUpdatedWithItsGroupsCategories(): void
    {
        $this->indexHolds(self::LIVE, [
            ['id' => 'doc-1', 'groupId' => 'p-1'],
            ['id' => 'doc-2', 'groupId' => 'p-2'],
        ]);
        $this->writer->assignmentRows = [
            ['OXOBJECTID' => 'p-1', 'OXCATNID' => 'c-1'],
            ['OXOBJECTID' => 'p-1', 'OXCATNID' => 'c-2'],
        ];

        $result = $this->writer->rebuildCategories(1, 0);

        $call = $this->client->firstCallTo('PUT', '/indexes/' . self::LIVE . '/documents');

        $this->assertSame(['primaryKey' => 'id'], $call['query']);
        $this->assertSame(
            [
                ['id' => 'doc-1', 'categoryIds' => ['c-1', 'c-2']],
                // Sent even though it is in no category at all: a partial
                // update only touches what it names, so leaving this one out
                // would keep it listed where it no longer belongs.
                ['id' => 'doc-2', 'categoryIds' => []],
            ],
            $call['payload']
        );
        $this->assertSame(2, $result->getWritten(), 'pairs, not documents');
    }

    public function testTheShopIsReadOnceForTheWholeScope(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);

        $this->writer->rebuildCategories(1, 2);

        $this->assertSame(
            ['SELECT OXOBJECTID, OXCATNID FROM oxv_oxobject2category_1_2'],
            $this->writer->queries
        );
    }

    public function testTheIndexIsPagedThroughRatherThanReadAtOnce(): void
    {
        $documents = [];

        for ($i = 0; $i < 12000; $i++) {
            $documents[] = ['id' => 'doc-' . $i, 'groupId' => 'p-' . $i];
        }

        $this->indexHolds(self::LIVE, $documents);

        $this->writer->rebuildCategories(1, 0);

        $reads = $this->client->callsTo('GET', '/indexes/' . self::LIVE . '/documents');

        $this->assertSame(
            [0, 5000, 10000, 12000],
            array_column(array_column(array_slice($reads, 0, 4), 'query'), 'offset')
        );
        $this->assertSame('id,groupId', $reads[0]['query']['fields'], 'only what the rebuild needs');
    }

    public function testLargeUpdatesAreSentInBatches(): void
    {
        $documents = [];

        for ($i = 0; $i < 2001; $i++) {
            $documents[] = ['id' => 'doc-' . $i, 'groupId' => 'p-' . $i];
        }

        $this->indexHolds(self::LIVE, $documents);

        $this->writer->rebuildCategories(1, 0);

        $updates = $this->client->callsTo('PUT', '/indexes/' . self::LIVE . '/documents');

        $this->assertCount(2, $updates);
        $this->assertCount(2000, (array) $updates[0]['payload']);
        $this->assertCount(1, (array) $updates[1]['payload']);
    }

    /**
     * Rebuilding while the ERP import has oxobject2category truncated would
     * empty every category page in the shop.
     */
    public function testASourceThatLostMostOfItsPairsIsRefused(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);
        $this->writer->assignmentRows = [['OXOBJECTID' => 'p-1', 'OXCATNID' => 'c-1']];
        $this->client->answers['POST /indexes/' . self::LIVE . '/search'] = [
            'facetDistribution' => ['categoryIds' => ['c-1' => 60, 'c-2' => 40]],
        ];

        $result = $this->writer->rebuildCategories(1, 0);

        $this->assertFalse($result->isPublished());
        $this->assertSame(1, $result->getAvailable());
        $this->assertSame(100, $result->getPrevious());
        $this->assertSame([], $this->client->callsTo('PUT', '/indexes/' . self::LIVE . '/documents'));
        $this->assertSame(
            ['q' => '', 'limit' => 0, 'facets' => ['categoryIds']],
            $this->client->firstCallTo('POST', '/indexes/' . self::LIVE . '/search')['payload'],
            'the counts come from the facet distribution, so no documents are asked for'
        );
    }

    /**
     * A server that answers something other than a distribution has nothing to
     * compare against, and a rebuild that refuses forever is worse than one
     * that goes ahead.
     */
    public function testAnUnexpectedAnswerCountsAsNothingLive(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);
        $this->client->answers['POST /indexes/' . self::LIVE . '/search'] = [
            'facetDistribution' => ['categoryIds' => 'not a distribution'],
        ];

        $result = $this->writer->rebuildCategories(1, 0);

        $this->assertTrue($result->isPublished());
        $this->assertSame(0, $result->getPrevious());
    }

    /**
     * @dataProvider plausibilityProvider
     */
    public function testWhereTheLineIsDrawn(int $available, int $previous, bool $expected): void
    {
        $documents = [];
        $assignments = [];

        for ($i = 0; $i < $available; $i++) {
            $documents[] = ['id' => 'doc-' . $i, 'groupId' => 'p-' . $i];
            $assignments[] = ['OXOBJECTID' => 'p-' . $i, 'OXCATNID' => 'c-1'];
        }

        $this->indexHolds(self::LIVE, $documents);
        $this->writer->assignmentRows = $assignments;
        $this->client->answers['POST /indexes/' . self::LIVE . '/search'] = [
            'facetDistribution' => ['categoryIds' => ['c-1' => $previous]],
        ];

        $this->assertSame($expected, $this->writer->rebuildCategories(1, 0)->isPublished());
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    public function plausibilityProvider(): array
    {
        return [
            'exactly half is still plausible' => [50, 100, true],
            'one below half is not' => [49, 100, false],
            'more than before' => [120, 100, true],
            'the first run publishes an empty source' => [0, 0, true],
            'half of an odd count rounds up' => [50, 101, false],
        ];
    }

    public function testForcePublishesEvenAnImplausibleSource(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);
        $this->client->answers['POST /indexes/' . self::LIVE . '/search'] = [
            'facetDistribution' => ['categoryIds' => ['c-1' => 100]],
        ];

        $this->assertTrue($this->writer->rebuildCategories(1, 0, true)->isPublished());
        $this->assertCount(1, $this->client->callsTo('PUT', '/indexes/' . self::LIVE . '/documents'));
    }

    /**
     * A server that cannot answer what is live has nothing to protect, so the
     * rebuild goes ahead rather than refusing forever.
     */
    public function testAnUnreadableLiveCountDoesNotBlockTheRebuild(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);
        $this->client->answers['POST /indexes/' . self::LIVE . '/search'] = new MeiliException('nope', 500);

        $result = $this->writer->rebuildCategories(1, 0);

        $this->assertTrue($result->isPublished());
        $this->assertSame(0, $result->getPrevious());
    }

    public function testTheUpdatesAreWaitedForBeforeTheResultIsReported(): void
    {
        $this->indexHolds(self::LIVE, [['id' => 'doc-1', 'groupId' => 'p-1']]);

        $this->writer->rebuildCategories(1, 0);

        $this->assertNotEmpty($this->client->waitedFor);
    }
}
