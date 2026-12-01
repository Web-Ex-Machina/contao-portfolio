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

namespace WEM\PortfolioBundle\DataContainer;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Contao\Input;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use WEM\PortfolioBundle\Model\PortfolioFeedAttribute;
use WEM\PortfolioBundle\Model\PortfolioL10n;

class PortfolioL10nContainer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Slug $slug,
    ) {
    }

    /**
     * Format items list.
     */
    public function listItems(array $r): string
    {
        return \sprintf(
            '%s <span style="color:#888">[%s]</span>',
            $r['language'],
            StringUtil::specialchars((string) $r['title'])
        );
    }

    /**
     * Update DCA palettes and add custom attributes.
     *
     * @throws \Exception
     */
    public function updatePalettes(DataContainer $dc): void
    {
        if ($dc->id && 'edit' === Input::get('act')) {
            $objItem = PortfolioL10n::findById($dc->id)?->getRelated('pid');

            if (!$objItem) {
                return;
            }

            $objAttributes = PortfolioFeedAttribute::findItems(['pid' => $objItem->pid]);

            if (!$objAttributes || 0 === $objAttributes->count()) {
                return;
            }

            $fields = array_map('trim', preg_split('/[,;]/', $GLOBALS['TL_DCA']['tl_wem_portfolio_l10n']['palettes']['default']));
            $objPalette = PaletteManipulator::create();

            while ($objAttributes->next()) {
                if ($objAttributes->translatable && !\in_array($objAttributes->name, $fields, true)) {
                    $objPalette->addField(
                        $objAttributes->name
                    );
                }
            }

            $objPalette->applyToPalette('default', 'tl_wem_portfolio_l10n');
        }
    }

    /**
     * @throws \Exception
     */
    public function generateSlug($varValue, DataContainer $dc): string
    {
        $aliasExists = fn (string $slug): bool => false !== $this->connection->fetchOne('SELECT id FROM tl_wem_portfolio_l10n WHERE slug=? AND id!=?', [$slug, $dc->id]);

        // Generate an alias if there is none
        if (!$varValue) {
            $varValue = $this->slug->generate((string) $dc->activeRecord->title, [], $aliasExists);
        } elseif ($aliasExists($varValue)) {
            throw new \Exception(\sprintf($GLOBALS['TL_LANG']['ERR']['aliasExists'], $varValue));
        }

        return $varValue;
    }
}
