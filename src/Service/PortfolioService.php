<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\Service;

use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\Controller;
use Contao\FilesModel;
use Contao\StringUtil;
use Exception;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WEM\PortfolioBundle\Model\Content;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\PortfolioBundle\Model\PortfolioFeedAttributeL10n;
use WEM\PortfolioBundle\Model\PortfolioL10n;

class PortfolioService
{
    protected ?Portfolio $model = null;
    protected ?string $locale = null;

    /**
     * Item data, with translated values applied on top of the model ones.
     * The model itself is never modified, as it is shared through the model registry.
     */
    protected array $data = [];

    /**
     * True if the item comes from a remote portfolio API: its data is already
     * translated and resolved, and its IDs do not match local records.
     */
    protected bool $remote = false;

    public function __construct(
        private readonly ContentUrlGenerator $contentUrlGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Return a new service instance loaded with an item, leaving this one untouched.
     * Prefer it over load() as the service is shared across the request.
     */
    public function withItem(int|string|Portfolio|PortfolioL10n $var, ?string $locale = null, bool $remote = false): self
    {
        $service = clone $this;
        $service->load($var, $locale, $remote);

        return $service;
    }

    /**
     * Load an item
     *
     * @param int|string|Portfolio|PortfolioL10n - Model to load
     * @param string - Locale
     */
    public function load(int|string|Portfolio|PortfolioL10n $var, ?string $locale = null, bool $remote = false): void
    {
        $this->remote = $remote && $var instanceof Portfolio;
        $this->locale = $locale ?? $this->requestStack->getCurrentRequest()?->getLocale() ?? '';

        Controller::loadDataContainer('tl_wem_portfolio');
        Controller::loadDataContainer('tl_wem_portfolio_l10n');

        $translation = null;

        // If the var is a L10n, load its parent
        if ($var instanceof PortfolioL10n) {
            $this->model = $var->getRelated('pid');
            $translation = $var;
        }
        // If it's a Portfolio, we won't load the translation now
        elseif ($var instanceof Portfolio) {
            $this->model = $var;
        }
        // If we did not load a model directly, we will find an item or a translation with the right ID / Slug
        else {
            $this->model = Portfolio::findByIdOrSlug($var);

            if (!$this->model) {
                $translation = PortfolioL10n::findByIdOrSlug($var);
                $this->model = $translation?->getRelated('pid');
            }
        }

        if (!$this->model instanceof Portfolio) {
            throw new Exception(\sprintf('%s (%s) is not a Portfolio nor a Translation', \is_object($var) ? $var::class : $var, $this->locale));
        }

        $this->data = $this->model->row();

        if ($this->remote) {
            return;
        }

        // Load translation if locale is different from Model
        if ($this->model->language !== $this->locale) {
            $translation ??= PortfolioL10n::findTranslation((int) $this->model->id, $this->locale);

            if (null !== $translation) {
                $this->loadTranslationFields($translation);
            }
        }
    }

    /**
     * Load the translated fields into current item data
     *
     * @param PortfolioL10n - $translation
     */
    public function loadTranslationFields(PortfolioL10n $translation): void
    {
        foreach ($translation->row() as $col => $value) {
            // Skip technical fields and empty values
            if (\in_array($col, ['id', 'pid', 'tstamp', 'createdAt'], true) || !$value) {
                continue;
            }

            $this->data[$col] = $value;
        }
    }

    /**
     * Load a specific translation
     * for the current item
     *
     * @param string $locale - Locale
     */
    public function getTranslation(string $locale): PortfolioL10n
    {
        $translation = PortfolioL10n::findTranslation((int) $this->model->id, $locale);

        if (!$translation) {
            throw new Exception(\sprintf('Translation cannot be loaded for %s (%s)', $this->model->id, $locale));
        }

        return $translation;
    }

    public function getModel(): ?Portfolio
    {
        return $this->model;
    }

    /**
     * Get item field
     *
     * @param string - Attribute to retrieve
     * @param string - Locale
     */
    public function getField(string $field, ?string $locale = null): mixed
    {
        if (null !== $locale && $locale !== $this->locale) {
            return $this->withItem($this->model, $locale, $this->remote)->getField($field);
        }

        // If the field is an attribute
        if (!$this->remote && $this->isAttribute($field)) {
            return $this->getAttributeValue($field);
        }

        $value = $this->data[$field] ?? null;

        if ('singleSRC' === $field) {
            if (\is_array($value) || !$value) {
                return $value ?: null;
            }

            return $this->getFilesFromSources($value)[0] ?? null;
        }

        return $value;
    }

    /**
     * Get item fields
     *
     * @param string - Locale
     */
    public function getFields(?string $locale = null): array
    {
        if (null !== $locale && $locale !== $this->locale) {
            return $this->withItem($this->model, $locale, $this->remote)->getFields();
        }

        $data = [];
        foreach (array_keys($this->data) as $key) {
            $data[$key] = $this->getField($key);

            if (!$this->remote && $this->isAttribute($key)) {
                $data[$key.'_raw'] = $this->getAttributeValue($key, true);
            }
        }

        return $data;
    }

    /**
     * Generate item URL
     *
     * @param array - Params to add
     * @param int - URL format (check UrlGeneratorInterface)
     */
    public function getUrl(array $params = [], int $format = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        return $this->contentUrlGenerator->generate(
            $this->model,
            $params,
            $format,
        );
    }

    /**
     * Get DCA Config
     *
     * @param string $field - field name
     */
    public function getDca(string $field): array
    {
        if (!\array_key_exists($field, $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'])) {
            throw new Exception(\sprintf('Field config cannot be loaded for %s', $field));
        }

        return $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$field];
    }

    /**
     * Get item content
     */
    public function getContent(): string
    {
        $strText = '';
        $objElement = Content::findPublishedByPidAndTableAndLanguage(
            $this->model->id,
            'tl_wem_portfolio',
            $this->locale,
        );

        if (null !== $objElement) {
            while ($objElement->next()) {
                $strText .= Controller::getContentElement($objElement->current());
            }
        }

        return $strText;
    }

    /**
     * Return true if field is an attribute
     *
     * @param string $field - The field to check
     */
    private function isAttribute(string $field): bool
    {
        return true === ($GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$field]['eval']['wemIsAttribute'] ?? false);
    }

