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

namespace WEM\PortfolioBundle\Controller\Frontend;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\Exception\ForwardPageNotFoundException;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\FrontendTemplate;
use Contao\Model\Collection;
use Contao\ModuleModel;
use Contao\StringUtil;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Service\PortfolioService;
use WEM\PortfolioBundle\Wrapper\PortfolioApi;
use WEM\UtilsBundle\Classes\Encryption;

abstract class ModuleController extends AbstractFrontendModuleController
{
    protected ModuleModel $model;

    /**
     * True if the items come from a remote portfolio API.
     */
    protected bool $isRemote = false;

    /**
     * Feeds the module is restricted to.
     *
     * @var array<int|string>
     */
    protected array $feeds = [];

    /**
     * Items query config.
     */
    protected array $config = [];

    /**
     * Items query options.
     */
    protected array $options = [];

    protected ?int $limit = null;

    protected int $offset = 0;

    public static function getSubscribedServices(): array
    {
        $services = parent::getSubscribedServices();

        $services['wem.encryption_util'] = Encryption::class;
        $services['wem.portfolio.service.portfolio'] = PortfolioService::class;
        $services['contao.image.studio'] = Studio::class;

        return $services;
    }

    /**
     * Parse multiple items.
     */
    protected function parsePortfolios(Collection $objItems, bool $blnAddArchive = false): array
    {
        $limit = $objItems->count();

        if ($limit < 1) {
            return [];
        }

        $count = 0;
        $arrArticles = [];

        foreach ($objItems as $objItem) {
            $arrArticles[] = $this->parsePortfolio($objItem, $blnAddArchive, ((1 === ++$count) ? ' first' : '').(($count === $limit) ? ' last' : '').((0 === ($count % 2)) ? ' odd' : ' even'), $count);
        }

        return $arrArticles;
    }

    /**
     * Parse an item.
     */
    protected function parsePortfolio(Portfolio $objItem, bool $blnAddArchive = false, string $strClass = '', int $intCount = 0): string
    {
        $service = $this->getPortfolioService()->withItem($objItem, null, $this->isRemote);

        $objTemplate = new FrontendTemplate($this->model->wem_portfolio_template ?: 'wem_portfolio_item_default');
        $objTemplate->setData($service->getFields());

        if ($objItem->cssClass) {
            $strClass = ' '.$objItem->cssClass.$strClass;
        }

        $objTemplate->class = $strClass;
        $objTemplate->count = $intCount;

        // Add the meta information
        $objTemplate->date = (int) $objItem->date;
        $objTemplate->timestamp = $objItem->date;
        $objTemplate->datetime = date('c', (int) $objItem->date);

        // Retrieve item teaser
        if ($objItem->teaser) {
            $objTemplate->hasTeaser = true;
            $objTemplate->teaser = strip_tags((string) $service->getField('teaser'));
        }

        // Parse the URL if we have a jumpTo configured
        if ($objItem->getRelated('pid')?->jumpTo) {
            try {
                $objTemplate->jumpTo = $service->getUrl();
            } catch (ForwardPageNotFoundException) {
                // The target page is not published
            }
        }

        // Add an image
        if ($objItem->singleSRC && \is_array($file = $service->getField('singleSRC'))) {
            $figureBuilder = $this->container->get('contao.image.studio')->createFigureBuilder();

            // Remote files are not local resources, so they cannot be resized
            if (\array_key_exists('fromApi', $file)) {
                $src = StringUtil::specialcharsUrl($file['path']);

                $objTemplate->addImage = true;
                $objTemplate->picture = ['img' => ['src' => $src, 'srcset' => $src], 'sources' => [], 'alt' => StringUtil::specialchars((string) $objItem->alt)];
            } else {
                $figure = $figureBuilder
                    ->fromPath($file['path'])
                    ->setSize($objItem->size)
                    ->enableLightbox((bool) $objItem->fullsize)
                    ->buildIfResourceExists()
                ;

                $figure?->applyLegacyTemplateData($objTemplate, null, $objItem->floating);
            }

            // Send also the data for flexible behavior
            $objTemplate->singleSRC = $file;
        }

        // Retrieve item content (rendered last, as content elements can render other items)
        if ($objItem->content_b64) {
            $objTemplate->text = base64_decode((string) $objItem->content_b64, true) ?: '';
            $objTemplate->hasText = '' !== $objTemplate->text;
        } else {
            $objTemplate->text = $service->getContent();
            $objTemplate->hasText = static fn (): bool => ContentModel::countPublishedByPidAndTable($objItem->id, 'tl_wem_portfolio') > 0;
        }

        return $objTemplate->parse();
    }

    protected function getFeeds(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_feeds, true);
    }

    protected function countItems(?array $config = null): int
    {
        return Portfolio::countItems($config ?? $this->config);
    }

    protected function findItems(): ?Collection
    {
        return Portfolio::findItems($this->config, (int) $this->limit, $this->offset, $this->options);
    }

    protected function getPortfolioService(): PortfolioService
    {
        return $this->container->get('wem.portfolio.service.portfolio');
    }

    protected function getApi(): ?PortfolioApi
    {
        if (!isset($this->model)) {
            return null;
        }

        if (!$this->model->wem_portfolio_remote_url || !$this->model->wem_portfolio_remote_apikey) {
            return null;
        }

        // Values are stored encrypted
        return new PortfolioApi(
            (string) $this->container->get('wem.encryption_util')->decrypt_b64($this->model->wem_portfolio_remote_url),
            (string) $this->container->get('wem.encryption_util')->decrypt_b64($this->model->wem_portfolio_remote_apikey),
        );
    }

    /**
     * Return the API or fail.
     */
    protected function requireApi(): PortfolioApi
    {
        return $this->getApi() ?? throw new \RuntimeException('The portfolio API is not configured');
    }
}
