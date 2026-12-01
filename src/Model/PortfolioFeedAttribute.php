<?php

declare(strict_types=1);

/**
 * Contao Portfolio for Contao Open Source CMS
 * Copyright (c) 2015-2024 Web ex Machina
 *
 * @category ContaoBundle
 * @package  Web-Ex-Machina/contao-portfolio
 * @author   Web ex Machina <contact@webexmachina.fr>
 * @link     https://github.com/Web-Ex-Machina/contao-portfolio/
 */

namespace WEM\PortfolioBundle\Model;

use Contao\Model\Collection;
use Contao\System;
use WEM\UtilsBundle\Model\Model;

/**
 * Reads and writes items.
 */
class PortfolioFeedAttribute extends Model
{
    /**
     * Table name.
     *
     * @var string
     */
    protected static $strTable = 'tl_wem_portfolio_feed_attribute';

    /**
     * Find items, depends on the arguments.
     *
     * @throws \Exception
     *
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
            $arrOptions['order'] = $t.'.createdAt DESC';
        }

        if ([] === $arrColumns) {
            return static::findAll($arrOptions);
        }

        return static::findBy($arrColumns, null, $arrOptions);
    }

    /**
     * Generic statements format.
     *
     * @param string $strField    [Column to format]
     * @param mixed  $varValue    [Value to use]
     * @param string $strOperator [Operator to use, default "="]
     */
    public static function formatStatement(string $strField, $varValue, string $strOperator = '='): array
    {
        $arrColumns = [];
        $t = static::$strTable;

        switch ($strField) {
            // Search by pid
            case 'pid':
                $ids = array_map('\intval', \is_array($varValue) ? $varValue : [$varValue]);
                $arrColumns[] = [] === $ids ? '1=0' : $t.'.pid IN('.implode(',', $ids).')';

                break;

            // Search by name
            case 'name':
                $connection = System::getContainer()->get('database_connection');
                $names = array_map(static fn ($v): string => $connection->quote((string) $v), \is_array($varValue) ? $varValue : [$varValue]);
                $arrColumns[] = [] === $names ? '1=0' : $t.'.name IN('.implode(',', $names).')';

                break;
        }

        return $arrColumns;
    }

    public function getL10nLabel(string $f, ?string $l = null): mixed
    {
        // Set default value
        $label = $this->{$f};

        // If $l is null, retrieve current language
        if (null === $l) {
            $r = System::getContainer()->get('request_stack')->getCurrentRequest();
            if (null !== $r) {
                $l = $r->getLocale();
            }
        }

        if (null === $l) {
            return $label;
        }

        // Try to retrieve a l10n entry for this pid and language
        $objL10n = PortfolioFeedAttributeL10n::findItems(['language' => $l, 'pid' => $this->id], 1);

        // If there is no translation available, retrieve the current field
        if (!$objL10n || !$objL10n->{$f}) {
            return $label;
        }

        return $objL10n->{$f};
    }

    public function getSyncColumn(): string
    {
        return match ($this->type) {
            'text', 'select' => 'value_varchar',
            'textarea' => 'value_text',
            'picker' => 'value_int',
            'fileTree' => 'value_binary',
            'listWizard' => 'value_blob',
            default => throw new \LogicException(\sprintf('Attribute type "%s" cannot be synchronized', $this->type)),
        };
    }
}
