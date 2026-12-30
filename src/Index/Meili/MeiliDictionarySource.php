<?php
declare(strict_types=1);

namespace foun10\EasySearch\Index\Meili;

use foun10\EasySearch\Core\AttributeConfiguration;
use foun10\EasySearch\Meili\IndexSchema;
use foun10\EasySearch\Meili\MeiliClient;
use foun10\EasySearch\Meili\MeiliConfiguration;

/**
 * Reads the texts of the dictionary from the index on Meilisearch.
 *
 * The same texts the MySQL index holds: what a customer can reach, and the
 * values of the attributes that are filters.
 */
class MeiliDictionarySource
{
    protected const READ_BATCH_SIZE = 2000;

    protected MeiliClient $client;
    protected MeiliConfiguration $configuration;
    protected AttributeConfiguration $attributeConfiguration;

    public function __construct(
        MeiliClient $client,
        MeiliConfiguration $configuration,
        AttributeConfiguration $attributeConfiguration
    ) {
        $this->client = $client;
        $this->configuration = $configuration;
        $this->attributeConfiguration = $attributeConfiguration;
    }

    /**
     * @return \Generator<int, array{title: string, brand: string, categoryPaths: string[], attributeValues: string[], visible: bool}>
     */
    public function read(int $shopId, int $langId): \Generator
    {
        $path = '/indexes/' . $this->configuration->getIndexUid($shopId, $langId) . '/documents';
        $facetFields = array_map(
            static fn ($attributeId): string => IndexSchema::facetField((string) $attributeId),
            array_values($this->attributeConfiguration->getFacetAttributeIds($shopId))
        );
        $offset = 0;

        while (true) {
            $response = $this->client->get($path, [
                'fields' => implode(',', array_merge(['title', 'brand', 'categoryPaths', 'visible'], $facetFields)),
                'limit' => self::READ_BATCH_SIZE,
                'offset' => $offset,
            ]);
            $documents = (array) ($response['results'] ?? []);

            if ($documents === []) {
                return;
            }

            foreach ($documents as $document) {
                $values = [];

                foreach ($facetFields as $field) {
                    foreach ((array) ($document[$field] ?? []) as $encoded) {
                        $values[] = IndexSchema::decodeFacetValue((string) $encoded)['label'];
                    }
                }

                yield [
                    'title' => (string) ($document['title'] ?? ''),
                    'brand' => (string) ($document['brand'] ?? ''),
                    'categoryPaths' => array_map('strval', (array) ($document['categoryPaths'] ?? [])),
                    'attributeValues' => $values,
                    'visible' => (bool) ($document['visible'] ?? false),
                ];
            }

            $offset += count($documents);
        }
    }
}
