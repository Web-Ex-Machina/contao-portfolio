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

namespace WEM\PortfolioBundle\DataContainer;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Contao\Input;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeed;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\PortfolioBundle\Model\PortfolioL10n;

class PortfolioContainer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Slug $slug,
        private readonly Locales $locales,
    ) {
    }

    /**
     * Format items list.
     */
    public function listItems(array $r): string
    {
        $arrLanguages = $this->locales->getLocales(null, false);
        $arrTranslations = [];

        if ($r['language'] && \array_key_exists($r['language'], $arrLanguages)) {
            $arrTranslations[] = $arrLanguages[$r['language']];
        }

        $objTranslations = PortfolioL10n::findItems(['pid' => $r['id']]);
        if ($objTranslations) {
            while ($objTranslations->next()) {
                $language = $arrLanguages[$objTranslations->language] ?? $objTranslations->language;

                if (!\in_array($language, $arrTranslations, true)) {
                    $arrTranslations[] = $language;
                }
            }
        }

        return \sprintf(
            '%s <span style="color:#888">[%s]</span>',
            StringUtil::specialchars((string) $r['title']),
            implode(', ', $arrTranslations)
        );
    }

    /**
     * Update DCA palettes and add custom attributes.
     *
     * @throws \Exception
     */
    public function updatePalettes(DataContainer $dc): void
    {
        if (!$dc->id || 'edit' !== Input::get('act')) {
            return;
        }

        if (!$objItem = Portfolio::findById($dc->id)) {
            return;
        }

        $objAttributes = PortfolioFeedAttribute::findItems(['pid' => $objItem->pid]);

        if (!$objAttributes || 0 === $objAttributes->count()) {
            return;
        }

        $fields = array_map('trim', preg_split('/[,;]/', $GLOBALS['TL_DCA']['tl_wem_portfolio']['palettes']['default']));
        $objPalette = PaletteManipulator::create();

        while ($objAttributes->next()) {
            if (!\in_array($objAttributes->name, $fields, true)) {
                $objPalette->addField(
                    $objAttributes->name,
                    $objAttributes->insertInDca,
                    \constant(PaletteManipulator::class.'::'.($objAttributes->insertType ?: 'POSITION_APPEND'))
                );
            }
        }

        $objPalette->applyToPalette('default', 'tl_wem_portfolio');
    }

    /**
     * @throws \Exception
     */
    public function generateSlug($varValue, DataContainer $dc): string
    {
        $aliasExists = fn (string $slug): bool => false !== $this->connection->fetchOne('SELECT id FROM tl_wem_portfolio WHERE slug=? AND id!=?', [$slug, $dc->id]);

        // Generate an alias if there is none, with the slug settings of the feed target page
        if (!$varValue) {
            $varValue = $this->slug->generate((string) $dc->activeRecord->title, (int) PortfolioFeed::findById($dc->activeRecord->pid)?->jumpTo, $aliasExists);
        } elseif ($aliasExists($varValue)) {
            throw new \Exception(\sprintf($GLOBALS['TL_LANG']['ERR']['aliasExists'], $varValue));
        }

        return $varValue;
    }

    public function loadAttributeValues($varValue, DataContainer $dc): mixed
    {
        if (!$dc->activeRecord) {
            return $varValue;
        }

        return Portfolio::findById($dc->id)?->getAttributeValues($dc->field) ?? $varValue;
    }

    public function saveAttributeValues($varValue, DataContainer $dc): mixed
    {
        if (!$dc->activeRecord) {
            return $varValue;
        }

        Portfolio::findById($dc->id)?->saveAttributeValues($dc->field, $varValue);

        return $varValue;
    }
}
