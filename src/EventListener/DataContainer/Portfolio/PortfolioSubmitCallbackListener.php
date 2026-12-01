<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\EventListener\DataContainer\Portfolio;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioL10n;

/**
 * Always keep a translation in sync with the item main language.
 */
#[AsCallback(table: 'tl_wem_portfolio', target: 'config.onsubmit')]
class PortfolioSubmitCallbackListener
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function __invoke(DataContainer $dc): void
    {
        if (!$dc->id || !$dc->activeRecord?->language) {
            return;
        }

        if (!$objModel = Portfolio::findById((int) $dc->id)) {
            return;
        }

        // Try to find a translation
        $objL10n = PortfolioL10n::findTranslation((int) $dc->id, $dc->activeRecord->language);

        if (null === $objL10n) {
            $objL10n = new PortfolioL10n();
            $objL10n->createdAt = time();
            $objL10n->pid = $dc->id;
        }

        // Columns are indexed by their lowercased name
        $columns = array_map('strval', array_keys($this->connection->createSchemaManager()->listTableColumns('tl_wem_portfolio_l10n')));

        foreach ($objModel->row() as $col => $val) {
            if (\in_array($col, ['id', 'tstamp', 'pid'], true)) {
                continue;
            }

            if (\in_array(strtolower((string) $col), $columns, true)) {
                $objL10n->{$col} = $val;
            }
        }

        $objL10n->tstamp = time();
        $objL10n->save();
    }
}
