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
use Contao\CoreBundle\Exception\ForwardPageNotFoundException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;
use Contao\Input;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use WEM\PortfolioBundle\Service\PortfolioService;

/**
 * Examples:
 * {{portfolio::title}} - field of the current item
 * {{portfolio::title::1}} - field of a specific item (ID or slug)
 * {{portfolio::url::1}} - URL of a specific item (add "::absolute" for an absolute URL).
 */
#[AsInsertTag('portfolio')]
class PortfolioInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly PortfolioService $service,
    ) {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $this->framework->initialize();

        $field = (string) $insertTag->getParameters()->get(0);
        $item = $insertTag->getParameters()->get(1) ?? Input::get('item');

        if ('' === $field || !\is_string($item) || '' === $item) {
            return new InsertTagResult('');
        }

        try {
            $service = $this->service->withItem($item);
        } catch (\Exception) {
            return new InsertTagResult('');
        }

        if ('url' === $field) {
            $absolute = \in_array('absolute', $insertTag->getParameters()->all(), true);

            try {
                return new InsertTagResult(
                    $service->getUrl([], $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH),
                    OutputType::url,
                );
            } catch (ForwardPageNotFoundException|RoutingException) {
                return new InsertTagResult('');
            }
        }

        try {
            $value = $service->getField($field);
        } catch (\Exception) {
            return new InsertTagResult('');
        }

        // Files: return the path
        if (\is_array($value) && \array_key_exists('path', $value)) {
            return new InsertTagResult((string) $value['path'], OutputType::url);
        }

        if (\is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        if (!\is_scalar($value)) {
            return new InsertTagResult('');
        }

        $eval = $GLOBALS['TL_DCA']['tl_wem_portfolio']['fields'][$field]['eval'] ?? [];
        $isHtml = !empty($eval['rte']) || !empty($eval['allowHtml']);

        return new InsertTagResult((string) $value, $isHtml ? OutputType::html : OutputType::text);
    }
}
