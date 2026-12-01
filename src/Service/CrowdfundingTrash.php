<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Service;

use c975L\ConfigBundle\Entity\Redirect;
use c975L\ConfigBundle\Repository\RedirectRepository;
use c975L\CrowdfundingBundle\Entity\Crowdfunding;
use Doctrine\ORM\EntityManagerInterface;

// A campaign removed for good from the recycle bin, shared by its screen and the MCP tools: its url left answering 410 for good
class CrowdfundingTrash
{
    // The path a campaign's public page answers under
    public const string CROWDFUNDING_PATH = '/crowdfunding/';

    public function __construct(
        private readonly RedirectRepository $redirectRepository,
    ) {
    }

    // The campaign removed with everything it holds, its url answering 410
    public function purge(EntityManagerInterface $entityManager, Crowdfunding $crowdfunding): void
    {
        $this->writeGoneRedirect($entityManager, $crowdfunding);
        $entityManager->remove($crowdfunding);
        $entityManager->flush();
    }

    // A "gone" Redirect keeps answering 410 once the row is gone, faster acted on than a 404; redirects pointing at the url turned into "gone" rows too, a path an admin already covered left alone
    private function writeGoneRedirect(EntityManagerInterface $entityManager, Crowdfunding $crowdfunding): void
    {
        $fromPath = self::CROWDFUNDING_PATH . $crowdfunding->getSlug();

        foreach ($this->redirectRepository->findByToUrl($fromPath) as $redirect) {
            $redirect->setGone(true)->setToUrl(null);
        }

        if (null === $this->redirectRepository->findOneByFromPath($fromPath)) {
            $entityManager->persist(new Redirect()->setFromPath($fromPath)->setGone(true));
        }
    }
}
