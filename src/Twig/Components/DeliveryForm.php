<?php

namespace AppBundle\Twig\Components;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Entity\DeliveryForm as DeliveryFormEntity;
use AppBundle\Form\DeliveryEmbedItineraryType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent]
class DeliveryForm
{
    public string $form;
    public string $title = '';
    public string $text = '';

    public function __construct(
        private FormFactoryInterface $formFactory,
        private IriConverterInterface $iriConverter,
        private EntityManagerInterface $entityManager)
    {}

    public function getDeliveryForm(): ?DeliveryFormEntity
    {
        $qb = $this->entityManager
            ->getRepository(DeliveryFormEntity::class)
            ->createQueryBuilder('f');

        $qb->where('f.showHomepage = :showHomepage');
        $qb->setParameter('showHomepage', true);
        $qb->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * The homepage teaser renders the first step of the embedded form's flow,
     * and posts it straight to that flow -- so it must be built from the very
     * same form type the flow uses for step 1.
     *
     * @see \AppBundle\Form\DeliveryEmbedFlow
     */
    public function createDeliveryFormView(DeliveryFormEntity $deliveryForm): FormView
    {
        return $this->formFactory->create(DeliveryEmbedItineraryType::class, $deliveryForm->createDelivery(), [
            'with_time_slot' => $deliveryForm->getEffectiveTimeSlot(),
        ])->createView();
    }

    public function getResourceFromIri(string $iri): ?DeliveryFormEntity
    {
        return $this->iriConverter->getResourceFromIri($iri);
    }
}
