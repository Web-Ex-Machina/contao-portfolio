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

namespace WEM\PortfolioBundle\EventListener\ChangeLanguage;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\CoreBundle\Util\LocaleUtil;
use Contao\Input;
use Terminal42\ChangeLanguage\Event\ChangelanguageNavigationEvent;
use WEM\PortfolioBundle\Service\PortfolioService;

class ChangeLanguageNavigationListener
{
    public function __construct(
        private readonly PortfolioService $service,
    ) {
    }

    #[AsHook('changelanguageNavigation', priority: 100)]
    public function onChangelanguageNavigation(ChangelanguageNavigationEvent $event): void
    {
        if (!Input::get('item')) {
            return;
        }

        // The target language
        $language = $event->getNavigationItem()->getRootPage()->rootLanguage;

        if (!$language) {
            return;
        }

        try {
            $service = $this->service->withItem((string) Input::get('item'), LocaleUtil::formatAsLocale($language));
        } catch (\Exception) {
            return;
        }

        $event->getUrlParameterBag()->setUrlAttribute(
            'item',
            $service->getField('slug') ?: $service->getModel()->id,
        );
    }
}
