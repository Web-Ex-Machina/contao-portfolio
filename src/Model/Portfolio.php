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

namespace WEM\PortfolioBundle\Model;

use Contao\Controller;
use Contao\Date;
use Contao\Model\Collection;
use Contao\Model\Registry;
use Contao\System;
use WEM\UtilsBundle\Classes\StringUtil;
use WEM\UtilsBundle\Model\Model;

/**
 * Reads and writes items.
 */
class Portfolio extends Model
{
    /**
     * Prefix used by the frontend filters in the query string.
     */
    public const FILTER_PREFIX = 'portfolio_filter_';

    /**
     * Search fields.
     *
     * @var array<string>
     */
    public static $arrSearchFields = ['slug', 'title', 'teaser'];

    /**
     * Table name.
     *
     * @var string
     */
    protected static $strTable = 'tl_wem_portfolio';

    /**
     * Config keys that must never be built from user input,
     * as they are injected as raw SQL or bypass visibility rules.
     *
     * @var array<string>
     */
    private const PROTECTED_KEYS = ['where', 'not', 'published', 'active', 'id', 'pid'];

    /**
     * Count items, depends on the arguments.
     */
    public static function countItems(array $arrConfig = [], array $arrOptions = []): int
    {
        $arrColumns = static::formatColumns($arrConfig);

        if ([] === $arrColumns) {
            return static::countAll();
        }

        return static::countBy($arrColumns, null, $arrOptions);
    }

    /**
     * Format ItemModel columns.
     *
     * @return array [The Model columns]
     */
    public static function formatColumns(array $arrConfig): array
    {
        $arrColumns = [];

        foreach ($arrConfig as $c => $v) {
            $arrColumns = array_merge($arrColumns, static::formatStatement((string) $c, $v));
        }

        return $arrColumns;
    }

    /**
     * Generic statements format.
     *
     * Every value is quoted, as filters can come from the query string.
     *
     * @param string $strField    [Column to format]
     * @param mixed  $varValue    [Value to use]
     * @param string $strOperator [Operator to use, default "="]
     */
    public static function formatStatement(string $strField, $varValue, string $strOperator = '='): array
    {
        $arrColumns = [];
        $t = static::$strTable;

        if (!isset($GLOBALS['TL_DCA'][$t]['fields'])) {
            Controller::loadDataContainer($t);
        }

        switch ($strField) {
            // Search by pid
            case 'pid':
                $ids = array_map('\intval', \is_array($varValue) ? $varValue : [$varValue]);
                $arrColumns[] = [] === $ids ? '1=0' : $t.'.pid IN('.implode(',', $ids).')';

                break;

            // Visible items only
            case 'published':
                if (1 === (int) $varValue) {
                    $time = Date::floorToMinute();
                    $arrColumns[] = \sprintf("(%s.start='' OR %s.start<='%s') AND (%s.stop='' OR %s.stop>'%s') AND %s.published='1'", $t, $t, $time, $t, $t, $time + 60, $t);
                }

                break;

            // Wizard for active items
            case 'active':
                if (1 === $varValue) {
                    $arrColumns[] = \sprintf('%s.published = 1 AND (%s.start = 0 OR %s.start <= ', $t, $t, $t).time().\sprintf(') AND (%s.stop = 0 OR %s.stop >= ', $t, $t).time().')';
                } elseif (-1 === $varValue) {
                    $arrColumns[] = \sprintf("%s.published = '' AND (%s.start = 0 OR %s.start >= ", $t, $t, $t).time().\sprintf(') AND (%s.stop = 0 OR %s.stop <= ', $t, $t).time().')';
                }

                break;

            case 'language':
                $lang = static::quote($varValue);
                $arrColumns[] = \sprintf('(%s.language = %s OR %s.id IN (SELECT pid FROM tl_wem_portfolio_l10n AS twpl WHERE twpl.language = %s))', $t, $lang, $t, $lang);

                break;

            // Fulltext search
            case 'search':
                $keywords = \is_array($varValue) ? $varValue : StringUtil::formatKeywords((string) $varValue);
                $keywords = array_filter(array_map('trim', array_map('strval', $keywords)), static fn (string $k): bool => '' !== $k);

                if ([] === $keywords) {
                    break;
                }

                $arrKeywords = [];

                foreach ($keywords as $keyword) {
                    $like = static::quote('%'.static::escapeLike($keyword).'%');

                    foreach (static::$arrSearchFields as $f) {
                        $arrKeywords[] = \sprintf('%s.%s LIKE %s', $t, $f, $like);
                    }
                }

                $arrColumns[] = '('.implode(' OR ', $arrKeywords).')';

                break;

            default:
                if (!\array_key_exists($strField, $GLOBALS['TL_DCA'][$t]['fields'])) {
                    // Not a column of this table (where, not, hooks...): let the parent handle it
                    $arrColumns = array_merge($arrColumns, parent::formatStatement($strField, $varValue, $strOperator));

                    break;
                }

                $field = $GLOBALS['TL_DCA'][$t]['fields'][$strField];
                $values = \is_array($varValue) ? array_values($varValue) : [$varValue];

                switch ($field['inputType'] ?? '') {
                    case 'select':
                        if (!empty($field['eval']['multiple'])) {
                            $arrColumns[] = '('.implode(' OR ', static::serializedLike($strField, $values)).')';
                        } else {
                            $arrColumns[] = static::equals($strField, $values);
                        }

                        break;

                    case 'listWizard':
                        $arrColumns[] = '('.implode(' AND ', static::serializedLike($strField, $values)).')';

                        break;

                    default:
                        $arrColumns[] = static::equals($strField, $values);
                }
        }

        return $arrColumns;
    }

