<?php
declare(strict_types=1);

namespace foun10\EasySearch\Meili;

/**
 * What the admin shows about the index of one shop and language.
 */
class MeiliIndexStatus
{
    protected MeiliClient $client;
    protected MeiliConfiguration $configuration;

    public function __construct(
        MeiliClient $client,
        MeiliConfiguration $configuration
    ) {
        $this->client = $client;
        $this->configuration = $configuration;
    }

    /**
     * An index that does not exist is empty. Any other failure is reported in
     * "error": "0 products" would be a wrong answer from a server that did not
     * give one.
     *
     * @return array{documents: int, documentsAt: string, categories: int, categoriesAt: string, error: string}
     */
    public function get(int $shopId, int $langId): array
    {
        $status = ['documents' => 0, 'documentsAt' => '', 'categories' => 0, 'categoriesAt' => '', 'error' => ''];
        $path = '/indexes/' . $this->configuration->getIndexUid($shopId, $langId);

        try {
            $index = $this->client->probe($path);
            $stats = $this->client->probe($path . '/stats');
            $documents = (int) ($stats['numberOfDocuments'] ?? 0);

            if ($documents === 0) {
                return $status;
            }

            // Every product rebuild fills a new index, so its creation date is
            // the date of the rebuild. updatedAt would also move when a synonym
            // is saved.
            $status['documents'] = $documents;
            $status['documentsAt'] = $this->toLocalTime((string) ($index['createdAt'] ?? ''));
            $status['categories'] = $this->countCategories($path);
            $status['categoriesAt'] = $this->getLastWrite($path) ?: $status['documentsAt'];
        } catch (MeiliException $exception) {
            if (!$exception->isNotFound()) {
                $status['error'] = $exception->getMessage();
            }
        }

        return $status;
    }

    protected function countCategories(string $path): int
    {
        $response = $this->client->search($path . '/search', [
            'q' => '',
            'limit' => 0,
            'facets' => ['categoryIds'],
        ]);

        return (int) array_sum((array) ($response['facetDistribution']['categoryIds'] ?? []));
    }

    /**
     * The categories are part of the documents, so the last write of documents
     * is the last time they were brought up to date.
     */
    protected function getLastWrite(string $path): string
    {
        $response = $this->client->probe('/tasks', [
            'indexUids' => basename($path),
            'types' => 'documentAdditionOrUpdate',
            'statuses' => 'succeeded',
            'limit' => 1,
        ]);

        return $this->toLocalTime((string) ($response['results'][0]['finishedAt'] ?? ''));
    }

    /**
     * Meilisearch answers in UTC, the shop shows local time.
     */
    protected function toLocalTime(string $time): string
    {
        // Without the nanoseconds, which PHP 7.4 cannot read.
        $timestamp = strtotime((string) preg_replace('/\.\d+/', '', $time));

        return $timestamp === false ? '' : date('Y-m-d H:i:s', $timestamp);
    }
}
