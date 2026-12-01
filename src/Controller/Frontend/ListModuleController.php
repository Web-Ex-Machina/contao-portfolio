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

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\Model\Collection;
use Contao\ModuleModel;
use Contao\Pagination;
use Contao\StringUtil;
use Contao\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WEM\PortfolioBundle\Model\Portfolio;

#[AsFrontendModule(
    ListModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_list'
)]
class ListModuleController extends ModuleController
{
    public const TYPE = 'wem_portfolio_list';

    protected function getResponse(Template $template, ModuleModel $model, Request $request): Response
    {
        $this->model = $model;
        $this->feeds = $this->getFeeds();

        // Return if there are no archives
        if ([] === $this->feeds) {
            return new Response();
        }

        $this->limit = null;
        $this->offset = (int) $this->model->skipFirst;

        $this->options['order'] = match ($this->model->wem_portfolio_sort) {
            'order_date_asc' => 'date ASC',
            'order_date_desc' => 'date DESC',
            'order_headline_desc' => 'title DESC',
            default => 'title ASC',
        };

        // Maximum number of items
        if ($this->model->numberOfItems > 0) {
            $this->limit = (int) $this->model->numberOfItems;
        }

        $template->items = [];
        $template->empty = $GLOBALS['TL_LANG']['WEM']['PORTFOLIO']['empty'] ?? '';
        $template->moduleId = $this->model->id;

        // Add pids
        $this->config = [
            'pid' => $this->feeds,
            'language' => $request->getLocale(),
            'published' => 1,
        ];

        // Retrieve filters, only the allowed ones
        $this->config = array_merge(
            Portfolio::extractFilters(array_merge($request->request->all(), $request->query->all()), $this->getAllowedFilters()),
            $this->config,
        );

        // Check if we have constraints to adjust config
        $this->addConstraints();

        // Retrieve filters
        $template->filters = $this->getFilters();

        // Get the total number of items
        $intTotal = $this->countItems();

        if ($intTotal < 1) {
            return $template->getResponse();
        }

        $total = $intTotal - $this->offset;

        // Split the results
        $perPage = (int) $this->model->perPage;

        if ($perPage > 0 && (null === $this->limit || $this->limit > $perPage)) {
            // Adjust the overall limit
            if (null !== $this->limit) {
                $total = min($this->limit, $total);
            }

            // Get the current page
            $id = 'page_n'.$this->model->id;
            $page = (int) ($request->query->get($id) ?? 1);

            // Do not index or cache the page if the page number is outside the range
            if ($page < 1 || $page > max(ceil($total / $perPage), 1)) {
                throw new PageNotFoundException('Page not found: '.$request->getUri());
            }

            // Set limit and offset
            $skip = (int) $this->model->skipFirst;
            $this->limit = $perPage;
            $this->offset = $skip + ($page - 1) * $perPage;

            // Overall limit
            if ($this->offset + $this->limit > $total + $skip) {
                $this->limit = $total + $skip - $this->offset;
            }

            // Add the pagination menu
            $objPagination = new Pagination($total, $perPage, (int) Config::get('maxPaginationLinks'), $id);
            $template->pagination = $objPagination->generate("\n  ");
        }

        $objItems = $this->findItems();

        // Add the items
        if ($objItems instanceof Collection) {
            $template->items = $this->parsePortfolios($objItems);
        }

        return $template->getResponse();
    }

    /**
     * Fields visitors can filter on (null for all the filterable ones).
     *
     * @return array<string>|null
     */
    protected function getAllowedFilters(): ?array
    {
        return null;
    }

    /**
     * Add the raw SQL constraints set in the module.
     */
    protected function addConstraints(): void
    {
        if (!$this->model->wem_portfolio_addConstraints) {
            return;
        }

        foreach (StringUtil::deserialize($this->model->wem_portfolio_constraints, true) as $w) {
            if ('' !== trim((string) $w)) {
                $this->config['where'][] = html_entity_decode((string) $w);
            }
        }
    }

    protected function getFilters(): string
    {
        if ($this->model->wem_portfolio_addFilters && $this->model->wem_portfolio_filters_module) {
            return Controller::getFrontendModule($this->model->wem_portfolio_filters_module);
        }

        return '';
    }
}
