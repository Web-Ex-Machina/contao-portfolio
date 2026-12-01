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

namespace WEM\PortfolioBundle\Controller\Api;

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Environment;
use Contao\Model\Collection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeed;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\PortfolioBundle\Model\PortfolioL10n;
use WEM\PortfolioBundle\Service\PortfolioService;
use WEM\UtilsBundle\Classes\Encryption;
use WEM\UtilsBundle\Classes\StringUtil;

#[Route(
    '/api/portfolio',
    name: 'wem_api_portfolio',
    defaults: ['_scope' => 'frontend', '_token_check' => false]
)]
#[AsController]
class ApiController
{
    public const API_KEY_HEADER = 'Portfolio-Api-Key';

    private const MAX_LIMIT = 100;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Encryption $encryption,
        private readonly PortfolioService $service,
    ) {
    }

    #[Route(
        '/doc',
        name: 'doc',
        methods: ['GET']
    )]
    public function doc(Request $request): JsonResponse
    {
        $key = [
            'type' => 'string',
            'mandatory' => true,
            'usage' => \sprintf('Send it in the "%s" header (or with ?key=, deprecated)', self::API_KEY_HEADER),
        ];

        $routes = [];

        $routes[] = [
            'usage' => 'To retrieve a list of article based on an categories array',
            'path' => '/api/portfolio/get/items?pid[]=1&pid[]=2',
            'arguments' => [
                'pid' => [
                    'type' => 'array',
                    'mandatory' => true,
                ],
                'limit' => [
                    'type' => 'int',
                    'mandatory' => false,
                ],
                'offset' => [
                    'type' => 'int',
                    'mandatory' => false,
                ],
                'options' => [
                    'type' => 'array',
                    'mandatory' => false,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To count number of article based on an categories array',
            'path' => '/api/portfolio/count/items?pid[]=1&pid[]=2',
            'arguments' => [
                'pid' => [
                    'type' => 'array',
                    'mandatory' => true,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To retrieve an unique item based on its ID or slug',
            'path' => '/api/portfolio/get/item/{id}',
            'arguments' => [
                'id' => [
                    'type' => 'int|string',
                    'mandatory' => true,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To retrieve portfolio feeds',
            'path' => '/api/portfolio/get/feeds',
            'arguments' => [
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To retrieve portfolio feed',
            'path' => '/api/portfolio/get/feed/{id}',
            'arguments' => [
                'id' => [
                    'type' => 'int',
                    'mandatory' => true,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To retrieve portfolio feed attributes',
            'path' => '/api/portfolio/get/feed/{id}/attributes',
            'arguments' => [
                'id' => [
                    'type' => 'int',
                    'mandatory' => true,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To retrieve portfolio feed attribute',
            'path' => '/api/portfolio/get/feed/attribute/{id}',
            'arguments' => [
                'id' => [
                    'type' => 'int',
                    'mandatory' => true,
                ],
                'key' => $key,
            ],
        ];
        $routes[] = [
            'usage' => 'To search portfolio feed attributes',
            'path' => '/api/portfolio/search/feed/attributes?pid[]=1&name=category',
            'arguments' => [
                'pid' => [
                    'type' => 'array',
                    'mandatory' => false,
                ],
                'name' => [
                    'type' => 'string',
                    'mandatory' => false,
                ],
                'key' => $key,
            ],
        ];

        return new JsonResponse(['routes' => $routes]);
    }

    #[Route(
        '/get/feeds',
        name: 'getfeeds',
        methods: ['GET']
    )]
    public function getFeeds(Request $request): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        $objItems = PortfolioFeed::findAll();
        $arrFeeds = [];

        if (!$objItems || 0 === $objItems->count()) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        while ($objItems->next()) {
            $arrFeeds[$objItems->id] = $objItems->row();
        }

        return new JsonResponse($arrFeeds, Response::HTTP_OK);
    }

    #[Route(
        '/get/feed/{id}',
        name: 'getFeed',
        requirements: ['id' => Requirement::DIGITS],
        methods: ['GET']
    )]
    public function getFeed(Request $request, int $id): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        $objItem = PortfolioFeed::findById($id);

        if (!$objItem) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($objItem->row(), Response::HTTP_OK);
    }

    #[Route(
        '/get/feed/{id}/attributes',
        name: 'getfeedsattributes',
        requirements: ['id' => Requirement::DIGITS],
        methods: ['GET']
    )]
    public function getFeedAttributes(Request $request, int $id): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        $objItems = PortfolioFeedAttribute::findItems(['pid' => $id]);
        $arrItems = [];

        if (!$objItems || 0 === $objItems->count()) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        while ($objItems->next()) {
            $arrItems[$objItems->id] = $this->prepareAttribute($objItems->current());
        }

        return new JsonResponse($arrItems, Response::HTTP_OK);
    }

    #[Route(
        '/get/feed/attribute/{id}',
        name: 'getFeedAttribute',
        requirements: ['id' => Requirement::DIGITS],
        methods: ['GET']
    )]
    public function getFeedAttribute(Request $request, int $id): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        $objItem = PortfolioFeedAttribute::findById($id);

        if (!$objItem) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($this->prepareAttribute($objItem), Response::HTTP_OK);
    }

    #[Route(
        '/search/feed/attributes',
        name: 'searchFeedAttributes',
        methods: ['GET']
    )]
    public function searchFeedAttributes(Request $request): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        // Only allow the supported criterias
        $params = array_intersect_key($request->query->all(), array_flip(['pid', 'name']));
        $objItems = PortfolioFeedAttribute::findItems($params);

        if (!$objItems) {
            return new JsonResponse(null, Response::HTTP_NOT_FOUND);
        }

        $arrItems = [];
        while ($objItems->next()) {
            $arrItems[$objItems->id] = $this->prepareAttribute($objItems->current());
        }

        return new JsonResponse($arrItems, Response::HTTP_OK);
    }

    #[Route(
        '/get/items',
        name: 'getItems',
        methods: ['GET']
    )]
    public function getItems(Request $request): JsonResponse
    {
        return $this->getList($request);
    }

    #[Route(
        '/count/items',
        name: 'countItems',
        methods: ['GET']
    )]
    public function countItems(Request $request): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        if (null === ($config = $this->getItemsConfig($request))) {
            return $this->missingPidResponse();
        }

        return new JsonResponse(['items' => Portfolio::countItems($config)], Response::HTTP_OK);
    }

    #[Route(
        '/get/item/{id}',
        name: 'getItem',
        requirements: ['id' => '[^/]+'],
        methods: ['GET']
    )]
    public function getItem(Request $request, string $id): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        $objItem = Portfolio::findByIdOrSlug($id) ?? PortfolioL10n::findByIdOrSlug($id)?->getRelated('pid');

        if (!$objItem instanceof Portfolio) {
            return new JsonResponse('{"error":"404 : Item not found"}', Response::HTTP_NOT_FOUND, [], true);
        }

        if (!$objItem->isPublished()) {
            return new JsonResponse('{"error":"403 : Item not published"}', Response::HTTP_FORBIDDEN, [], true);
        }

        return new JsonResponse($this->prepareItem($objItem, $this->getLocale($request)), Response::HTTP_OK);
    }

    protected function getList(Request $request): JsonResponse
    {
        if ($check = $this->accessCheck($request)) {
            return $check;
        }

        if (null === ($config = $this->getItemsConfig($request))) {
            return $this->missingPidResponse();
        }

        $limit = min(max((int) $request->query->get('limit', 30), 1), self::MAX_LIMIT);
        $offset = max((int) $request->query->get('offset', 0), 0);
        $options = $this->getItemsOptions($request->query->all('options'));
        $locale = $this->getLocale($request);

        $items = [];
        $objItems = Portfolio::findItems($config, $limit, $offset, $options);

        if ($objItems instanceof Collection) {
            while ($objItems->next()) {
                $items[$objItems->id] = $this->prepareItem($objItems->current(), $locale);
            }

            return new JsonResponse($items, Response::HTTP_OK);
        }

        return new JsonResponse(null, Response::HTTP_NOT_FOUND);
    }

    /**
     * Build the query config from the request, only with allowed criterias.
     * Return null if no category was given.
     */
    protected function getItemsConfig(Request $request): ?array
    {
        $params = $request->query->all();

        if (!isset($params['pid']) || [] === (array) $params['pid']) {
            return null;
        }

        $allowed = array_merge(Portfolio::getFilterableFields(), ['search', 'language']);
        $config = array_intersect_key($params, array_flip($allowed));
        $config['pid'] = (array) $params['pid'];

        // Never expose unpublished items
        $config['published'] = 1;

        return $config;
    }

    /**
     * Only allow ordering / grouping on existing columns.
     */
    protected function getItemsOptions(array $options): array
    {
        Controller::loadDataContainer(Portfolio::getTable());

        $fields = array_keys($GLOBALS['TL_DCA'][Portfolio::getTable()]['fields'] ?? []);
        $return = [];

        if (\is_string($options['order'] ?? null)) {
            [$column, $direction] = explode('-', urldecode($options['order']), 2) + [1 => 'DESC'];
            $direction = strtoupper($direction);

            if (\in_array($column, $fields, true) && \in_array($direction, ['ASC', 'DESC'], true)) {
                $return['order'] = Portfolio::getTable().'.'.$column.' '.$direction;
            }
        }

        if (\is_string($options['group'] ?? null) && \in_array($options['group'], $fields, true)) {
            $return['group'] = Portfolio::getTable().'.'.$options['group'];
        }

        return $return;
    }

    protected function prepareItem(Portfolio $item, ?string $locale = null): ?array
    {
        // Return null if the item is not published
        if (!$item->isPublished()) {
            return null;
        }

        $service = $this->service->withItem($item, $locale);
        $data = $service->getFields();
        $base = Environment::get('base');

        // Adjustement based on type
        foreach ($data as $col => $value) {
            // Skip computed keys, like the "_raw" ones
            $config = $GLOBALS['TL_DCA'][Portfolio::getTable()]['fields'][$col] ?? [];

            // For files & folders we need to transform relative paths into absolutes
            if ('fileTree' !== ($config['inputType'] ?? null) || !\is_array($value)) {
                continue;
            }

            if (true === ($config['eval']['multiple'] ?? false)) {
                foreach ($value as $k => $f) {
                    if (\is_array($f) && \array_key_exists('path', $f)) {
                        $value[$k]['path'] = $base.$f['path'];
                        $value[$k]['fromApi'] = true;
                    }
                }
            } elseif (\array_key_exists('path', $value)) {
                $value['path'] = $base.$value['path'];
                $value['fromApi'] = true;
            }

            $data[$col] = $value;
        }

        // Serialized values
        if (!empty($data['size']) && \is_string($data['size'])) {
            $data['size'] = StringUtil::deserialize($data['size']);
        }

        // For pid, we shoud retrieve all data from parent
        $data['pid_data'] = $item->getRelated('pid')?->row();

        // Retrieve item content
        $data['content_b64'] = base64_encode($service->getContent());

        return $data;
    }

    protected function prepareAttribute(PortfolioFeedAttribute $attr): array
    {
        $item = $attr->row();

        Controller::loadDataContainer('tl_wem_portfolio');
        $item['dcaConfig'] = $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$attr->name] ?? null;

        return $item;
    }

    private function getLocale(Request $request): string
    {
        return (string) ($request->query->get('lang') ?: $request->getLocale());
    }

    private function missingPidResponse(): JsonResponse
    {
        return new JsonResponse('{"error":"Give at least one category : ?pid[]=1&pid[]=2"}', Response::HTTP_NOT_ACCEPTABLE, [], true);
    }

    private function accessCheck(Request $request): ?JsonResponse
    {
        $this->framework->initialize();

        $apiKey = Config::get('portfolioApiKey') ? $this->encryption->decrypt_b64((string) Config::get('portfolioApiKey')) : null;

        if (!$apiKey) {
            return new JsonResponse('{"error":"No API KEY Provided"}', Response::HTTP_SERVICE_UNAVAILABLE, [], true);
        }

        // "Http-Portfolio-Api-Key" is the header name previous versions were expecting
        $token = $request->headers->get(self::API_KEY_HEADER)
            ?? $request->headers->get('Http-Portfolio-Api-Key')
            ?? $request->query->get('key');

        if (null === $token) {
            return new JsonResponse(\sprintf('{"error":"Forbidden Access no token : please provide the %s header"}', self::API_KEY_HEADER), Response::HTTP_FORBIDDEN, [], true);
        }

        if ('' === $token) {
            return new JsonResponse('{"error":"Bad Request empty token"}', Response::HTTP_BAD_REQUEST, [], true);
        }

        if (!hash_equals($apiKey, (string) $token)) {
            return new JsonResponse('{"error":"Forbidden Access bad token"}', Response::HTTP_FORBIDDEN, [], true);
        }

        return null;
    }
}
