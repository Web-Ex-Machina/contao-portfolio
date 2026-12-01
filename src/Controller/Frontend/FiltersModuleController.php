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
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\Model\Collection;
use Contao\ModuleModel;
use Contao\PageModel;
use Contao\System;
use Contao\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\UtilsBundle\Classes\StringUtil;

#[AsFrontendModule(
    FiltersModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_filters'
)]
class FiltersModuleController extends ModuleController
{
    public const TYPE = 'wem_portfolio_filters';

    protected array $baseConfig = [];

    /**
     * List filters.
     *
     * @var array<array>
     */
    protected array $filters = [];

    /**
     * Current request parameters.
     */
    protected array $params = [];

    public function __construct(
        private readonly ContentUrlGenerator $contentUrlGenerator,
    ) {
    }

    /**
     * Generate the module.
     */
    protected function getResponse(Template $template, ModuleModel $model, Request $request): Response
    {
        $this->model = $model;
        $this->feeds = $this->getFeeds();
        $this->params = $request->query->all();
        $this->filters = [];

        // Return if there are no archives
        if ([] === $this->feeds) {
            return new Response();
        }

        // Add pids
        $this->config = [
            'pid' => $this->feeds,
            'published' => 1,
        ];
        $this->baseConfig = $this->config;

        // Retrieve filters
        $this->buildFilters();

        // Add search filter
        $this->addSearchFilter();

        $template->filters = $this->filters;
        $template->moduleId = $this->model->id;

        // Define where the form is redirected
        if ($this->model->jumpTo && ($page = PageModel::findById($this->model->jumpTo))) {
            $template->formAction = $this->contentUrlGenerator->generate($page);
        } else {
            $template->formAction = $request->getBaseUrl().$request->getPathInfo();
        }

        return $template->getResponse();
    }

