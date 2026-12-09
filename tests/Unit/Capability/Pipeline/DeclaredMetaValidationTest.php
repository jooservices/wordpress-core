<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Capability\Schema\Violation;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeySchemas;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A declared meta key's value is judged by the same validation stage every capability
 * uses, so a module's shape is enforced where every other shape already is: before the
 * handler runs, with a pointer the caller can act on.
 */
final class DeclaredMetaValidationTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../Schema/fixtures';

    public function testAC2AValueThatDoesNotMatchTheDeclaredSchemaIsRefusedWithItsPath(): void
    {
        $response = $this->validate(['object_type' => 'post', 'key' => 'joos_priority', 'value' => 9]);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame(
            ['/value'],
            array_map(static fn (FieldError $error): string => $error->path(), $response->fieldErrors),
        );
    }

    public function testAC2AValueThatMatchesTheDeclaredSchemaPassesTheStage(): void
    {
        self::assertNull($this->validate(['object_type' => 'post', 'key' => 'joos_priority', 'value' => 3]));
    }

    public function testAKeyHoldingAUriCharacterIsJudgedLikeAnyOther(): void
    {
        // WordPress takes any string as a meta key. Compiling the declared schema under
        // a name built from it would turn a "#" into a fragment, and a root schema id
        // with a fragment is refused by the library: the write would answer with a
        // fault instead of being judged. Both keys answer the same here.
        $conforming = ['object_type' => 'post', 'key' => 'invoice#total', 'value' => 3];
        $refused = ['object_type' => 'post', 'key' => 'invoice#total', 'value' => 9];

        self::assertNull($this->validate($conforming, 'invoice#total'));

        $response = $this->validate($refused, 'invoice#total');

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame(
            ['/value'],
            array_map(static fn (FieldError $error): string => $error->path(), $response->fieldErrors),
        );
    }

    public function testAFailureInsideTheValueKeepsThePointerBelowValue(): void
    {
        $response = $this->validate(
            ['object_type' => 'post', 'key' => 'joos_address', 'value' => ['street' => 5]],
            'joos_address',
            (object) [
                'type' => 'object',
                'properties' => (object) ['street' => (object) ['type' => 'string']],
            ],
        );

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame(
            ['/value/street'],
            array_map(static fn (FieldError $error): string => $error->path(), $response->fieldErrors),
        );
    }

    public function testASchemaThatNamesASubschemaOfItsOwnStillJudgesTheValue(): void
    {
        // A declared document may name its parts with an absolute id of its own. Nothing
        // compiles such a document before the write, so the id is registered once and
        // the conforming value passes; compiling it twice would be a duplicate id and a
        // fault for a value that is perfectly good.
        $schema = (object) [
            'type' => 'object',
            'properties' => (object) [
                'x' => (object) ['$id' => 'https://example.test/field', 'type' => 'integer'],
            ],
        ];

        self::assertNull($this->validate(
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => ['x' => 1]],
            'joos_priority',
            $schema,
        ));
    }

    public function testASchemaTheLibraryCannotUseAnswersThatItCannot(): void
    {
        // "type": 7 is an object, so it is a declaration the manifest accepts, and the
        // library refuses the keyword only when it first judges a value. The caller's
        // value was never judged, so this is not a field refusal: the site has a
        // declaration to correct, and the answer names that.
        $response = $this->validate(
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => 3],
            'joos_priority',
            (object) ['type' => 7],
        );

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.meta.schema_unusable', $response->problemCode);
        self::assertSame([], $response->fieldErrors);
    }

    public function testAKeywordTheLibraryRefusesInsideASubschemaAnswersTheSameWay(): void
    {
        // The library parses a subschema only when the value reaches it, so a document
        // whose top level is fine still cannot judge this value.
        $response = $this->validate(
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => ['x' => 1]],
            'joos_priority',
            (object) ['type' => 'object', 'properties' => (object) ['x' => (object) ['type' => 7]]],
        );

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.meta.schema_unusable', $response->problemCode);
    }

    public function testADeclarationWhoseReferenceCannotBeResolvedAnswersTheSameWay(): void
    {
        // A reference the loader cannot resolve is the same kind of fault: the document
        // is there but cannot judge, and the caller is told so rather than given a 500
        // with nothing in it.
        $response = $this->validate(
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => 3],
            'joos_priority',
            (object) ['$ref' => 'nothing/here.json'],
        );

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.meta.schema_unusable', $response->problemCode);
    }

    public function testAKeyNobodyDeclaredIsWrittenWithoutAValueSchema(): void
    {
        // Core does not invent a shape for a key whose owner declared none: meta.set is
        // then exactly what it was before declarations existed.
        self::assertNull($this->validate(['object_type' => 'post', 'key' => 'undeclared', 'value' => 'anything']));
    }

    public function testTheSameKeyOnAnotherObjectTypeIsNotJudgedByThisSchema(): void
    {
        self::assertNull($this->validate(['object_type' => 'term', 'key' => 'joos_priority', 'value' => 'text']));
    }

    public function testACapabilityThatIsNotMetaSetIsUntouched(): void
    {
        $validation = new SchemaValidation($this->loader(), new SchemaValidator($this->loader()), $this->declared());
        $context = new PipelineContext(
            $this->contract('profile.lookup@v1'),
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => 9],
            'request-1',
        );

        self::assertNull($validation->process($context));
    }

    public function testAHostWithNoDeclarationsAtAllValidatesTheEnvelopeAlone(): void
    {
        // The registry is optional: a Core built without it is meta.set as it was before
        // declarations existed, not a capability that refuses everything.
        $validation = new SchemaValidation($this->loader(), new SchemaValidator($this->loader()));
        $context = new PipelineContext(
            $this->contract('meta.set@v1'),
            ['object_type' => 'post', 'key' => 'joos_priority', 'value' => 9],
            'request-1',
        );

        self::assertNull($validation->process($context));
    }

    public function testAnInputThatIsNotAnObjectIsLeftToTheCapabilitySchema(): void
    {
        // The envelope schema is what refuses this; the declared value schema has no
        // object to find a key in, and inventing one would refuse for the wrong reason.
        self::assertNull($this->validateRaw('not an object'));
    }

    public function testAnInputWithNoObjectTypeOrKeyIsLeftToTheCapabilitySchema(): void
    {
        self::assertNull($this->validateRaw(['value' => 9]));
        self::assertNull($this->validateRaw(['object_type' => 'post', 'value' => 9]));
        self::assertNull($this->validateRaw(['object_type' => 7, 'key' => 'joos_priority', 'value' => 9]));
    }

    public function testAWriteWithNoValueAtAllIsJudgedAsTheAbsenceItIs(): void
    {
        // The envelope of this test accepts anything, so a meta.set that names a declared
        // key and sends no value reaches the declared schema with nothing: an integer
        // schema refuses null, which is the honest answer rather than a pass.
        $response = $this->validateRaw(['object_type' => 'post', 'key' => 'joos_priority']);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame(
            ['/value'],
            array_map(static fn (FieldError $error): string => $error->path(), $response->fieldErrors),
        );
    }

    public function testAnEnvelopeTheCapabilitySchemaRefusesIsNotAlsoJudgedByTheValueSchema(): void
    {
        // The caller fixes the envelope first: a value refusal that depends on a key the
        // capability's own schema already refused would be noise.
        $validation = new SchemaValidation($this->loader(), new SchemaValidator($this->loader()), $this->declared());
        $closed = new CapabilityContract(
            CapabilityKey::fromString('meta.set@v1'),
            new CapabilityHandlerReference('handler'),
            new SchemaReference('closed-object.json'),
            new SchemaReference('closed-object.json'),
            new PolicyRequirement('public'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );

        // The value 9 also breaks the declared schema, so if the stage judged both the
        // caller would be told twice about one field.
        $input = ['object_type' => 'post', 'key' => 'joos_priority', 'value' => 9];
        $response = $validation->process(new PipelineContext($closed, $input, 'request-1'));

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.validation_failed', $response->problemCode);
        $paths = array_map(static fn (FieldError $error): string => $error->path(), $response->fieldErrors);
        $envelopeAlone = array_map(
            static fn (Violation $violation): string => $violation->pointer,
            (new SchemaValidator($this->loader()))->validate(
                (object) $input,
                $this->loader()->load('closed-object.json'),
            ),
        );

        self::assertSame($envelopeAlone, $paths);
    }

    /**
     * One dispatch of meta.set with whatever input, against a Core that declares
     * joos_priority.
     */
    private function validateRaw(mixed $input): ?PipelineResponse
    {
        $validation = new SchemaValidation($this->loader(), new SchemaValidator($this->loader()), $this->declared());

        return $validation->process(new PipelineContext($this->contract('meta.set@v1'), $input, 'request-1'));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function validate(
        array $input,
        string $key = 'joos_priority',
        ?stdClass $schema = null,
    ): ?PipelineResponse {
        $declared = $this->declared($key, $schema);
        $validation = new SchemaValidation($this->loader(), new SchemaValidator($this->loader()), $declared);

        return $validation->process(new PipelineContext($this->contract('meta.set@v1'), $input, 'request-1'));
    }

    private function declared(string $key = 'joos_priority', ?stdClass $schema = null): MetaKeySchemas
    {
        $schemas = new MetaKeySchemas();
        $schemas->register(new MetaKeyDeclaration(
            $key,
            'post',
            true,
            $schema ?? (object) ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
        ));

        return $schemas;
    }

    private function loader(): SchemaLoader
    {
        return new SchemaLoader('https://joos.test/schemas/', self::SCHEMAS);
    }

    /**
     * A contract whose own schema accepts the envelope, so what the stage then does with
     * the declared value schema is the only thing these cases are about.
     */
    private function contract(string $key): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference('handler'),
            new SchemaReference('true.json'),
            new SchemaReference('true.json'),
            new PolicyRequirement('public'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
    }
}
