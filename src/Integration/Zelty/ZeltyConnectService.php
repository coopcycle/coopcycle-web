<?php

namespace AppBundle\Integration\Zelty;

use AppBundle\Entity\LocalBusiness;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Connects a restaurant to Zelty: validates the API key,
 * registers the webhooks, and stores the key + webhook secret.
 */
class ZeltyConnectService
{
    public function __construct(
        private readonly ZeltyClient $zeltyClient,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly string $webhookBaseUrl = '',
    ) {}

    /**
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface when the key is invalid or Zelty is unreachable
     */
    public function connect(LocalBusiness $restaurant, string $apiKey): void
    {
        // The key is not saved on the restaurant yet, so set both explicitly.
        $this->zeltyClient->setAuth($apiKey);
        $this->zeltyClient->setRestaurantId($restaurant->getId());

        // Cheap authenticated GET to reject a bad key before registering webhooks.
        $this->zeltyClient->getTaxes();

        $this->registerWebhooks($restaurant);

        $restaurant->setZeltyApiKey($apiKey);
        $restaurant->setZeltyRestaurantId($this->resolveZeltyRestaurantId());
    }

    /**
     * Re-register the webhook list for a shop that is already connected.
     *
     * The subscription is only written when a key is saved, so a shop stays
     * on whatever list existed when it was connected: adding an event to
     * connect() does nothing for shops already using the integration. This is
     * how they catch up, without touching their stored key.
     *
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface when the key is no longer valid or Zelty is unreachable
     */
    public function resubscribe(LocalBusiness $restaurant): void
    {
        $apiKey = $restaurant->getZeltyApiKey();

        if ($apiKey === null || $apiKey === '') {
            throw new \InvalidArgumentException(
                sprintf('Restaurant #%d is not connected to Zelty', $restaurant->getId())
            );
        }

        $this->zeltyClient->setAuth($apiKey);
        $this->zeltyClient->setRestaurantId($restaurant->getId());

        $this->registerWebhooks($restaurant);
    }

    /**
     * @return string[] the events that were registered, keyed by event name
     */
    private function registerWebhooks(LocalBusiness $restaurant): array
    {
        $webhooks = [
            'catalog.push'                     => $this->webhookUrl('_api_/zelty/webhook/catalog/{restaurantId}_post', ['restaurantId' => $restaurant->getId()]),
            'dish.update'                      => $this->webhookUrl('_api_/zelty/webhook/dish.update_post'),
            'dish.delete'                      => $this->webhookUrl('_api_/zelty/webhook/dish.delete_post'),
            'dish.availability_update'         => $this->webhookUrl('_api_/zelty/webhook/dish.availability_update_post'),
            'menu.update'                      => $this->webhookUrl('_api_/zelty/webhook/menu.update_post'),
            'menu.delete'                      => $this->webhookUrl('_api_/zelty/webhook/menu.delete_post'),
            'menu.availability_update'         => $this->webhookUrl('_api_/zelty/webhook/menu.availability_update_post'),
            'option.update'                    => $this->webhookUrl('_api_/zelty/webhook/option.update_post'),
            'option_value.availability_update' => $this->webhookUrl('_api_/zelty/webhook/option_value.availability_update_post'),
            // Restaurant-level overrides. The catalog endpoint only ever
            // returns brand-level items, so without these a dish switched off
            // at this location alone never reaches us.
            'dish_override.update'             => $this->webhookUrl('_api_/zelty/webhook/dish_override.update_post'),
            'menu_override.update'             => $this->webhookUrl('_api_/zelty/webhook/menu_override.update_post'),
            'order.status.update'              => $this->webhookUrl('_api_/zelty/webhook/order.status.update_post'),
        ];

        // The secret Zelty returns here is ignored: it is the same for the whole
        // instance and is configured as ZELTY_WEBHOOK_SECRET.
        $this->zeltyClient->upsertWebhooks($webhooks);

        return $webhooks;
    }

    /**
     * Which Zelty restaurant this key belongs to, so brand-wide webhooks can
     * be matched to this shop.
     *
     * A shop-scoped key — what a restaurant is expected to paste in — sees
     * exactly one restaurant. A brand-wide key sees several and cannot say
     * which shop it stands for, so the id is left unset rather than guessed;
     * the shop then keeps the old unscoped webhook behaviour.
     *
     * Never fatal: the key has already been validated and its webhooks
     * registered by the time we get here, so failing the whole connect over
     * this would leave the restaurant unable to save a perfectly good key.
     * Worst case the id stays null and the backfill command picks it up.
     */
    private function resolveZeltyRestaurantId(): ?int
    {
        try {
            $restaurants = $this->zeltyClient->getRestaurants();
        } catch (\Throwable $e) {
            return null;
        }

        if (count($restaurants) !== 1 || !isset($restaurants[0]['id'])) {
            return null;
        }

        return (int) $restaurants[0]['id'];
    }

    private function webhookUrl(string $route, array $params = []): string
    {
        $path = $this->urlGenerator->generate($route, $params);

        if ($this->webhookBaseUrl !== '') {
            return rtrim($this->webhookBaseUrl, '/') . $path;
        }

        return $this->urlGenerator->generate($route, $params, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
