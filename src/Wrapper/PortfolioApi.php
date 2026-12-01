<?php

declare(strict_types=1);

/**
 * Contao Portfolio for Contao Open Source CMS
 * Copyright (c) 2015-2025 Web ex Machina
 *
 * @category ContaoBundle
 * @package  Web-Ex-Machina/contao-portfolio
 * @author   Web ex Machina <contact@webexmachina.fr>
 * @link     https://github.com/Web-Ex-Machina/contao-portfolio/
 */

namespace WEM\PortfolioBundle\Wrapper;

use Contao\Model\Collection;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use WEM\PortfolioBundle\Controller\Api\ApiController;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeed;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;

/**
 * Client of a remote portfolio API.
 */
class PortfolioApi
{
    private readonly HttpClientInterface $client;

    /**
     * @param string $remoteUrl Remote website URL (decrypted)
     * @param string $apiKey    Remote API key (decrypted)
     */
    public function __construct(
        private readonly string $remoteUrl,
        private readonly string $apiKey,
        ?HttpClientInterface $client = null,
    ) {
        $this->client = $client ?? HttpClient::create(['timeout' => 10, 'max_redirects' => 3]);
    }

    public function getFeeds(): array
    {
        return $this->callApi('/get/feeds') ?? [];
    }

    public function getFeed(int $feed): ?PortfolioFeed
    {
        $data = $this->callApi('/get/feed/'.$feed);

        return null === $data ? null : $this->createModel(PortfolioFeed::class, $data);
    }

    public function getAttributes(int $feed): Collection
    {
        return $this->createCollection(PortfolioFeedAttribute::class, $this->callApi('/get/feed/'.$feed.'/attributes'));
    }

    public function getAttribute(int $attribute): ?PortfolioFeedAttribute
    {
        $data = $this->callApi('/get/feed/attribute/'.$attribute);

        return null === $data ? null : $this->createModel(PortfolioFeedAttribute::class, $data);
    }

    public function searchAttributes(array $params = []): Collection
    {
        return $this->createCollection(PortfolioFeedAttribute::class, $this->callApi('/search/feed/attributes', $params));
    }

    public function countItems(array $params = []): int
    {
        return (int) ($this->callApi('/count/items', $params)['items'] ?? 0);
    }

    public function getItems(array $params = []): Collection
    {
        return $this->createCollection(Portfolio::class, $this->callApi('/get/items', $params));
    }

    public function getItem(int|string $item): ?Portfolio
    {
        $data = $this->callApi('/get/item/'.rawurlencode((string) $item));

        return null === $data ? null : $this->createModel(Portfolio::class, $data);
    }

    /**
     * Call the API and return the decoded data, or null if the call failed.
     */
    protected function callApi(string $route, array $params = []): ?array
    {
        $url = rtrim($this->remoteUrl, '/').'/api/portfolio'.$route;

        try {
            $response = $this->client->request('GET', $url, [
                'headers' => [
                    ApiController::API_KEY_HEADER => $this->apiKey,
                    // Header expected by the API of previous versions
                    'Http-Portfolio-Api-Key' => $this->apiKey,
                ],
                'query' => $params,
            ]);

            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }

    /**
     * @template T of \Contao\Model
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function createModel(string $class, array $data): object
    {
        $model = new $class();
        $model->setRow($data);

        return $model;
    }

    private function createCollection(string $class, ?array $data): Collection
    {
        $models = [];

        foreach ($data ?? [] as $row) {
            if (\is_array($row)) {
                $models[] = $this->createModel($class, $row);
            }
        }

        return new Collection($models, $class::getTable());
    }
}
