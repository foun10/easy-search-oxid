<?php
declare(strict_types=1);

namespace foun10\EasySearch\Meili;

use foun10\EasySearch\Core\SynonymConfiguration;

/**
 * Hands saved synonym rules to the live index.
 *
 * Meilisearch reads them from the index settings. Without this a saved rule
 * would wait for the next rebuild.
 */
class SynonymPublisher
{
    protected MeiliClient $client;
    protected MeiliConfiguration $configuration;
    protected IndexSchema $schema;
    protected SynonymConfiguration $synonymConfiguration;

    public function __construct(
        MeiliClient $client,
        MeiliConfiguration $configuration,
        IndexSchema $schema,
        SynonymConfiguration $synonymConfiguration
    ) {
        $this->client = $client;
        $this->configuration = $configuration;
        $this->schema = $schema;
        $this->synonymConfiguration = $synonymConfiguration;
    }

    /**
     * @throws MeiliException When Meilisearch does not take the rules
     */
    public function publish(int $shopId, int $langId): void
    {
        $path = '/indexes/' . $this->configuration->getIndexUid($shopId, $langId);

        try {
            $this->client->get($path);
        } catch (MeiliException $exception) {
            if ($exception->isNotFound()) {
                // Changing the settings would create the index. The first
                // rebuild brings the rules along.
                return;
            }

            throw $exception;
        }

        $synonyms = $this->schema->buildSynonyms($this->synonymConfiguration->getActiveRules($shopId, $langId));

        // An object even when it is empty, Meilisearch refuses [].
        $this->client->patch($path . '/settings', ['synonyms' => (object) $synonyms]);
    }
}
