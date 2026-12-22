<?php

namespace AppBundle\Service;

use AppBundle\Entity\GiftCard\GiftCard;
use AppBundle\Service\GiftCard\GiftCardCodeGenerator;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\BusinessAccount;
use AppBundle\Entity\Invitation;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Loyalty\LoyaltyPointsEntry;
use AppBundle\Entity\Referral\Referral;
use AppBundle\Entity\Referral\ReferralLevel;
use AppBundle\Entity\Restaurant\Pledge;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Entity\Task;
use AppBundle\LoopEat\Context as LoopeatContext;
use AppBundle\LoopEat\ContextInitializer as LoopeatContextInitializer;
use AppBundle\Transporter\RejectedFile;
use AppBundle\Twig\LocalBusinessRuntime;
use AppBundle\Twig\OrderRuntime;
use Hashids\Hashids;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use NotFloran\MjmlBundle\Renderer\RendererInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Order\Model\OrderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment as TwigEnvironment;
use Webmozart\Assert\Assert;

class EmailManager
{
    private $mailer;
    private $templating;
    private $mjml;
    private $translator;
    private $settingsManager;
    private $transactionalAddress;

    public function __construct(
        MailerInterface $mailer,
        TwigEnvironment $templating,
        RendererInterface $mjml,
        TranslatorInterface $translator,
        SettingsManager $settingsManager,
        private LoopeatContextInitializer $loopeatContextInitializer,
        private LoopeatContext $loopeatContext,
        private LoggerInterface $logger,
        $transactionalAddress,
        private EmailTemplateManager $emailTemplateManager,
        private UrlGeneratorInterface $urlGenerator,
        private Hashids $hashids16,
        private RequestStack $requestStack,
        private Hashids $hashids8,
        private OrderRuntime $orderRuntime,
        private LocalBusinessRuntime $localBusinessRuntime)
    {
        $this->mailer = $mailer;
        $this->templating = $templating;
        $this->mjml = $mjml;
        $this->translator = $translator;
        $this->settingsManager = $settingsManager;
        $this->transactionalAddress = $transactionalAddress;
    }

    private function getFrom(): Address
    {
        return Address::create(
            sprintf('%s <%s>', $this->settingsManager->get('brand_name'), $this->transactionalAddress)
        );
    }

    /**
     * The administrator email is an optional setting, so an instance that has
     * never saved the settings form has none. Omit the Reply-To header in that
     * case -- replies then go to the From address -- rather than building an
     * Address from an empty string, which throws RfcComplianceException and
     * takes down every page that sends a transactional email.
     */
    private function getReplyTo(): ?Address
    {
        $administratorEmail = $this->settingsManager->get('administrator_email');

        if (empty($administratorEmail)) {

            return null;
        }

        return Address::create(
            sprintf('%s <%s>', $this->settingsManager->get('brand_name'), $administratorEmail)
        );
    }

    public function createHtmlMessage($subject = null, $body = null): Email
    {
        $message = (new Email())
            ->subject($subject)
            ->sender($this->getFrom())
            ->from($this->getFrom());

        if ($body) {
            // Custom templates saved via the editor use /img/logo.png; restore cid: for email clients.
            $body = str_replace('/img/logo.png', 'cid:logo', $body);
            $message = $message->html($body);
        }

        $message->embedFromPath(__DIR__ . '/../../web/img/logo.png', 'logo', 'image/png');

        return $message;
    }

    public function createHtmlMessageWithReplyTo($subject = null, $body = null): Email
    {
        $message = $this->createHtmlMessage($subject, $body);

        // Allow replying to the administrator
        $replyTo = $this->getReplyTo();

        if (null !== $replyTo) {
            $message->replyTo($replyTo);
        }

        return $message;
    }

    public function send(Email $message)
    {
        $addresses = [];
        foreach ($message->getTo() as $address) {
            if (1 === preg_match('/demo\.coopcycle\.org$/', $address->getAddress())) {
                continue;
            }
            $addresses[] = $address;
        }

        if (count($addresses) === 0) {
            return;
        }

        $message->to(...$addresses);

        try {
            $this->mailer->send($message);
        } catch(\Exception $e) {
            $this->logger->error(sprintf("Failed to send email: %s", $e->getMessage()));
        }
    }