    /**
     * Return the fields a visitor is allowed to filter on.
     *
     * @return array<string>
     */
    public static function getFilterableFields(): array
    {
        $t = static::$strTable;
        Controller::loadDataContainer($t);

        $fields = [];

        foreach ($GLOBALS['TL_DCA'][$t]['fields'] ?? [] as $name => $config) {
            if (true === ($config['eval']['wemIsFilter'] ?? false)) {
                $fields[] = (string) $name;
            }
        }

        return $fields;
    }

    /**
     * Extract the portfolio filters from request parameters,
     * keeping only the allowed ones.
     *
     * @param array<string, mixed> $params  Request parameters (query and/or post)
     * @param array<string>|null   $allowed Allowed fields, defaults to the filterable ones
     */
    public static function extractFilters(array $params, ?array $allowed = null): array
    {
        $allowed = array_diff($allowed ?? static::getFilterableFields(), self::PROTECTED_KEYS);
        $allowed[] = 'search';

        $config = [];

        foreach ($params as $key => $value) {
            $key = (string) $key;

            if (!str_starts_with($key, self::FILTER_PREFIX)) {
                continue;
            }

            $field = substr($key, \strlen(self::FILTER_PREFIX));

            if (!\in_array($field, $allowed, true) || '' === $value || null === $value || [] === $value) {
                continue;
            }

            $config[$field] = $value;
        }

        return $config;
    }

    /**
     * Check if the item is visible in the frontend.
     */
    public function isPublished(): bool
    {
        $time = Date::floorToMinute();

        return $this->published
            && ('' === (string) $this->start || (int) $this->start <= $time)
            && ('' === (string) $this->stop || (int) $this->stop > $time + 60);
    }

    /**
     * Find a single record by its ID or code.
     *
     * @param mixed  $varId      The ID or code
     * @param string $locale     Enter a specific locale
     * @param array  $arrOptions An optional options array
     *
     * @return \Contao\Model|static model or null if the result is empty
     */
    public static function findByIdOrSlug(int|string $varId, string $locale = '', array $arrOptions = [])
    {
        $isCode = !preg_match('/^[1-9]\d*$/', (string) $varId);

        // Try to load from the registry
        if (!$isCode && [] === $arrOptions) {
            $objModel = Registry::getInstance()->fetch(static::$strTable, $varId);

            if (null !== $objModel) {
                return $objModel;
            }
        }

        $t = static::$strTable;
        $columns = $isCode ? [$t.'.slug=?'] : [$t.'.id=?'];
        $vars = [$varId];

        if ('' !== $locale) {
            $columns[] = $t.'.language=?';
            $vars[] = $locale;
        }

        $arrOptions = array_merge([
            'limit' => 1,
            'column' => $columns,
            'value' => $vars,
            'return' => 'Model',
        ], $arrOptions);

        return static::find($arrOptions);
    }

    /**
     * Find items, depends on the arguments.
     */
    public static function findItems(
        array $arrConfig = [], int $intLimit = 0,
        int $intOffset = 0, array $arrOptions = []
    ): ?Collection {
        $t = static::$strTable;
        $arrColumns = static::formatColumns($arrConfig);

        if ($intLimit > 0) {
            $arrOptions['limit'] = $intLimit;
        }

        if ($intOffset > 0) {
            $arrOptions['offset'] = $intOffset;
        }

        if (!isset($arrOptions['order'])) {
            $arrOptions['order'] = $t.'.title ASC';
        }

        if ([] === $arrColumns) {
            return static::findAll($arrOptions);
        }

        return static::findBy($arrColumns, null, $arrOptions);
    }

