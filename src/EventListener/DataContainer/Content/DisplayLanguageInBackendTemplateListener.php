<?php

declare(strict_types=1);

namespace WEM\PortfolioBundle\EventListener\DataContainer\Content;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\StringUtil;
use Symfony\Component\HttpFoundation\RequestStack;
use WEM\PortfolioBundle\Model\Portfolio;

#[AsHook('getContentElement')]
class DisplayLanguageInBackendTemplateListener
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ScopeMatcher $scopeMatcher,
        private readonly Locales $locales,
    ) {
    }

    public function __invoke(ContentModel $contentModel, string $buffer, $element): string
    {
        // Only in the backend, for the portfolio contents
        if (!$this->isBackend() || Portfolio::getTable() !== $contentModel->ptable) {
            return $buffer;
        }

        $strLang = 'NR';

        if ($contentModel->wem_language) {
            $strLang = $this->locales->getLocales(null, false)[$contentModel->wem_language] ?? $contentModel->wem_language;
        }

        return '<strong>'.StringUtil::specialchars($strLang).'</strong><br>'.$buffer;
    }

    private function isBackend(): bool
    {
        $request = $this->requestStack->getCurrentRequest();

        return null !== $request && $this->scopeMatcher->isBackendRequest($request);
    }
}
