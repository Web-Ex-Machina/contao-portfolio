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
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag;
use Contao\CoreBundle\Routing\ResponseContext\ResponseContextAccessor;
use Contao\CoreBundle\Security\Authentication\Token\TokenChecker;
use Contao\CoreBundle\String\HtmlDecoder;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\Util\UrlUtil;
use Contao\Input;
use Contao\ModuleModel;
use Contao\PageModel;
use Contao\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WEM\PortfolioBundle\Model\Portfolio;
use WEM\PortfolioBundle\Model\PortfolioL10n;

#[AsFrontendModule(
    ReaderModuleController::TYPE,
    category: 'wem_portfolio',
    template: 'mod_wem_portfolio_reader'
)]
class ReaderModuleController extends ModuleController
{
    public const TYPE = 'wem_portfolio_reader';

    protected ?Portfolio $portfolio = null;

    public function __construct(
        private readonly ContentUrlGenerator $contentUrlGenerator,
        private readonly ResponseContextAccessor $responseContextAccessor,
        private readonly HtmlDecoder $htmlDecoder,
        private readonly InsertTagParser $insertTagParser,
        private readonly TokenChecker $tokenChecker,
    ) {
    }

    protected function getResponse(Template $template, ModuleModel $model, Request $request): Response
    {
        $this->model = $model;
        $this->feeds = $this->getFeeds();

        // Redirect the "auto_item" URLs to the canonical "/category/x/item/y" ones
        if ((!Input::get('category') || !Input::get('item')) && Input::get('auto_item') && $this->redirectsAutoItem()) {
            return $this->redirectAutoItem((string) Input::get('auto_item'));
        }

        $item = (string) (Input::get('item') ?: Input::get('auto_item'));
        $this->portfolio = '' !== $item ? $this->findItem($item) : null;

        if (!$this->portfolio || !$this->isVisible($this->portfolio)) {
            throw new PageNotFoundException('Page not found: '.$request->getUri());
        }

        if ($this->model->overviewPage && ($overviewPage = PageModel::findById($this->model->overviewPage))) {
            $template->referer = $this->contentUrlGenerator->generate($overviewPage);
            $template->back = $this->model->customLabel ?: ($GLOBALS['TL_LANG']['MSC']['goBack'] ?? '');
        }

        // Overwrite the page metadata
        $responseContext = $this->responseContextAccessor->getResponseContext();

        if ($responseContext?->has(HtmlHeadBag::class)) {
            $htmlHeadBag = $responseContext->get(HtmlHeadBag::class);

            if ($this->portfolio->pageTitle) {
                $htmlHeadBag->setTitle($this->portfolio->pageTitle);
            } elseif ($this->portfolio->title) {
                $htmlHeadBag->setTitle($this->portfolio->title);
            }

            if ($this->portfolio->description) {
                $htmlHeadBag->setMetaDescription($this->htmlDecoder->inputEncodedToPlainText($this->portfolio->description));
            } elseif ($this->portfolio->teaser) {
                $htmlHeadBag->setMetaDescription($this->htmlDecoder->htmlToPlainText($this->portfolio->teaser));
            }

            if ($this->portfolio->robots) {
                $htmlHeadBag->setMetaRobots($this->portfolio->robots);
            }

            if ($this->portfolio->canonicalLink) {
                $url = $this->insertTagParser->replaceInline($this->portfolio->canonicalLink);

                // Ensure absolute links
                if (!preg_match('#^https?://#', $url)) {
                    $url = UrlUtil::makeAbsolute($url, $request->getUri());
                }

                $htmlHeadBag->setCanonicalUri($url);
            }
        }

        // Add the articles
        $template->portfolio = $this->parsePortfolio($this->portfolio);
        $template->moduleId = $this->model->id;

        return $template->getResponse();
    }

    protected function findItem(string $item): ?Portfolio
    {
        return Portfolio::findByIdOrSlug($item) ?? PortfolioL10n::findByIdOrSlug($item)?->getRelated('pid');
    }

    /**
     * Only show published items of the module feeds (except in preview mode).
     */
    protected function isVisible(Portfolio $item): bool
    {
        if ([] !== $this->feeds && !\in_array((int) $item->pid, array_map('intval', $this->feeds), true)) {
            return false;
        }

        return $item->isPublished() || $this->tokenChecker->isPreviewMode();
    }

    protected function redirectsAutoItem(): bool
    {
        return true;
    }

    protected function redirectAutoItem(string $autoItem): Response
    {
        $objItem = $this->findItem($autoItem);

        if (!$objItem || !$this->isVisible($objItem)) {
            throw new PageNotFoundException('Page not found: '.$autoItem);
        }

        return $this->redirect(
            $this->contentUrlGenerator->generate($objItem, [], UrlGeneratorInterface::ABSOLUTE_URL),
            Response::HTTP_MOVED_PERMANENTLY,
        );
    }
}
