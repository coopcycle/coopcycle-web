<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Entity\Subcontracting\Contractor;
use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Entity\Task;
use AppBundle\Form\Subcontracting\ContractorType;
use AppBundle\Form\Subcontracting\SubcontractorType;
use AppBundle\Service\Subcontracting\ContractorConnection;
use AppBundle\Service\Subcontracting\DeliveryRetrier;
use AppBundle\Service\Subcontracting\Exception\DeliveryNotRetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration of the coops we send deliveries to (subcontractors) and of
 * the coops that send deliveries to us (contractors).
 *
 * @see docs/subcontracting.md
 */
class SubcontractingController extends AbstractController
{
    public function __construct(
        private bool $subcontractingEnabled,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
        private RequestStack $requestStack,
        private ContractorConnection $contractorConnection,
        private IriConverterInterface $iriConverter,
        private DeliveryRetrier $deliveryRetrier,
    ) {}

    #[Route(path: '/admin/subcontracting', name: 'admin_subcontracting', methods: ['GET'])]
    public function indexAction(): Response
    {
        $this->denyUnlessAvailable();

        return $this->render('admin/subcontracting/index.html.twig', [
            'subcontractors' => $this->entityManager->getRepository(Subcontractor::class)->findBy([], ['name' => 'ASC']),
            'contractors' => $this->entityManager->getRepository(Contractor::class)->findBy([], ['id' => 'ASC']),
            'base_url' => $this->getBaseUrl(),
        ]);
    }

    /**
     * The dispatch board only knows the tasks: this finds the form that does
     * their delivery again, or the delivery that already does.
     */
    #[Route(path: '/admin/subcontracting/tasks/{id}/retry', name: 'admin_subcontracting_retry', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function retryAction(int $id): Response
    {
        if (!$this->subcontractingEnabled) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted('ROLE_DISPATCHER');

        $delivery = $this->entityManager->getRepository(Task::class)->find($id)?->getDelivery();
        if (is_null($delivery) || is_null($delivery->getStore()) || is_null($delivery->getOrder())) {
            throw $this->createNotFoundException();
        }

        $retryId = DeliveryRetrier::getRetryId($delivery);
        try {
            $this->deliveryRetrier->assertRetryable($delivery);
        } catch (DeliveryNotRetryableException $e) {
            $this->addFlash('notice', $this->translator->trans($e->getTranslationKey()));

            return $this->redirectToRoute('admin_delivery', ['id' => $retryId ?? $delivery->getId()]);
        }

        return $this->redirectToRoute('admin_store_delivery_new', [
            'id' => $delivery->getStore()->getId(),
            'from' => $this->iriConverter->getIriFromResource($delivery),
            'action' => 'retry',
        ]);
    }

    #[Route(path: '/admin/subcontracting/subcontractors/new', name: 'admin_subcontracting_subcontractor_new', methods: ['GET', 'POST'])]
    public function newSubcontractorAction(Request $request): Response
    {
        $this->denyUnlessAvailable();

        return $this->renderSubcontractorForm(new Subcontractor(), $request);
    }

    #[Route(path: '/admin/subcontracting/subcontractors/{id}', name: 'admin_subcontracting_subcontractor', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function subcontractorAction(int $id, Request $request): Response
    {
        $this->denyUnlessAvailable();

        /** @var ?Subcontractor $subcontractor */
        $subcontractor = $this->entityManager->getRepository(Subcontractor::class)->find($id);

        if (is_null($subcontractor)) {
            throw $this->createNotFoundException();
        }

        return $this->renderSubcontractorForm($subcontractor, $request);
    }

