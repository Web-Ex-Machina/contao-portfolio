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

use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\Model\Collection;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\UtilsBundle\Classes\StringUtil;

#[AsFrontendModule(
    RemoteFiltersModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_filters'
)]
class RemoteFiltersModuleController extends FiltersModuleController
{
    public const TYPE = 'wem_portfolio_remote_filters';

    protected bool $isRemote = true;

    /**
     * Remote attributes, to avoid API calls.
     *
     * @var array<string, PortfolioFeedAttribute|null>
     */
    protected array $attributes = [];

    protected function getFeeds(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_remote_feeds, true);
    }

    /**
     * Retrieve filters.
     */
    protected function getFilters(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_remote_filters, true);
    }

    /**
     * Retrieve a specific filter
     */
    protected function getFilter(string $f): ?PortfolioFeedAttribute
    {
        if (!\array_key_exists($f, $this->attributes)) {
            $attributes = $this->requireApi()->searchAttributes(['pid' => $this->config['pid'], 'name' => $f]);
            $this->attributes[$f] = $attributes->count() > 0 ? $attributes->current() : null;
        }

        return $this->attributes[$f];
    }

    /**
     * Retrieve a specific filter config
     */
    protected function getFilterConfig(string $f): ?array
    {
        $config = $this->getFilter($f)?->dcaConfig;

        return \is_array($config) ? $config : null;
    }

    /**
     * Retrieve filter options
     */
    protected function getFilterOptions(string $f): ?Collection
    {
        $config = $this->baseConfig;
        $config['options'] = [
            'order' => $f.'-asc',
            'group' => $f,
        ];

        return $this->requireApi()->getItems($config);
    }

    /**
     * Retrieve filter label
     */
    protected function getFilterLabel(PortfolioFeedAttribute $attr): string
    {
        return (string) $attr->label;
    }

    /**
     * Retrieve filter select options
     */
    protected function getFilterSelectOptions(PortfolioFeedAttribute $attr): array
    {
        return StringUtil::deserialize($attr->options, true);
    }

    protected function countItems(?array $config = null): int
    {
        return $this->requireApi()->countItems($config ?? $this->config);
    }

    protected function shouldBeSkipped(array $criteria, bool $notEmpty = false): bool
    {
        // Raw SQL criterias cannot be sent to the API
        if ($notEmpty) {
            return false;
        }

        return parent::shouldBeSkipped($criteria, $notEmpty);
    }
}
