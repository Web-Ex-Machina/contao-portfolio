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

use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\UtilsBundle\Classes\StringUtil;

#[AsFrontendModule(
    RemoteReaderModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_reader'
)]
class RemoteReaderModuleController extends ReaderModuleController
{
    public const TYPE = 'wem_portfolio_remote_reader';

    protected bool $isRemote = true;

    protected function getFeeds(): array
    {
        return StringUtil::deserialize($this->model->wem_portfolio_remote_feeds, true);
    }

    protected function findItem(string $item): ?Portfolio
    {
        return $this->requireApi()->getItem($item);
    }

    /**
     * The API only returns published items.
     */
    protected function isVisible(Portfolio $item): bool
    {
        return [] === $this->feeds || \in_array((int) $item->pid, array_map('intval', $this->feeds), true);
    }

    /**
     * Remote items cannot be resolved to a local URL: render them directly.
     */
    protected function redirectsAutoItem(): bool
    {
        return false;
    }
}
