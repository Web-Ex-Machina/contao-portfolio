<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\EventListener\DataContainer\Content;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Add the language field to the content elements of the portfolio items.
 */
#[AsCallback(table: 'tl_content', target: 'config.onload')]
class UpdatePalettesCallback
{
    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __invoke(DataContainer|null $dc = null): void
    {
        if ('wem_portfolio_feed' !== $this->requestStack->getCurrentRequest()?->query->get('do')) {
            return;
        }

        $manipulator = PaletteManipulator::create()
            ->addLegend('language', null)
            ->addField('wem_language', 'language', PaletteManipulator::POSITION_APPEND)
        ;

        foreach (array_keys($GLOBALS['TL_DCA']['tl_content']['palettes']) as $key) {
            if ('__selector__' === $key || 'default' === $key) {
                continue;
            }

            $manipulator->applyToPalette($key, 'tl_content');
        }
    }
}
