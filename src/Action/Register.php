<?php

namespace AppBundle\Action;

use ApiPlatform\Problem\Serializer\ConstraintViolationListNormalizer;
use ApiPlatform\Validator\ValidatorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use AppBundle\Entity\User;
use AppBundle\Service\Referral\ReferralManager;
use AppBundle\Sylius\Customer\CustomerInterface;
use Nucleos\ProfileBundle\Form\Type\RegistrationFormType;
use Nucleos\ProfileBundle\Mailer\RegistrationMailer;
use AppBundle\Security\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\TokenGenerator as TokenGeneratorInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Response\JWTAuthenticationSuccessResponse;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Serializer\SerializerInterface;

class Register
{
    public $validator;
    private $userManager;
    private $jwtManager;
    private $dispatcher;
    private $formFactory;
    private $tokenGenerator;
    private $mailer;
    private $confirmationEnabled;

    public function __construct(
        UserManagerInterface $userManager,
        JWTTokenManagerInterface $jwtManager,
        EventDispatcherInterface $dispatcher,
        FormFactoryInterface $formFactory,
        TokenGeneratorInterface $tokenGenerator,
        RegistrationMailer $mailer,
        ValidatorInterface $validator,
        private ConstraintViolationListNormalizer $constraintViolationListNormalizer,
        bool $confirmationEnabled,
        private RepositoryInterface $customerRepository,
        private ReferralManager $referralManager)
    {
        $this->userManager = $userManager;
        $this->jwtManager = $jwtManager;
        $this->dispatcher = $dispatcher;
        $this->formFactory = $formFactory;
        $this->tokenGenerator = $tokenGenerator;
        $this->mailer = $mailer;
        $this->validator = $validator;
        $this->confirmationEnabled = $confirmationEnabled;
    }

    #[Route(path: '/register', name: 'api_register', methods: ['POST'])]
    public function registerAction(Request $request)
    {
        $email = $request->request->get('_email');
        $username = $request->request->get('_username');
        $password = $request->request->get('_password');
        $telephone = $request->request->get('_telephone');
        $givenName = $request->request->get('_givenName');
        $familyName = $request->request->get('_familyName');
        $fullName = $request->request->get('_fullName');
        $referralCode = $request->request->get('_referralCode');

        $data = [
            'email' => $email,
            'username' => $username,
            'plainPassword' => [
                'first' => $password,
                'second' => $password
            ],
            'givenName' => $givenName,
            'familyName' => $familyName,
            'telephone' => $telephone,
            'fullName' => $fullName,
        ];

        $user = $this->userManager->createUser();

        $form = $this->formFactory->create(RegistrationFormType::class, $user, ['usage_context' => 'api']);

        $form->submit($data);

        $user = $form->getData();

        $this->userManager->updateCustomerEmailCanonical($user);

        // A guest who previously ordered has a sylius_customer row but no user account.
        // Reuse it instead of inserting a duplicate that would violate the email unique constraint.
        $emailCanonical = $user->getCustomer()?->getEmailCanonical();
        if ($emailCanonical) {
            /** @var CustomerInterface|null $existingCustomer */
            $existingCustomer = $this->customerRepository->findOneBy(['emailCanonical' => $emailCanonical]);
            if ($existingCustomer !== null && !$existingCustomer->hasUser()) {
                $user->setCustomer($existingCustomer);
            }
        }

        try {
            $this->validator->validate($user, ['groups' => ['Registration', 'Default']]);
        } catch (ValidationException $e) {
            return new JsonResponse($this->constraintViolationListNormalizer->normalize($e->getConstraintViolationList()), 400);
        }

        $user->setEnabled($this->confirmationEnabled ? false : true);

        $this->userManager->updateUser($user);

        $this->referralManager->registerPendingReferral($user, $referralCode);

        // @see FOS\UserBundle\EventListener\EmailConfirmationListener
        if ($this->confirmationEnabled) {
            if (null === $user->getConfirmationToken()) {
                $user->setConfirmationToken($this->tokenGenerator->generateToken());
            }
            $this->mailer->sendConfirmationEmailMessage($user);
        }

        $jwt = $this->jwtManager->create($user);

        // @see Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler
        $response = new JWTAuthenticationSuccessResponse($jwt);
        $event    = new AuthenticationSuccessEvent(['token' => $jwt], $user, $response);

        $this->dispatcher->dispatch($event, Events::AUTHENTICATION_SUCCESS);
        $response->setData($event->getData());

        return $response;
    }
}
