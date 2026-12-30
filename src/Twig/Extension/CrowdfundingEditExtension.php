<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Twig\Extension;

use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\CrowdfundingBundle\Controller\Management\CrowdfundingCrudController;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

// Adds edit links to hardcoded campaign page sections, which block overlays cannot reach
class CrowdfundingEditExtension
{
    public function __construct(
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly ConfigServiceInterface $configService,
        private readonly Security $security,
    ) {
    }

    // Edit screen url on a named field (field-focus.js "focusField"), null for non-editors
    #[AsTwigFunction('crowdfunding_edit_url')]
    public function getEditUrl(?Crowdfunding $crowdfunding, string $field): ?string
    {
        if (null === $crowdfunding || !$this->security->isGranted((string) $this->configService->get('site-role-editor'))) {
            return null;
        }

        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(CrowdfundingCrudController::class)
            ->setAction(Action::EDIT)
            ->setEntityId($crowdfunding->getId())
            ->set('focusField', $field)
            ->generateUrl();
    }
}