    public function getFeedAttribute(string $field): ?PortfolioFeedAttribute
    {
        return PortfolioFeedAttribute::findItems(['pid' => $this->pid, 'name' => $field], 1)?->current();
    }

    public function getAttributeValues(string $field): array
    {
        if (!$objFeedAttribute = $this->getFeedAttribute($field)) {
            return [];
        }

        $objValues = PortfolioAttribute::findItems([
            'pid' => $this->id,
            'ptable' => Portfolio::getTable(),
            'ftable' => explode('.', (string) $objFeedAttribute->fkey)[0],
            'fcolumn' => $objFeedAttribute->syncFcolumn,
        ]);

        $arrValues = [];
        if ($objValues && 0 < $objValues->count()) {
            while ($objValues->next()) {
                $arrValues[] = $objValues->{$objFeedAttribute->getSyncColumn()};
            }
        }

        return $arrValues;
    }

    public function saveAttributeValues(string $field, mixed $values): void
    {
        if (!$objFeedAttribute = $this->getFeedAttribute($field)) {
            return;
        }

        $strFTable = explode('.', (string) $objFeedAttribute->fkey)[0];

        // If the attribute is multiple, we want to save values in different db rows
        // Else, build a fake array to standardize the following process
        if ($objFeedAttribute->multiple) {
            $values = StringUtil::deserialize($values);
        }

        if (null === $values) {
            $arrValues = [];
        } elseif (!\is_array($values)) {
            $arrValues = [$values];
        } else {
            $arrValues = $values;
        }

        $arrFields = [
            'createdAt' => time(),
            'ptable' => Portfolio::getTable(),
            'ftable' => $strFTable,
            'fcolumn' => $objFeedAttribute->syncFcolumn,
        ];

        $arrWheres = [
            'ptable' => Portfolio::getTable(),
            'ftable' => $strFTable,
            'fcolumn' => $objFeedAttribute->syncFcolumn,
        ];

        $ds = System::getContainer()->get('wem.utils.service.data_synchronizer');
        $ds->syncData(
            $arrValues,
            PortfolioAttribute::getTable(),
            $this->id,
            'pid',
            $objFeedAttribute->getSyncColumn(),
            [],
            $arrFields,
            $arrWheres,
        );

        if ($objFeedAttribute->syncWithSubtable) {
            foreach ($arrValues as $val) {
                $arrValues2 = [];
                $objValues = PortfolioAttribute::findItems([
                    'pid' => $val,
                    'ptable' => Portfolio::getTable(),
                    'ftable' => $strFTable,
                    'fcolumn' => $objFeedAttribute->syncFcolumn,
                ]);

                if ($objValues && 0 < $objValues->count()) {
                    while ($objValues->next()) {
                        $arrValues2[] = $objValues->{$objFeedAttribute->getSyncColumn()};
                    }
                }

                if (!\in_array($this->{$objFeedAttribute->syncFcolumn}, $arrValues2)) {
                    $arrValues2[] = $this->{$objFeedAttribute->syncFcolumn};
                }

                $ds->syncData(
                    $arrValues2,
                    PortfolioAttribute::getTable(),
                    $val,
                    'pid',
                    $objFeedAttribute->getSyncColumn(),
                    [],
                    $arrFields,
                    $arrWheres,
                );
            }
        }
    }

    /**
     * Quote a value for a SQL statement.
     */
    protected static function quote(mixed $value): string
    {
        return System::getContainer()->get('database_connection')->quote((string) $value);
    }

    /**
     * Escape the LIKE wildcards of a value.
     */
    protected static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    /**
     * Build an equality (or IN) statement.
     */
    private static function equals(string $field, array $values): string
    {
        $t = static::$strTable;

        if (1 === \count($values)) {
            return \sprintf('%s.%s = %s', $t, $field, static::quote($values[0]));
        }

        return \sprintf('%s.%s IN(%s)', $t, $field, implode(',', array_map(static::quote(...), $values)));
    }

    /**
     * Build statements searching values inside a serialized array column.
     *
     * @return array<string>
     */
    private static function serializedLike(string $field, array $values): array
    {
        $t = static::$strTable;
        $statements = [];

        foreach ($values as $value) {
            $value = (string) $value;
            $pattern = \sprintf('%%;s:%d:"%s";%%', \strlen($value), static::escapeLike($value));
            $statements[] = \sprintf('%s.%s LIKE %s', $t, $field, static::quote($pattern));
        }

        return $statements;
    }
}
