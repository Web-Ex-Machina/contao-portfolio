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

use Contao\StringUtil;

class PortfolioFeedAttributeL10nContainer
{
    /**
     * Format items list.
     */
    public function listItems(array $r): string
    {
        return \sprintf(
            '%s <span style="color:#888">[%s]</span>',
            $r['language'],
            StringUtil::specialchars((string) $r['label'])
        );
    }
}
