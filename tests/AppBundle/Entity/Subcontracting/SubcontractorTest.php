<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontractor;
use AppBundle\Enum\SubcontractingPriceMode;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SubcontractorTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    public function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->validator = self::getContainer()->get(ValidatorInterface::class);
    }

    private function createSubcontractor(): Subcontractor
    {
        return (new Subcontractor())
            ->setName('Coop B')
            ->setBaseUrl('https://b.coopcycle.org/')
            ->setClientId('client')
            ->setClientSecret('secret');
    }

    public function testBaseUrlIsStoredWithoutTrailingSlash(): void
    {
        $subcontractor = $this->createSubcontractor();

        $this->assertSame('https://b.coopcycle.org', $subcontractor->getBaseUrl());
        $this->assertSame('b.coopcycle.org', $subcontractor->getHost());
    }

    public function testEventSecretIsGeneratedOnCreation(): void
    {
        $subcontractor = $this->createSubcontractor();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $subcontractor->getEventSecret());
        $this->assertNotSame($subcontractor->getEventSecret(), $this->createSubcontractor()->getEventSecret());
    }

    public function testShareModeRequiresAShare(): void
    {
        $subcontractor = $this->createSubcontractor()
            ->setPriceMode(SubcontractingPriceMode::SHARE);

        $violations = $this->validator->validate($subcontractor);

        $this->assertCount(1, $violations);
        $this->assertSame('sharePercent', $violations->get(0)->getPropertyPath());
        $this->assertSame('subcontracting.share_percent.required', $violations->get(0)->getMessageTemplate());
    }

    public function testSubcontractorPricingModeNeedsNoShare(): void
    {
        $subcontractor = $this->createSubcontractor()
            ->setPriceMode(SubcontractingPriceMode::SUBCONTRACTOR_PRICING);

        $this->assertCount(0, $this->validator->validate($subcontractor));
    }

    public function testShareMustBeBetweenOneAndAHundred(): void
    {
        $subcontractor = $this->createSubcontractor()
            ->setPriceMode(SubcontractingPriceMode::SHARE)
            ->setSharePercent(120);

        $violations = $this->validator->validate($subcontractor);

        $this->assertCount(1, $violations);
        $this->assertSame('sharePercent', $violations->get(0)->getPropertyPath());
    }
}
