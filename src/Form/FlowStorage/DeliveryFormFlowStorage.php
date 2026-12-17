<?php

namespace AppBundle\Form\FlowStorage;

use AppBundle\Entity\DeliveryForm;
use AppBundle\Entity\DeliveryFormSubmission;
use Craue\FormFlowBundle\Storage\DataManager;
use Craue\FormFlowBundle\Storage\StorageInterface;
use Doctrine\ORM\EntityManagerInterface;
use Hashids\Hashids;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Stores form flow data in a DeliveryFormSubmission row, keyed by a hashid
 * carried in the URL, instead of in the session.
 *
 * The embedded delivery form is meant to be served inside an iframe on a
 * coop's own website. Craue's default storage keys everything off the session
 * (@see \Craue\FormFlowBundle\Storage\UserSessionStorageKeyGenerator), and the
 * session cookie is only made cross-site usable when the request carries an
 * "embed" query parameter (@see \AppBundle\Session\NativeSessionStorageFactory)
 * -- which the iframe snippet coops have deployed does not do. Even with
 * SameSite=None, Safari and Firefox block or partition third-party cookies
 * outright, so a session-backed wizard would silently lose its state.
 *
 * Carrying the key in the URL is how the form already worked before it became
 * a flow, and it keeps working with third-party cookies disabled entirely.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/4859
 * @see https://github.com/coopcycle/coopcycle-web/issues/735
 */
class DeliveryFormFlowStorage implements StorageInterface
{
    /**
     * Name of the query parameter carrying the submission hashid. Same name
     * the form used before it became a flow.
     */
    public const REQUEST_PARAM = 'data';

    private const HASHID_LENGTH = 12;

    private ?DeliveryFormSubmission $submission = null;
    private bool $resolved = false;

    /**
     * In-memory mirror of the submission's flow data, so that repeated get()
     * calls within one request do not unserialize over and over.
     */
    private ?array $data = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly EntityManagerInterface $entityManager,
        private readonly string $secret,
    ) {
    }

    public function set($key, $value)
    {
        $data = $this->readData();
        $data[$key] = $value;
        $this->data = $data;

        $submission = $this->resolveSubmission();

        if (null === $submission) {

            // Binding a flow initialises an empty storage slot on every single
            // request, including the plain GET that first renders the form.
            // Creating a row for that would mean one row per page view of
            // every page embedding the form, so hold off until a step actually
            // has something in it.
            if (!$this->hasStepData($data)) {
                return;
            }

            $submission = $this->createSubmission();
        }

        $submission->setFlowData(serialize($data));

        $this->entityManager->flush();
    }

    /**
     * Whether a payload holds data for at least one step, as opposed to the
     * empty slot a flow writes when it binds.
     *
     * @see \Craue\FormFlowBundle\Storage\DataManager::save()
     */
    private function hasStepData(array $data): bool
    {
        foreach ($data as $flows) {
            if (!is_array($flows)) {
                continue;
            }

            foreach ($flows as $instances) {
                if (!is_array($instances)) {
                    continue;
                }

                foreach ($instances as $instance) {
                    if (is_array($instance) && !empty($instance[DataManager::DATA_KEY])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function get($key, $default = null)
    {
        $data = $this->readData();

        return array_key_exists($key, $data) ? $data[$key] : $default;
    }

    public function has($key)
    {
        return array_key_exists($key, $this->readData());
    }

    public function remove($key)
    {
        $submission = $this->resolveSubmission();

        if (null === $submission) {
            return;
        }

        $data = $this->readData();

        if (!array_key_exists($key, $data)) {
            return;
        }

        unset($data[$key]);

        $this->data = $data;

        $submission->setFlowData([] === $data ? null : serialize($data));

        $this->entityManager->flush();
    }

    /**
     * The submission the flow is being stored in, if one exists yet. It is
     * created lazily, on the first write, i.e. once the first step validates.
     */
    public function getSubmission(): ?DeliveryFormSubmission
    {
        return $this->resolveSubmission();
    }

    /**
     * The hashid to put in the URL so that the next request finds this
     * submission again.
     */
    public function getHashid(): ?string
    {
        $submission = $this->resolveSubmission();

        return null !== $submission ? $this->hashids()->encode($submission->getId()) : null;
    }

    private function readData(): array
    {
        if (null !== $this->data) {
            return $this->data;
        }

        $submission = $this->resolveSubmission();

        if (null === $submission || null === $submission->getFlowData()) {
            return $this->data = [];
        }

        $data = @unserialize($submission->getFlowData(), ['allowed_classes' => false]);

        return $this->data = is_array($data) ? $data : [];
    }

    private function resolveSubmission(): ?DeliveryFormSubmission
    {
        if ($this->resolved) {
            return $this->submission;
        }

        $this->resolved = true;

        $request = $this->requestStack->getCurrentRequest();

        if (null === $request || !$request->query->has(self::REQUEST_PARAM)) {
            return null;
        }

        $decoded = $this->hashids()->decode($request->query->get(self::REQUEST_PARAM));

        if (count($decoded) !== 1) {
            return null;
        }

        return $this->submission = $this->entityManager
            ->getRepository(DeliveryFormSubmission::class)
            ->find(current($decoded));
    }

    private function createSubmission(): DeliveryFormSubmission
    {
        $submission = new DeliveryFormSubmission();
        $submission->setDeliveryForm($this->resolveDeliveryForm());
        // $data only becomes meaningful once the whole flow has been walked;
        // until then it holds an empty payload, and $price stays null.
        $submission->setData(serialize([]));

        $this->entityManager->persist($submission);
        // Flush right away so that getHashid() has an id to encode.
        $this->entityManager->flush();

        $this->resolved = true;

        return $this->submission = $submission;
    }

    private function resolveDeliveryForm(): DeliveryForm
    {
        $request = $this->requestStack->getCurrentRequest();
        $hashid = null !== $request ? $request->attributes->get('hashid') : null;

        if (null === $hashid) {
            throw new \LogicException('Cannot create a delivery form submission outside of a delivery form request.');
        }

        $decoded = $this->hashids()->decode($hashid);

        if (count($decoded) !== 1) {
            throw new \LogicException(sprintf('Hashid "%s" could not be decoded', $hashid));
        }

        $deliveryForm = $this->entityManager
            ->getRepository(DeliveryForm::class)
            ->find(current($decoded));

        if (null === $deliveryForm) {
            throw new \LogicException(sprintf('DeliveryForm #%d does not exist', current($decoded)));
        }

        return $deliveryForm;
    }

    private function hashids(): Hashids
    {
        return new Hashids($this->secret, self::HASHID_LENGTH);
    }
}
