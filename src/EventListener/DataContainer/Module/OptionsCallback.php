<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\EventListener\DataContainer\Module;

use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\Message;
use Doctrine\DBAL\Connection;
use WEM\PortfolioBundle\Controller\Frontend\FiltersModuleController;
use WEM\PortfolioBundle\Controller\Frontend\RemoteFiltersModuleController;
use WEM\PortfolioBundle\Model\PortfolioFeed;
use WEM\PortfolioBundle\Wrapper\PortfolioApi;
use WEM\UtilsBundle\Classes\Encryption;
use WEM\UtilsBundle\Classes\StringUtil;

class OptionsCallback
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Encryption $encryption,
    ) {
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_template.options')]
    public function getTemplates(DataContainer|null $dc = null): array
    {
        return Controller::getTemplateGroup('wem_portfolio_item_');
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_feeds.options')]
    public function getFeeds(DataContainer|null $dc = null): array
    {
        $arrFeeds = [];
        $objFeeds = PortfolioFeed::findAll();

        if (!$objFeeds || 0 === $objFeeds->count()) {
            return $arrFeeds;
        }

        while ($objFeeds->next()) {
            $arrFeeds[$objFeeds->id] = $objFeeds->title;
        }

        return $arrFeeds;
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_filters.options')]
    public function getFiltersOptions(DataContainer|null $dc = null): array
    {
        Controller::loadDataContainer('tl_wem_portfolio');
        $fields = [];

        foreach ($GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'] as $k => $v) {
            if (true === ($v['eval']['wemIsFilter'] ?? false)) {
                $fields[$k] = \sprintf('%s (%s)', ($v['label'][0] ?? null) ?: $k, $k);
            }
        }

        return $fields;
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_filters_module.options')]
    public function getFiltersModules(DataContainer|null $dc = null): array
    {
        return $this->getModulesByType(FiltersModuleController::TYPE);
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_remote_feeds.options')]
    public function getRemoteFeeds(DataContainer|null $dc = null): array
    {
        if (!$api = $this->getApi($dc)) {
            return [];
        }

        $feeds = $api->getFeeds();

        if ([] === $feeds) {
            Message::addInfo('No remote feeds were found');

            return [];
        }

        $options = [];

        foreach ($feeds as $f) {
            $options[$f['id']] = $f['title'];
        }

        return $options;
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_remote_filters.options')]
    public function getRemoteFiltersOptions(DataContainer|null $dc = null): array
    {
        if (!$api = $this->getApi($dc)) {
            return [];
        }

        $feeds = StringUtil::deserialize($dc->activeRecord->wem_portfolio_remote_feeds, true);

        if ([] === $feeds) {
            Message::addInfo('Configuration is missing: select feeds first');

            return [];
        }

        $options = [];

        foreach ($feeds as $f) {
            foreach ($api->getAttributes((int) $f) as $attribute) {
                if ($attribute->isFilter) {
                    $options[$attribute->name] = $attribute->label;
                }
            }
        }

        return $options;
    }

    #[AsCallback(table: 'tl_module', target: 'fields.wem_portfolio_remote_filters_module.options')]
    public function getRemoteFiltersModules(DataContainer|null $dc = null): array
    {
        return $this->getModulesByType(RemoteFiltersModuleController::TYPE);
    }

    private function getModulesByType(string $type): array
    {
        return $this->connection->fetchAllKeyValue('SELECT id, name FROM tl_module WHERE type = ? ORDER BY name', [$type]);
    }

    private function getApi(DataContainer|null $dc = null): ?PortfolioApi
    {
        // Return empty if no url or no apikey are defined
        if (!$dc?->activeRecord?->wem_portfolio_remote_url || !$dc->activeRecord->wem_portfolio_remote_apikey) {
            Message::addInfo('Configuration is missing: remote url and/or api key');

            return null;
        }

        // The active record contains the encrypted values
        return new PortfolioApi(
            (string) $this->encryption->decrypt_b64($dc->activeRecord->wem_portfolio_remote_url),
            (string) $this->encryption->decrypt_b64($dc->activeRecord->wem_portfolio_remote_apikey),
        );
    }
}
