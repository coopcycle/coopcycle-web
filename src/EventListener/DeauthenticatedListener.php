<?php

namespace AppBundle\EventListener;

use AppBundle\Sylius\Cart\SessionStorage;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;

class DeauthenticatedListener
{
    public function __construct(private SessionStorage $storage)
    {}

    public function logoutOnChange(TokenDeauthenticatedEvent $event)
    {
        $this->storage->remove();
    }
}