    #[Route(path: '/admin/subcontracting/subcontractors/{id}/delete', name: 'admin_subcontracting_subcontractor_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteSubcontractorAction(int $id, Request $request): Response
    {
        $this->denyUnlessAvailable();

        /** @var ?Subcontractor $subcontractor */
        $subcontractor = $this->entityManager->getRepository(Subcontractor::class)->find($id);

        if (is_null($subcontractor)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(sprintf('delete_subcontractor_%d', $id), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        //TODO Refuse once subcontracts exist for it, and suggest disabling instead
        $this->entityManager->remove($subcontractor);
        $this->entityManager->flush();

        $this->addFlash('notice', $this->translator->trans('subcontracting.deleted'));

        return $this->redirectToRoute('admin_subcontracting');
    }

    #[Route(path: '/admin/subcontracting/contractors/new', name: 'admin_subcontracting_contractor_new', methods: ['GET', 'POST'])]
    public function newContractorAction(Request $request): Response
    {
        $this->denyUnlessAvailable();

        return $this->renderContractorForm(new Contractor(), $request);
    }

    #[Route(path: '/admin/subcontracting/contractors/{id}', name: 'admin_subcontracting_contractor', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function contractorAction(int $id, Request $request): Response
    {
        $this->denyUnlessAvailable();

        /** @var ?Contractor $contractor */
        $contractor = $this->entityManager->getRepository(Contractor::class)->find($id);

        if (is_null($contractor)) {
            throw $this->createNotFoundException();
        }

        return $this->renderContractorForm($contractor, $request);
    }

    /**
     * New secrets, when the code went somewhere it shouldn't, or to reconnect.
     */
    #[Route(path: '/admin/subcontracting/contractors/{id}/renew', name: 'admin_subcontracting_contractor_renew', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function renewContractorAction(int $id, Request $request): Response
    {
        $this->denyUnlessAvailable();

        /** @var ?Contractor $contractor */
        $contractor = $this->entityManager->getRepository(Contractor::class)->find($id);

        if (is_null($contractor)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(sprintf('renew_contractor_%d', $id), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->contractorConnection->renew($contractor);
        $this->entityManager->flush();

        $this->addFlash('notice', $this->translator->trans('subcontracting.contractor.code.renewed'));

        return $this->redirectToRoute('admin_subcontracting_contractor', ['id' => $id]);
    }

    #[Route(path: '/admin/subcontracting/contractors/{id}/delete', name: 'admin_subcontracting_contractor_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteContractorAction(int $id, Request $request): Response
    {
        $this->denyUnlessAvailable();

        /** @var ?Contractor $contractor */
        $contractor = $this->entityManager->getRepository(Contractor::class)->find($id);

        if (is_null($contractor)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(sprintf('delete_contractor_%d', $id), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        //TODO Refuse once requests exist for it, and suggest disabling instead
        $this->entityManager->remove($contractor);
        $this->entityManager->flush();

        $this->addFlash('notice', $this->translator->trans('subcontracting.deleted'));

        return $this->redirectToRoute('admin_subcontracting');
    }

    private function renderSubcontractorForm(Subcontractor $subcontractor, Request $request): Response
    {
        $form = $this->createForm(SubcontractorType::class, $subcontractor);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($subcontractor);
            $this->entityManager->flush();

            $this->addFlash('notice', $this->translator->trans('global.changesSaved'));

            return $this->redirectToRoute('admin_subcontracting_subcontractor', ['id' => $subcontractor->getId()]);
        }

        return $this->render('admin/subcontracting/subcontractor.html.twig', [
            'form' => $form->createView(),
            'subcontractor' => $subcontractor,
            'base_url' => $this->getBaseUrl(),
        ]);
    }

    private function renderContractorForm(Contractor $contractor, Request $request): Response
    {
        $form = $this->createForm(ContractorType::class, $contractor);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // A store made by the form
            $this->entityManager->persist($contractor->getStore());
            $this->entityManager->persist($contractor);
            $this->contractorConnection->connect($contractor);
            $this->entityManager->flush();

            $this->addFlash('notice', $this->translator->trans('global.changesSaved'));

            return $this->redirectToRoute('admin_subcontracting_contractor', ['id' => $contractor->getId()]);
        }

        $isSaved = !is_null($contractor->getId());

        return $this->render('admin/subcontracting/contractor.html.twig', [
            'form' => $form->createView(),
            'contractor' => $contractor,
            'base_url' => $this->getBaseUrl(),
            'connection_code' => $isSaved ? $this->contractorConnection->code($contractor, $this->getBaseUrl()) : null,
        ]);
    }

    private function denyUnlessAvailable(): void
    {
        if (!$this->subcontractingEnabled) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted('ROLE_ADMIN');
    }

    /**
     * The address the other coop has to configure for us.
     */
    private function getBaseUrl(): string
    {
        return $this->requestStack->getMainRequest()->getSchemeAndHttpHost();
    }
}
