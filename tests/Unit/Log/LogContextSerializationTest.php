<?php

namespace Give\Tests\Unit\Log;

use Give\Log\Log;
use Give\Tests\TestCase;
use RuntimeException;
use stdClass;

/**
 * @since 4.21.0
 */
class LogContextSerializationTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function testSelfReferencingObjectIsMarkedInsteadOfRecursing()
    {
        $object = new stdClass();
        $object->name = 'cycle';
        $object->self = $object;

        $this->assertSame(
            ['Object Class' => 'stdClass', 'name' => 'cycle', 'self' => '[[recursion: stdClass]]'],
            $this->logContext(['a' => $object])['a']
        );
    }

    /**
     * @since 4.21.0
     */
    public function testIndirectCycleIsMarkedInsteadOfRecursing()
    {
        $a = new stdClass();
        $b = new LogContextFixture();
        $a->b = $b;
        $b->a = $a;

        $this->assertSame(
            [
                'Object Class' => 'stdClass',
                'b' => [
                    'Object Class' => LogContextFixture::class,
                    'a' => '[[recursion: stdClass]]',
                    "\0*\0visibility" => 'protected',
                ],
            ],
            $this->logContext(['a' => $a])['a']
        );
    }

    /**
     * @since 4.21.0
     */
    public function testObjectSharedBySiblingsIsWrittenOnce()
    {
        $shared = new stdClass();
        $shared->name = 'shared';

        $pair = $this->logContext(['pair' => ['first' => $shared, 'second' => $shared]])['pair'];

        $this->assertSame(['Object Class' => 'stdClass', 'name' => 'shared'], $pair['first']);
        $this->assertSame('[[repeated: stdClass]]', $pair['second']);
    }

    /**
     * Each level points to the next level eight times, so writing shared objects out every time would take 8^9
     * entries and run out of memory.
     *
     * @since 4.21.0
     */
    public function testWideSharedObjectGraphStaysSmall()
    {
        $node = new stdClass();

        for ($level = 0; $level < 9; $level++) {
            $parent = new stdClass();

            for ($child = 0; $child < 8; $child++) {
                $parent->{"child$child"} = $node;
            }

            $node = $parent;
        }

        $context = $this->logContext(['root' => $node]);

        $this->assertSame('[[repeated: stdClass]]', $context['root']['child1']);
    }

    /**
     * @since 4.21.0
     */
    public function testContextDeeperThanTheLimitIsMarked()
    {
        $value = ['end'];
        for ($i = 0; $i < 12; $i++) {
            $value = ['level' => $value];
        }

        $serialized = $this->logContext(['a' => $value])['a'];
        for ($i = 0; $i < 9; $i++) {
            $serialized = $serialized['level'];
        }

        $this->assertSame(['level' => '[[max depth: array]]'], $serialized);
    }

    /**
     * @since 4.21.0
     */
    public function testThrowableIsLoggedByItsDetails()
    {
        $exception = $this->makeException('donor@example.org');

        $logged = $this->logContext(['exception' => $exception])['exception'];
        $trace = $logged['Trace'];
        unset($logged['Trace']);

        $this->assertSame(
            [
                'Object Class' => RuntimeException::class,
                'Message' => 'Gateway timed out',
                'Code' => 42,
                'File' => __FILE__,
                'Line' => $exception->getLine(),
            ],
            $logged
        );
        $this->assertStringContainsString(__CLASS__ . '->makeException()', $trace);
        $this->assertStringNotContainsString('donor@', $trace);
    }

    /**
     * @since 4.21.0
     */
    private function makeException(string $email): RuntimeException
    {
        return new RuntimeException('Gateway timed out', 42);
    }

    /**
     * @since 4.21.0
     */
    public function testNestedArraysAndObjectsSerializeAsBefore()
    {
        $child = new stdClass();
        $child->id = 7;

        $object = new LogContextFixture();
        $object->a = $child;

        $context = $this->logContext([
            'details' => ['donation_id' => 12, 'items' => [1, 2], 'card_number' => '4242'],
            'model' => $object,
        ]);

        $this->assertSame(
            ['donation_id' => 12, 'items' => [1, 2], 'card_number' => '[[redacted]]'],
            $context['details']
        );
        $this->assertSame(
            [
                'Object Class' => LogContextFixture::class,
                'a' => ['Object Class' => 'stdClass', 'id' => 7],
                "\0*\0visibility" => 'protected',
            ],
            $context['model']
        );
    }

    /**
     * Logs an error with the given context and returns the stored context, decoded.
     *
     * @since 4.21.0
     */
    private function logContext(array $context): array
    {
        $log = (new Log())->error('Message', $context);

        return array_map(
            static function ($value) {
                return is_string($value) ? json_decode($value, true) : $value;
            },
            $log->getContext()
        );
    }
}

/**
 * @since 4.21.0
 */
class LogContextFixture
{
    public $a;

    protected $visibility = 'protected';
}
