<?php

declare(strict_types=1);

namespace Tests\AppBundle\Form\Subcontracting;

use AppBundle\Form\Subcontracting\PostalCodesType;
use Symfony\Component\Form\Test\TypeTestCase;

class PostalCodesTypeTest extends TypeTestCase
{
    public function testSubmitTrimsAndRemovesDuplicatesAndBlanks(): void
    {
        $form = $this->factory->create(PostalCodesType::class);
        $form->submit('33000, 33100 ,33000,, ');

        $this->assertTrue($form->isSynchronized());
        $this->assertSame(['33000', '33100'], $form->getData());
    }

    public function testSubmitEmptyStringGivesEmptyList(): void
    {
        $form = $this->factory->create(PostalCodesType::class);
        $form->submit('');

        $this->assertSame([], $form->getData());
    }

    public function testViewJoinsWithCommas(): void
    {
        $form = $this->factory->create(PostalCodesType::class, ['75001', '75002']);

        $this->assertSame('75001, 75002', $form->createView()->vars['value']);
    }
}
