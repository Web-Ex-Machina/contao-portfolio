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

use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\Model\Collection;
use Contao\ModuleModel;
use WEM\UtilsBundle\Classes\StringUtil;

#[AsFrontendModule(
    RemoteListModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_list'
)]
class RemoteListModuleController extends ListModuleController
{
    public const TYPE = 'wem_portfolio_remote_list';

    protected bool $isRemote = true;

    protected function getFeeds(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_remote_feeds, true);
    }

    /**
     * Remote attributes do not exist locally: use the ones of the filters module.
     */
    protected function getAllowedFilters(): ?array
    {
        $filtersModule = ModuleModel::findById($this->model->wem_portfolio_remote_filters_module);

        return array_map('strval', StringUtil::deserialize($filtersModule?->wem_portfolio_remote_filters, true));
    }

    /**
     * Raw SQL constraints cannot be sent to the API.
     */
    protected function addConstraints(): void
    {
    }

    protected function getFilters(): string
    {
        if ($this->model->wem_portfolio_remote_addFilters && $this->model->wem_portfolio_remote_filters_module) {
            return Controller::getFrontendModule($this->model->wem_portfolio_remote_filters_module);
        }

        return '';
    }

    protected function countItems(?array $config = null): int
    {
        return $this->requireApi()->countItems($config ?? $this->config);
    }

    protected function findItems(): ?Collection
    {
        $options = $this->options;

        if (isset($options['order'])) {
            $options['order'] = str_replace(' ', '-', $options['order']);
        }

        $config = $this->config;
        $config['limit'] = $this->limit;
        $config['offset'] = $this->offset;
        $config['options'] = $options;

        return $this->requireApi()->getItems($config);
    }
}
