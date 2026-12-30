<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Listener;

use c975L\CrowdfundingBundle\Entity\CrowdfundingNews;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

// Dates news from both the campaign page and back office, which never goes through addNews()
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: CrowdfundingNews::class)]
#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: CrowdfundingNews::class)]
class CrowdfundingNewsListener
{
    // "preUpdate" not "preFlush", which fired for every loaded news and restamped them
    public function preUpdate(CrowdfundingNews $entity, PreUpdateEventArgs $event): void
    {
        $entity->setModification(new \DateTimeImmutable());
    }

    // The publication date is only defaulted, never imposed: a news reaching here with one already set - a fixture, an import, a later screen offering the field - keeps it
    public function prePersist(CrowdfundingNews $entity, PrePersistEventArgs $event): void
    {
        $entity->setCreation(new \DateTimeImmutable());

        // The column is not nullable and "preUpdate" never runs on an insert: without this, a news written in the back office would reach the table with no modification date at all
        $entity->setModification(new \DateTimeImmutable());

        if (null === $entity->getPublishedDate()) {
            $entity->setPublishedDate(new \DateTimeImmutable());
        }
    }
}