    /**
     * @param Address|string ...$to
     */
    public function sendTo(Email $message, ...$to)
    {
        $this->send($message->to(...$to));
    }

    private function currentLocale(): string
    {
        return $this->requestStack->getCurrentRequest()?->getLocale() ?? 'en';
    }

    /**
     * Renders a custom MJML template stored in S3, substituting variables.
     * Uses the current request locale with fallback to English.
     * Returns null if no custom template is configured for this type in any fallback locale.
     */
    /**
     * Renders a Twig MJML template, resolves slot markers, then compiles to HTML.
     *
     * @param array<string,string> $slots Map of slot name → pre-rendered MJML snippet
     */
    private function renderTwigMjml(string $template, array $context, array $slots = []): string
    {
        $mjml = $this->templating->render($template, $context);
        if (!empty($slots)) {
            $mjml = $this->emailTemplateManager->resolveSlots($mjml, $slots);
        }
        return $this->mjml->render($mjml);
    }

    /**
     * @param array<string,string> $slots Map of slot name → pre-rendered MJML snippet
     */
    private function renderCustom(string $type, array $variables, array $slots = []): ?string
    {
        $mjml = $this->emailTemplateManager->renderCustomTemplate(
            $type,
            array_merge(['brand_name' => $this->settingsManager->get('brand_name')], $variables),
            $this->currentLocale()
        );

        if ($mjml === null) {
            return null;
        }

        if (!empty($slots)) {
            $mjml = $this->emailTemplateManager->resolveSlots($mjml, $slots);
        }

        return $this->mjml->render($mjml);
    }