    /**
     * Retrieve filters.
     */
    protected function getFilters(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_filters, true);
    }

    /**
     * Retrieve a specific filter
     */
    protected function getFilter(string $f): ?PortfolioFeedAttribute
    {
        return PortfolioFeedAttribute::findItems(['pid' => $this->config['pid'], 'name' => $f], 1)?->current();
    }

    /**
     * Retrieve a specific filter config
     */
    protected function getFilterConfig(string $f): ?array
    {
        Controller::loadDataContainer('tl_wem_portfolio');

        return $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$f] ?? null;
    }

    /**
     * Retrieve filter options
     */
    protected function getFilterOptions(string $f): ?Collection
    {
        return Portfolio::findItems($this->baseConfig, 0, 0, ['group' => Portfolio::getTable().'.'.$f]);
    }

    /**
     * Retrieve filter label
     */
    protected function getFilterLabel(PortfolioFeedAttribute $attr): string
    {
        return (string) ($attr->getL10nLabel('filterLabel') ?: $attr->getL10nLabel('label'));
    }

    /**
     * Retrieve filter select options
     */
    protected function getFilterSelectOptions(PortfolioFeedAttribute $attr): array
    {
        return StringUtil::deserialize($attr->getL10nLabel('options'), true);
    }

    /**
     * Retrieve list filters.
     */
    protected function buildFilters(): void
    {
        foreach ($this->getFilters() as $f) {
            $f = (string) $f;

            // Only existing fields can be used as filters
            if (null === $this->getFilterConfig($f) || $this->shouldBeSkipped([$f => ''], true)) {
                continue;
            }

            $this->addFilter($f);
        }
    }

    protected function addFilter(string $f): void
    {
        $attribute = $this->getFilter($f);
        $field = $this->getFilterConfig($f);

        if (null === $attribute || null === $field) {
            return;
        }

        $multiple = (bool) ($field['eval']['multiple'] ?? false);
        $fGet = Portfolio::FILTER_PREFIX.$f;
        $value = $this->params[$fGet] ?? null;

        $filter = [
            'type' => $field['inputType'],
            'name' => $fGet.($multiple ? '[]' : ''),
            'label' => $this->getFilterLabel($attribute),
            'value' => \is_string($value) ? $value : '',
            'options' => [],
            'multiple' => $multiple,
        ];

        switch ($field['inputType']) {
            case 'select':
                $options = [];

                if (\is_array($field['options_callback'] ?? null)) {
                    [$strClass, $strMethod] = $field['options_callback'];
                    $options = System::importStatic($strClass)->$strMethod($this);
                } elseif (\is_callable($field['options_callback'] ?? null)) {
                    $options = $field['options_callback']($this);
                } else {
                    foreach ($this->getFilterSelectOptions($attribute) as $opt) {
                        $options[$opt['value']] = $opt['label'];
                    }
                }

                foreach ($options as $optValue => $label) {
                    if (\is_array($label)) {
                        foreach ($label as $subValue => $subLabel) {
                            if ($this->shouldBeSkipped([$f => (string) $subValue])) {
                                continue;
                            }

                            $filter['options'][$optValue]['options'][] = [
                                'value' => $subValue,
                                'label' => $subLabel,
                                'selected' => $this->isOptionSelected($fGet, $subValue, $multiple),
                            ];
                        }
                    } else {
                        if ($this->shouldBeSkipped([$f => (string) $optValue])) {
                            continue;
                        }

                        $filter['options'][] = [
                            'value' => $optValue,
                            'label' => $label,
                            'selected' => $this->isOptionSelected($fGet, $optValue, $multiple),
                        ];
                    }
                }

                break;

            case 'listWizard':
                $objOptions = $this->getFilterOptions($f);

                if ($objOptions) {
                    $filter['type'] = 'select';

                    foreach ($objOptions as $objOption) {
                        foreach (StringUtil::deserialize($objOption->{$f}, true) as $subOption) {
                            if ('' === (string) $subOption || $this->shouldBeSkipped([$f => (string) $subOption])) {
                                continue;
                            }

                            $filter['options'][$subOption] = [
                                'value' => $subOption,
                                'label' => $subOption,
                                'selected' => $this->isOptionSelected($fGet, $subOption, $multiple),
                            ];
                        }
                    }
                }

                break;

            case 'text':
            default:
                $objOptions = $this->getFilterOptions($f);

                if ($objOptions && 0 < $objOptions->count()) {
                    $filter['type'] = 'select';

                    foreach ($objOptions as $objOption) {
                        if (!$objOption->{$f} || $this->shouldBeSkipped([$f => (string) $objOption->{$f}])) {
                            continue;
                        }

                        $filter['options'][] = [
                            'value' => $objOption->{$f},
                            'label' => $objOption->{$f},
                            'selected' => $this->isOptionSelected($fGet, $objOption->{$f}, $multiple),
                        ];
                    }
                }

                break;
        }

        if ('select' === $filter['type'] && 1 >= \count($filter['options'])) {
            return;
        }

        if (null !== $value && '' !== $value && [] !== $value) {
            $this->config[$f] = $value;
        }

        $this->filters[] = $filter;
    }

    protected function isOptionSelected(string $f, int|string $v, bool $multiple = false): bool
    {
        $value = $this->params[$f] ?? null;

        if (null === $value) {
            return false;
        }

        return $multiple
            ? \in_array((string) $v, array_map('strval', (array) $value), true)
            : (string) $value === (string) $v;
    }

    // Add fulltext search if asked
    protected function addSearchFilter(): void
    {
        if (!$this->model->wem_portfolio_addSearch) {
            return;
        }

        $name = Portfolio::FILTER_PREFIX.'search';
        $value = \is_string($this->params[$name] ?? null) ? $this->params[$name] : '';

        $this->filters[] = [
            'type' => 'text',
            'name' => $name,
            'label' => $GLOBALS['TL_LANG']['WEM']['PORTFOLIO']['search'] ?? '',
            'placeholder' => $GLOBALS['TL_LANG']['WEM']['PORTFOLIO']['searchPlaceholder'] ?? '',
            'value' => $value,
        ];

        if ('' !== $value) {
            $this->config['search'] = StringUtil::formatKeywords($value);
        }
    }

    /**
     * Check if the filter (or filter option) would return no item.
     *
     * @param array<string, string> $criteria Field => value
     * @param bool                  $notEmpty Check the field is not empty instead of matching the value
     */
    protected function shouldBeSkipped(array $criteria, bool $notEmpty = false): bool
    {
        if (!$this->model->wem_portfolio_hideFiltersWithNoResults) {
            return false;
        }

        $config = $this->config;

        foreach ($criteria as $field => $value) {
            if ($notEmpty) {
                $config['where'][] = \sprintf("%s.%s != ''", Portfolio::getTable(), $field);
            } else {
                $config[$field] = $value;
            }
        }

        return 0 === $this->countItems($config);
    }
}
