<?php

/*
 * (c) 2025: 975L <contact@975l.com>
 * (c) 2025: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Entity;

use c975L\UiBundle\Contract\VichImageResizableInterface;
use c975L\UiBundle\Contract\VichMediaNamableInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity]
#[Vich\Uploadable]
class CrowdfundingCounterpartMedia extends Media implements VichImageResizableInterface, VichMediaNamableInterface
{
    #[Vich\UploadableField(mapping: 'block_media', fileNameProperty: 'name', size: 'size')]
    protected ?File $file = null;

    // The counterpart this media belongs to: a collection holding one at most, the unique column of CrowdfundingCounterpart::$media seeing to it, because an inverse one-to-one cannot be lazy and would cost a query for every media hydrated - read through getCrowdfundingCounterpart()
    /** @var Collection<int, CrowdfundingCounterpart> */
    #[ORM\OneToMany(targetEntity: CrowdfundingCounterpart::class, mappedBy: 'media', cascade: ['persist', 'remove'])]
    private Collection $crowdfundingCounterparts;

    // Starts with no counterpart, the listener or the fixtures attaching one
    public function __construct()
    {
        $this->crowdfundingCounterparts = new ArrayCollection();
    }

    // The one row the collection holds, read only when asked for
    public function getCrowdfundingCounterpart(): ?CrowdfundingCounterpart
    {
        $owner = $this->crowdfundingCounterparts->first();

        return $owner instanceof CrowdfundingCounterpart ? $owner : null;
    }

    // Replaces the one row the collection holds, or empties it
    public function setCrowdfundingCounterpart(?CrowdfundingCounterpart $crowdfundingCounterpart): static
    {
        $this->crowdfundingCounterparts->clear();
        if (null !== $crowdfundingCounterpart) {
            $this->crowdfundingCounterparts->add($crowdfundingCounterpart);
        }

        return $this;
    }

    public function getImageWidth(): int
    {
        return 300;
    }

    public function getVichMediaPath(): string
    {
        return 'medias/crowdfunding/counterparts/' . $this->getCrowdfundingCounterpart()->getSlug();
    }
}
