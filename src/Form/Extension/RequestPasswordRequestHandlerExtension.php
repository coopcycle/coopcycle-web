<?php

namespace AppBundle\Form\Extension;

use Nucleos\UserBundle\Form\Type\RequestPasswordFormType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationRequestHandler;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Restores Symfony's own request handler for the password reset request form.
 *
 * Sylius replaces the form request handler application-wide with one that, in
 * its own words, "does not compare the form's method with the request's method"
 * and "always submits the form, even if there are no fields sent". For a form
 * whose name is non-empty that is harmless on a GET, because the handler bails
 * out when the name is absent from the query string. RequestPasswordFormType
 * returns '' from getBlockPrefix(), though, so the handler takes the unnamed
 * branch and submits it with the (empty) query parameters on every GET.
 *
 * nucleos/user-bundle 2 did not care: send-email was a formless endpoint that
 * read the username straight off the request. In 3, RequestResetAction builds
 * this form and renders it, so a GET of /resetting/request would otherwise
 * display a failed CSRF check and a blank-username error before the visitor has
 * typed anything.
 */
final class RequestPasswordRequestHandlerExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [RequestPasswordFormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setRequestHandler(new HttpFoundationRequestHandler());
    }
}
