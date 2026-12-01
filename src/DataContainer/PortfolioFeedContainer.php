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

use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;

class PortfolioFeedContainer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Slug $slug,
    ) {
    }

    /**
     * Auto-generate an article alias if it has not been set yet.
     *
     * @throws \Exception
     */
    public function generateAlias($varValue, DataContainer $dc): string
    {
        $aliasExists = fn (string $alias): bool => false !== $this->connection->fetchOne('SELECT id FROM tl_wem_portfolio_feed WHERE alias=? AND id!=?', [$alias, $dc->id]);

        // Generate an alias if there is none
        if (!$varValue) {
            $varValue = $this->slug->generate((string) $dc->activeRecord->title, (int) $dc->activeRecord->jumpTo, $aliasExists);
        } elseif ($aliasExists($varValue)) {
            throw new \Exception(\sprintf($GLOBALS['TL_LANG']['ERR']['aliasExists'], $varValue));
        }

        return $varValue;
    }
}
