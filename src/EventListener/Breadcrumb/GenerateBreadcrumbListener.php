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

namespace WEM\PortfolioBundle\EventListener\Breadcrumb;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\Input;
use Contao\Module;
use Symfony\Component\HttpFoundation\RequestStack;
use WEM\PortfolioBundle\Service\PortfolioService;

class GenerateBreadcrumbListener
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly PortfolioService $service,
    ) {
    }

    #[AsHook('generateBreadcrumb', priority: 100)]
    public function onGenerateBreadcrumb(array $items, Module $module): array
    {
        // Only for portfolio URLs (/category/x/item/y)
        if (!Input::get('item') || !Input::get('category')) {
            return $items;
        }

        try {
            $service = $this->service->withItem((string) Input::get('item'));
        } catch (\Exception) {
            return $items;
        }

        $item = $service->getModel();

        if (!$item->isPublished() || $item->getRelated('pid')?->alias !== Input::get('category')) {
            return $items;
        }

        array_pop($items);

        $items[] = [
            'isRoot' => false,
            'isActive' => true,
            'href' => $this->requestStack->getCurrentRequest()?->getRequestUri() ?? '',
            'title' => $service->getField('title'),
            'link' => $service->getField('title'),
            'class' => '',
        ];

        return $items;
    }
}
