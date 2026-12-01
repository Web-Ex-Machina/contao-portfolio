<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

class M20260904_DeleteTranslationsWithNoLocale extends AbstractMigration
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        // If the database table itself does not exist we should do nothing
        if (!$schemaManager->tablesExist(['tl_wem_portfolio', 'tl_wem_portfolio_l10n'])) {
            return false;
        }

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_wem_portfolio_l10n WHERE language = ''") > 0;
    }

    public function run(): MigrationResult
    {
        $deleted = $this->connection->executeStatement("DELETE FROM tl_wem_portfolio_l10n WHERE language = ''");

        return $this->createResult(
            true,
            $deleted.' portfolio translations with no locales deleted.'
        );
    }
}
