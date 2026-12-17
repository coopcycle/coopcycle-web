<?php

namespace Tests\AppBundle\Integration\Zelty;

use AppBundle\Integration\Zelty\ZeltyOrderRejectedException;
use PHPUnit\Framework\TestCase;

class ZeltyOrderRejectedExceptionTest extends TestCase
{
    /**
     * The real body behind the rejections seen in production: Zelty cannot
     * resolve the delivery fee line, drops it, and its recomputed total then
     * disagrees with ours — two errors, one cause.
     */
    public function testRecognisesADishItCouldNotResolve(): void
    {
        $e = new ZeltyOrderRejectedException(
            '{"errors":{"items[2]":"Cannot find dish...","total":"Does not match calculated total: 3500"},'
            . '"errno":71,"errmsg":"Erreurs de validation"}'
        );

        $this->assertTrue($e->hasUnknownDish());
        $this->assertSame('Does not match calculated total: 3500', $e->getErrors()['total']);
    }

    public function testAMismatchedTotalOnItsOwnIsNotADishProblem(): void
    {
        $e = new ZeltyOrderRejectedException(
            '{"errors":{"total":"Does not match calculated total: 3500"},"errno":71}'
        );

        $this->assertFalse($e->hasUnknownDish());
    }

    public function testAComplaintAboutSomethingOtherThanAnItemIsNotADishProblem(): void
    {
        $e = new ZeltyOrderRejectedException('{"errors":{"customer":"Cannot find dish..."},"errno":71}');

        $this->assertFalse($e->hasUnknownDish());
    }

    public function testKeepsTheMessageItHadAsAPlainRuntimeException(): void
    {
        $body = '{"errors":{"items[0]":"Cannot find dish..."},"errno":71}';

        $this->assertSame(
            sprintf('Zelty order push failed: %s', $body),
            (new ZeltyOrderRejectedException($body))->getMessage()
        );
    }

    /**
     * A gateway error, an HTML error page — anything that is not the validation
     * body. It must not look like a missing dish, or the push would recreate
     * the fee dish for an unrelated failure.
     */
    public function testSurvivesABodyThatIsNotTheValidationShape(): void
    {
        foreach (['', 'Bad Gateway', '{"errno":500}', '{"errors":"nope"}', 'null'] as $body) {
            $e = new ZeltyOrderRejectedException($body);

            $this->assertSame([], $e->getErrors(), sprintf('body: %s', $body));
            $this->assertFalse($e->hasUnknownDish(), sprintf('body: %s', $body));
            $this->assertSame($body, $e->getBody());
        }
    }
}
