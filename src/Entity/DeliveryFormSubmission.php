<?php

namespace AppBundle\Entity;

use Gedmo\Timestampable\Traits\Timestampable;

class DeliveryFormSubmission
{
    use Timestampable;

    private $id;
    private $deliveryForm;
    private $data;
    private $price;

    /**
     * Serialized step data of the multi-step form flow, while the wizard is in
     * progress. Reset to null once the submission is complete, at which point
     * $data holds the merged payload.
     *
     * @see \AppBundle\Form\FlowStorage\DeliveryFormFlowStorage
     */
    private ?string $flowData = null;

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @return mixed
     */
    public function getDeliveryForm()
    {
        return $this->deliveryForm;
    }

    /**
     * @param mixed $deliveryForm
     *
     * @return self
     */
    public function setDeliveryForm($deliveryForm)
    {
        $this->deliveryForm = $deliveryForm;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * @param mixed $data
     *
     * @return self
     */
    public function setData($data)
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getPrice()
    {
        return $this->price;
    }

    /**
     * @param mixed $price
     *
     * @return self
     */
    public function setPrice($price)
    {
        $this->price = $price;

        return $this;
    }

    public function getFlowData(): ?string
    {
        return $this->flowData;
    }

    public function setFlowData(?string $flowData): self
    {
        $this->flowData = $flowData;

        return $this;
    }

    /**
     * A submission is complete once the whole flow has been walked, priced and
     * merged into $data. Incomplete submissions are abandoned wizards.
     */
    public function isComplete(): bool
    {
        return null !== $this->price;
    }
}
