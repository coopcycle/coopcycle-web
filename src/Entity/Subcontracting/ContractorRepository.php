<?php

declare(strict_types=1);

namespace AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Store;
use Doctrine\ORM\EntityRepository;

class ContractorRepository extends EntityRepository
{
    public function findOneByStore(Store $store): ?Contractor
    {
        return $this->findOneBy(['store' => $store]);
    }

    /**
     * Whether the store's deliveries come from another coop. Disabled
     * contractors count too: their past deliveries still came from them.
     */
    public function isContractorStore(Store $store): bool
    {
        return !is_null($this->findOneByStore($store));
    }
}