    /**
     * Return attribute config
     *
     * @param string $field - The field to check
     */
    private function getAttributeConfig(string $field): PortfolioFeedAttribute
    {
        if (!$this->isAttribute($field)) {
            throw new Exception(\sprintf('Field %s is not an attribute', $field));
        }

        $config = $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$field]['eval']['wemAttributeConfig'] ?? null;

        if (null === $config) {
            throw new Exception(\sprintf('Field %s is an attribute with no wemAttributeConfig parameter', $field));
        }

        $objConfig = PortfolioFeedAttribute::findById($config);

        if (!$objConfig) {
            throw new Exception(\sprintf('Cannot retrieve the config ID %s for field %s', $config, $field));
        }

        // Get translations, on a copy so the registry model stays untouched
        $objL10n = PortfolioFeedAttributeL10n::findItems(['language' => $this->locale, 'pid' => $objConfig->id], 1);

        if ($objL10n) {
            $id = $objConfig->id;
            $objConfig = clone $objConfig;
            $objConfig->id = $id;

            foreach ($objL10n->row() as $col => $value) {
                // Keep the original value when there is no translation
                if (\in_array($col, ['id', 'pid', 'tstamp', 'createdAt'], true) || !$value) {
                    continue;
                }

                $objConfig->{$col} = $value;
            }
        }

        return $objConfig;
    }

    /**
     * Return a field value
     *
     * @param string    $field    - the field we want to return
     * @param bool      $rawValue - set to true to return raw data
     *
     * @throws \Exception
     */
    private function getAttributeValue(string $field, bool $rawValue = false): mixed
    {
        // Retrieve attribute config
        $objAttr = $this->getAttributeConfig($field);
        $value = $this->data[$objAttr->name] ?? null;

        switch ($objAttr->type) {
            case 'select':
                $return = null;
                $options = StringUtil::deserialize($objAttr->options, true);

                if ($objAttr->multiple) {
                    $value = StringUtil::deserialize($value, true);
                    $return = [];
                }

                $column = $rawValue ? 'value' : 'label';

                foreach ($options as $option) {
                    if ($objAttr->multiple && \in_array($option['value'], $value, true)) {
                        $return[] = $option[$column];
                    } elseif (!$objAttr->multiple && $option['value'] === $value) {
                        $return = $option[$column];
                    }
                }

                if ($objAttr->multiple) {
                    $return = implode(', ', $return);
                }

                return $return;

            case 'picker':
                return $this->model->getRelated($objAttr->name);

            case 'fileTree':
                if (null === $value) {
                    return [];
                }

                if (\is_array($value)) {
                    return $value;
                }

                $files = $this->getFilesFromSources($value, $objAttr);

                return $objAttr->multiple ? $files : ($files[0] ?? []);

            case 'listWizard':
                $varValue = StringUtil::deserialize($value);

                if (!$varValue) {
                    return '';
                }

                if (\is_array($varValue)) {
                    return implode(', ', $varValue);
                }

                return $varValue;

            default:
                return $value;
        }
    }

    private function getFilesFromSources(string $sources, ?PortfolioFeedAttribute $config = null): array
    {
        if (null !== $config && $config->multiple) {
            $sources = StringUtil::deserialize($sources, true);
        } else {
            $sources = [$sources];
        }

        $files = [];
        foreach ($sources as $s) {
            if (!$objFile = FilesModel::findByUuid($s)) {
                continue;
            }

            if ('folder' === $objFile->type) {
                $files = array_merge($files, $this->getFilesFromFolder($objFile));
            } else {
                $files[] = $this->prepareFile($objFile);
            }
        }

        return $files;
    }

    private function getFilesFromFolder(FilesModel $objFile): array
    {
        // This already returns the files of the subfolders
        $objFiles = FilesModel::findMultipleByBasepath($objFile->path.'/', ['order' => 'path']);

        if (!$objFiles) {
            return [];
        }

        $files = [];
        while ($objFiles->next()) {
            if ('folder' !== $objFiles->type) {
                $files[] = $this->prepareFile($objFiles->current());
            }
        }

        return $files;
    }

    private function prepareFile(FilesModel $objFile): array
    {
        return [
            'type' => $objFile->type,
            'path' => $objFile->path,
            'name' => $objFile->name,
            'extension' => $objFile->extension,
            'size' => $objFile->size,
        ];
    }
}
