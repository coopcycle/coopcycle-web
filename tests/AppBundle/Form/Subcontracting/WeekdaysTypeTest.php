<?php

declare(strict_types=1);

namespace Tests\AppBundle\Form\Subcontracting;

use AppBundle\Form\Subcontracting\WeekdaysType;
use Symfony\Component\Form\Test\TypeTestCase;

class WeekdaysTypeTest extends TypeTestCase
{
    private string $defaultLocale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultLocale = \Locale::getDefault();
    }

    protected function tearDown(): void
    {
        \Locale::setDefault($this->defaultLocale);

        parent::tearDown();
    }

    public function testChoicesAreIsoWeekdaysLabelledInTheCurrentLocale(): void
    {
        \Locale::setDefault('fr');

        $form = $this->factory->create(WeekdaysType::class);

        $choices = array_map(
            fn ($choice) => [$choice->label, $choice->value],
            $form->createView()->vars['choices']
        );

        $this->assertSame([
            ['Lundi', '1'],
            ['Mardi', '2'],
            ['Mercredi', '3'],
            ['Jeudi', '4'],
            ['Vendredi', '5'],
            ['Samedi', '6'],
            ['Dimanche', '7'],
        ], $choices);
    }

    public function testSubmitGivesIntegers(): void
    {
        $form = $this->factory->create(WeekdaysType::class);
        $form->submit(['1', '7']);

        $this->assertSame([1, 7], $form->getData());
    }
}
