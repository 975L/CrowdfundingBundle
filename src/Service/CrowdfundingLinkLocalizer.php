<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\ConfigBundle\Service\LocalizedUrlGenerator;
use c975L\UiBundle\Contract\InternalLinkLocalizerInterface;

// Localizes this bundle's links, else a visitor on "/en/" returns to the writing language on first click
class CrowdfundingLinkLocalizer implements InternalLinkLocalizerInterface
{
    // The three routes answered bare and localised, listed since preview and draw have no localised route
    private const array PATHS = [
        '#^/crowdfunding$#' => 'crowdfunding_index',
        '#^/crowdfunding/lottery/(?<identifier>[a-zA-Z0-9\-]{13})$#' => 'lottery_display',
        '#^/crowdfunding/(?<slug>[a-zA-Z0-9\-]+)$#' => 'crowdfunding_display',
    ];

    public function __construct(private readonly LocalizedUrlGenerator $localizedUrlGenerator)
    {
    }

    public function localize(string $value): string
    {
        // A whole rich text: only what an href holds is a link, the same words elsewhere in the prose being prose
        if (str_contains($value, 'href="')) {
            return (string) preg_replace_callback(
                '#href="([^"]*)"#',
                fn (array $matches): string => sprintf('href="%s"', $this->localizePath($matches[1])),
                $value
            );
        }

        return $this->localizePath($value);
    }

    // The generator holds the whole rule - the language being read, the twin, the fallback - so a stored link, a menu item and a template's own "localized_path" all read a link the same way
    private function localizePath(string $path): string
    {
        foreach (self::PATHS as $pattern => $route) {
            if (1 !== preg_match($pattern, $path, $matches)) {
                continue;
            }

            // Route parameters read from the pattern's named groups, so a new one only changes the pattern
            $parameters = [];
            foreach ($matches as $name => $value) {
                if (\is_string($name)) {
                    $parameters[$name] = $value;
                }
            }

            return $this->localizedUrlGenerator->path($route, $parameters);
        }

        return $path;
    }
}
