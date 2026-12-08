<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Etag;

use JOOservices\Core\Capability\Etag\Etag;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class EtagTest extends TestCase
{
    public function testTheSameStateGivesTheSameStrongEtagInASecondPhpProcess(): void
    {
        // A timestamp, an object id or a random value would agree in one process and
        // disagree in the next, so the only honest proof runs the derivation again in
        // a fresh PHP process and checks the two agree.
        $state = ['key' => 'blogname', 'value' => 'Ada', 'nested' => ['order' => 'does not matter']];

        self::assertSame($this->computeInSubprocess($state), Etag::fromState($state));
    }

    public function testTheEtagIsAQuotedHashOfTheState(): void
    {
        self::assertSame(
            '"' . hash('sha256', '{"key":"blogname","value":"Ada"}') . '"',
            Etag::fromState(['key' => 'blogname', 'value' => 'Ada']),
        );
    }

    public function testMemberOrderDoesNotChangeTheEtag(): void
    {
        self::assertSame(
            Etag::fromState(['a' => 1, 'b' => 2]),
            Etag::fromState(['b' => 2, 'a' => 1]),
        );
    }

    public function testAListKeepsItsOrderAndAnAssociativeArrayDoesNot(): void
    {
        self::assertSame(
            Etag::fromState(['a', 'b']),
            Etag::fromState(['a', 'b']),
        );

        self::assertNotSame(
            Etag::fromState(['a', 'b']),
            Etag::fromState(['b', 'a']),
        );
    }

    public function testAPlainObjectIsOrderedLikeAnAssociativeArray(): void
    {
        $first = new stdClass();
        $first->a = 1;
        $first->b = 2;

        $second = new stdClass();
        $second->b = 2;
        $second->a = 1;

        self::assertSame(Etag::fromState($first), Etag::fromState($second));
        self::assertSame(Etag::fromState($first), Etag::fromState(['a' => 1, 'b' => 2]));
    }

    public function testAScalarStateStillHashesAndNestingIsHonoured(): void
    {
        self::assertSame(Etag::fromState('Ada'), Etag::fromState('Ada'));
        self::assertNotSame(Etag::fromState('Ada'), Etag::fromState(['value' => 'Ada']));
        self::assertNotSame(Etag::fromState(1), Etag::fromState(true));
    }

    /**
     * The ETag a fresh process derives from the same state, so a test can prove the
     * value does not depend on anything this process holds.
     */
    private function computeInSubprocess(mixed $state): string
    {
        $autoload = dirname(__DIR__, 4) . '/vendor/autoload.php';
        $code = 'require ' . var_export($autoload, true) . ';'
            . ' echo \JOOservices\Core\Capability\Etag\Etag::fromState('
            . 'json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR));';
        $process = proc_open(
            [PHP_BINARY, '-r', $code, (string) json_encode($state, JSON_THROW_ON_ERROR)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start a second PHP process.');
        }

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        if ($status !== 0) {
            throw new RuntimeException($output);
        }

        return trim($output);
    }
}