    private function orderUrl(OrderInterface $order): string
    {
        return $this->urlGenerator->generate(
            'order_confirm',
            ['hashid' => $this->hashids16->encode($order->getId())],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
    }

    public function createOrderCreatedMessageForCustomer(OrderInterface $order)
    {
        $subject = $this->translator->trans('order.created.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $orderItemsSlot = ['order_items' => $this->templating->render('emails/order/_partials/items.mjml.twig', ['order' => $order])];

        $body = $this->renderCustom('order_created', [
            'order_number' => $order->getNumber(),
            'order_url'    => $this->orderUrl($order),
        ], $orderItemsSlot) ?? $this->renderTwigMjml('emails/order/created.mjml.twig', ['order' => $order], $orderItemsSlot);

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createOrderCreatedMessageForOwner(OrderInterface $order, LocalBusiness $restaurant)
    {
        $subject = $this->translator->trans(
            'owner.order.created.subject',
            ['{{order_number}}' => $order->getNumber()],
            'emails');
        $body = $this->renderTwigMjml('emails/order/created_for_owner.mjml.twig', [
            'order'      => $order,
            'restaurant' => $restaurant,
        ], [
            'order_items' => $this->templating->render('emails/order/_partials/items.mjml.twig', ['order' => $order]),
        ]);

        return $this->createHtmlMessage($subject, $body);
    }

    public function createOrderCreatedMessageForAdmin(OrderInterface $order)
    {
        $subject = $this->translator->trans('admin.order.created.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/order/created_for_admin.mjml.twig', [
            'order' => $order,
        ]));

        return $this->createHtmlMessage($subject, $body);
    }

    public function createOrderPaymentMessage(OrderInterface $order)
    {
        $subject = $this->translator->trans('order.payment.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $orderItemsSlot = ['order_items' => $this->templating->render('emails/order/_partials/items.mjml.twig', ['order' => $order])];

        $body = $this->renderCustom('order_payment', [
            'order_number' => $order->getNumber(),
            'order_url'    => $this->orderUrl($order),
        ], $orderItemsSlot) ?? $this->renderTwigMjml('emails/order/payment.mjml.twig', ['order' => $order, 'order_url' => $this->orderUrl($order)], $orderItemsSlot);

        return $this->createHtmlMessage($subject, $body);
    }

    public function createOrderCancelledMessage(OrderInterface $order)
    {
        $subject = $this->translator->trans('order.cancelled.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $body = $this->renderCustom('order_cancelled', [
            'order_number' => $order->getNumber(),
        ]) ?? $this->mjml->render($this->templating->render('emails/order/cancelled.mjml.twig', [
            'order' => $order,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createOrderAcceptedMessage(OrderInterface $order)
    {
        if ($order->isLoopeat()) {
            $this->loopeatContextInitializer->initialize($order, $this->loopeatContext);
        }

        $subject = $this->translator->trans('order.accepted.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $theme = $this->emailTemplateManager->getThemeColors();

        if ($order->hasVendor()) {
            $loopeatSlot = $order->isLoopeat()
                ? $this->templating->render('emails/order/_partials/loopeat_info.mjml.twig', ['order' => $order])
                : '';

            $fulfillmentMethod = $order->getFulfillmentMethod();
            $baseVariables = [
                'order_number'          => $order->getNumber(),
                'shipping_time_range'   => $this->orderRuntime->timeRangeForHumans($order->getShippingTimeRange()),
                'order_url'             => $this->orderUrl($order),
                'primary_color'         => $theme['primary'],
                'primary_content_color' => $theme['primary-content'],
            ];

            if ($fulfillmentMethod === 'collection') {
                $phoneNumber = $this->localBusinessRuntime->resolvePhoneNumber($order);
                $variables = $baseVariables + [
                    'vendor_name'  => $order->getVendor()->getName(),
                    'phone_number' => $phoneNumber
                        ? PhoneNumberUtil::getInstance()->format($phoneNumber, PhoneNumberFormat::NATIONAL)
                        : 'N/A',
                ];
                $customType   = 'order_accepted_foodtech_collection';
                $twigTemplate = 'emails/order/accepted_foodtech_collection.mjml.twig';
            } else {
                $variables    = $baseVariables;
                $customType   = 'order_accepted_foodtech_delivery';
                $twigTemplate = 'emails/order/accepted_foodtech_delivery.mjml.twig';
            }

            $body = $this->renderCustom($customType, $variables, ['loopeat_info' => $loopeatSlot])
                ?? $this->renderTwigMjml($twigTemplate, $variables, ['loopeat_info' => $loopeatSlot]);
        } else {
            $publicUrl = $this->urlGenerator->generate('public_order', [
                'hashid' => $this->hashids8->encode($order->getId()),
            ], UrlGeneratorInterface::ABSOLUTE_URL);

            $variables = [
                'order_number'    => $order->getNumber(),
                'public_url_text' => $this->translator->trans('order.public_url', [
                    '{{order_public_url}}' => $publicUrl,
                ], 'emails'),
            ];

            $body = $this->renderCustom('order_accepted_lastmile', $variables)
                ?? $this->renderTwigMjml('emails/order/accepted_lastmile.mjml.twig', $variables);
        }

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createTaskCompletedMessage(Task $task)
    {
        $key = sprintf('task.%s.%s.subject', strtolower($task->getType()), $task->isDone() ? 'done' : 'failed');

        $subject = $this->translator->trans($key, ['{{delivery_id}}' => $task->getDelivery()->getId()], 'emails');

        $trackingUrl = $this->urlGenerator->generate(
            'dashboard_delivery',
            ['id' => $task->getDelivery()->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $taskType = strtolower($task->getType());
        $outcome  = $task->isDone() ? 'completed' : 'failed';
        $customType   = "task_{$taskType}_{$outcome}";
        $twigTemplate = "emails/task/{$taskType}_{$outcome}.mjml.twig";

        $body = $this->renderCustom($customType, [
            'delivery_id'  => $task->getDelivery()->getId(),
            'tracking_url' => $trackingUrl,
        ]) ?? $this->mjml->render($this->templating->render($twigTemplate, [
            'task'         => $task,
            'tracking_url' => $trackingUrl,
        ]));

        return $this->createHtmlMessage($subject, $body);
    }

    public function createOrderDelayedMessage(OrderInterface $order, $delay = 10)
    {
        $subject = $this->translator->trans('order.delayed.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $body = $this->renderCustom('order_delayed', [
            'order_number' => $order->getNumber(),
            'delay'        => $delay,
        ]) ?? $this->mjml->render($this->templating->render('emails/order/delayed.mjml.twig', [
            'order' => $order,
            'delay' => $delay
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createUserPledgeConfirmationMessage(Pledge $pledge)
    {
        $subject = $this->translator->trans('user.pledge.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/pledge/user_pledge.mjml.twig', [
            'pledge' => $pledge
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createAdminPledgeConfirmationMessage(Pledge $pledge)
    {
        $subject = $this->translator->trans('admin.pledge.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/pledge/admin_pledge.mjml.twig', [
            'pledge' => $pledge
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    /**
     * @param array<array-key,RejectedFile> $files Attached as they were received
     */
    public function createImportFailedMessage(string $source, array $files): Email
    {
        $subject = $this->translator->trans('admin.import_failed.subject', ['%source%' => $source], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/import_failed.mjml.twig', [
            'source' => $source,
            'files' => $files,
        ]));

        $message = $this->createHtmlMessage($subject, $body);
        foreach ($files as $file) {
            [$name, $contentType] = $this->rejectedFileAttachment($file);
            $message->attach($file->content, $name, $contentType);
        }

        return $message;
    }

    /**
     * The name and type to attach a rejected file with, so it opens in the right app.
     * The name is the importer's key, which doesn't have to end with the file's extension.
     *
     * @return array{0:string,1:string}
     */
    private function rejectedFileAttachment(RejectedFile $file): array
    {
        $name = basename($file->name);
        $contentType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($file->content) ?: 'application/octet-stream';

        // EDIFACT, CSV: as received
        if (str_starts_with($contentType, 'text/')) {
            return [$name, 'text/plain'];
        }

        $extension = MimeTypes::getDefault()->getExtensions($contentType)[0] ?? null;
        if (is_null($extension) || str_ends_with(strtolower($name), sprintf('.%s', $extension))) {
            return [$name, $contentType];
        }

        return [sprintf('%s.%s', $name, $extension), $contentType];
    }

    public function createInvitationMessage(Invitation $invitation)
    {
        $subject = $this->translator->trans('admin.send_invitation.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/admin_send_invitation.mjml.twig', [
            'invitation' => $invitation,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createBusinessAccountInvitationMessage(Invitation $invitation, BusinessAccount $account)
    {
        $subject = $this->translator->trans('admin.send_invitation.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/business_account_send_invitation.mjml.twig', [
            'user' => $invitation->getUser(),
            'invitation' => $invitation,
            'account' => $account,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    /**
     * The card itself, for whoever it was bought for.
     *
     * Deliberately a separate message from the buyer's receipt: these go to
     * two different people, and putting the amount paid in front of the
     * recipient would rather spoil the gift.
     */
    public function createGiftCardMessage(GiftCard $giftCard)
    {
        $subject = $this->translator->trans('gift_card.subject', [
            '%brand_name%' => $this->settingsManager->get('brand_name'),
        ], 'emails');

        $body = $this->mjml->render($this->templating->render('emails/gift_card/gift_card.mjml.twig', [
            'gift_card' => $giftCard,
            'code' => GiftCardCodeGenerator::format($giftCard->getCode()),
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    /**
     * The buyer's receipt.
     *
     * Not a VAT invoice, and it has to say so: selling a multi-purpose
     * voucher is outside the scope of VAT until the voucher is spent. The
     * wording is a per-instance setting, because what has to be said depends
     * on where the co-op operates.
     */
    public function createGiftCardReceiptMessage(GiftCard $giftCard, ?string $legalMention = null)
    {
        $subject = $this->translator->trans('gift_card.receipt.subject', [], 'emails');

        $body = $this->mjml->render($this->templating->render('emails/gift_card/receipt.mjml.twig', [
            'gift_card' => $giftCard,
            'code' => GiftCardCodeGenerator::format($giftCard->getCode()),
            'legal_mention' => $legalMention,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    /**
     * Sent as soon as a customer spends their points on a reward.
     *
     * The coupon code used to live only in the flash message on
     * /profile/loyalty, which is gone as soon as the page is navigated away
     * from -- the customer had no way back to a code they had already paid
     * points for.
     */
    public function createLoyaltyRewardRedeemedMessage(LoyaltyPointsEntry $entry)
    {
        $reward = $entry->getReward();
        $coupon = $entry->getCoupon();

        Assert::notNull($reward);
        Assert::notNull($coupon);

        $subject = $this->translator->trans('loyalty.reward_redeemed.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/loyalty/reward_redeemed.mjml.twig', [
            'reward' => $reward,
            'coupon_code' => $coupon->getCode(),
            'expires_at' => $coupon->getExpiresAt(),
            // getFullName() is an empty string for a customer who never filled
            // in their name, which would render "Hello ,".
            'customer_name' => $entry->getCustomer()->getFullName() ?: null,
            'locale' => $this->currentLocale(),
            // 'homepage' is /{_locale}/, and the generator has no request to
            // take _locale from when this is rendered outside one, so pass it.
            'order_url' => $this->urlGenerator->generate(
                'homepage',
                ['_locale' => $this->currentLocale()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createReferralWelcomeMessage(Referral $referral)
    {
        $subject = $this->translator->trans('referral.welcome.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/referral/welcome.mjml.twig', [
            'coupon_code' => $referral->getReferredWelcomeCoupon()?->getCode(),
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createReferralCompletedMessageForReferrer(Referral $referral)
    {
        $subject = $this->translator->trans('referral.reward_earned.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/referral/reward_earned.mjml.twig', [
            'coupon_code' => $referral->getReferrerRewardCoupon()?->getCode(),
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createReferralLevelUpMessage(Customer $referrer, ReferralLevel $newLevel)
    {
        $levelName = $this->translator->trans(sprintf('referral.level.%s', $newLevel->getName()), [], 'emails');

        $subject = $this->translator->trans('referral.level_up.subject', [], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/referral/level_up.mjml.twig', [
            'level_name' => $levelName,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createReferralInvitationMessage(Customer $referrer, string $referralLink)
    {
        $subject = $this->translator->trans('referral.invitation.subject', [
            '{{referrer_name}}' => $referrer->getFullName(),
        ], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/referral/invitation.mjml.twig', [
            'referrer_name' => $referrer->getFullName(),
            'referral_link' => $referralLink,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    private function createExpiringAuthorizationReminderMessage(OrderInterface $order, $isAdmin = false)
    {
        $subject = $this->translator->trans('order.expiring_authorization.subject', ['{{order_number}}' => $order->getNumber()], 'emails');
        $body = $this->mjml->render($this->templating->render('emails/order/expiring_authorization.mjml.twig', [
            'order' => $order,
            'is_admin' => $isAdmin,
        ]));

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

    public function createExpiringAuthorizationReminderMessageForAdmin(OrderInterface $order)
    {
        return $this->createExpiringAuthorizationReminderMessage($order, true);
    }

    public function createExpiringAuthorizationReminderMessageForOwner(OrderInterface $order)
    {
        return $this->createExpiringAuthorizationReminderMessage($order, false);
    }

    public function createOrderReceiptMessage(OrderInterface $order)
    {
        $subject = $this->translator->trans('order.receipt.subject', ['{{order_number}}' => $order->getNumber()], 'emails');

        $orderItemsSlot = ['order_items' => $this->templating->render('emails/order/_partials/items.mjml.twig', ['order' => $order])];

        $body = $this->renderCustom('order_receipt', [
            'order_number' => $order->getNumber(),
        ], $orderItemsSlot) ?? $this->renderTwigMjml('emails/order/receipt.mjml.twig', ['order' => $order], $orderItemsSlot);

        return $this->createHtmlMessageWithReplyTo($subject, $body);
    }

}
