<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\Routing;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\Content\ContentUrlResolverInterface;
use Contao\CoreBundle\Routing\Content\ContentUrlResult;
use Contao\CoreBundle\Util\LocaleUtil;
use Contao\PageModel;
use Symfony\Component\HttpFoundation\RequestStack;
use Terminal42\ChangeLanguage\PageFinder;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioFeed;
use WEM\PortfolioBundle\Service\PortfolioService;

class PortfolioResolver implements ContentUrlResolverInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly RequestStack $requestStack,
        private readonly PortfolioService $service,
    ) {
    }

    public function resolve(object $content): ContentUrlResult|null
    {
        if (!$content instanceof Portfolio) {
            return null;
        }

        $pageAdapter = $this->framework->getAdapter(PageModel::class);
        $archiveAdapter = $this->framework->getAdapter(PortfolioFeed::class);

        $objTarget = $pageAdapter->findPublishedById((int) $archiveAdapter->findById($content->pid)?->jumpTo);

        // Link to the page of the current language, if any (there is no request in CLI)
        $locale = $this->requestStack->getCurrentRequest()?->getLocale();

        if ($objTarget && $locale) {
            $objTarget = (new PageFinder())->findAssociatedForLanguage($objTarget, $locale);
        }

        return ContentUrlResult::resolve($objTarget);
    }

    public function getParametersForContent(object $content, PageModel $pageModel): array
    {
        if (!$content instanceof Portfolio) {
            return [];
        }

        // Use the slug of the target page language
        $locale = $pageModel->language ? LocaleUtil::formatAsLocale($pageModel->language) : null;
        $slug = $this->service->withItem($content, $locale)->getField('slug');

        $params = \sprintf(
            '/category/%s/item/%s',
            $content->getRelated('pid')?->alias,
            $slug ?: $content->id,
        );

        return ['parameters' => $params];
    }
}
