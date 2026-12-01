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

namespace WEM\PortfolioBundle\InsertTag;

use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use WEM\PortfolioBundle\Model\Portfolio;

/**
 * Example {{countportfolios::1,2,3...}}.
 * The portfolio filters of the current request are applied.
 */
#[AsInsertTag('countportfolios')]
class CountPortfoliosInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $this->framework->initialize();

        $request = $this->requestStack->getCurrentRequest();
        $config = $request ? Portfolio::extractFilters(array_merge($request->request->all(), $request->query->all())) : [];

        // Retrieve the PIDs wanted
        $config['pid'] = array_map('intval', explode(',', (string) $insertTag->getParameters()->get(0)));
        $config['published'] = 1;

        return new InsertTagResult((string) Portfolio::countItems($config));
    }
}
