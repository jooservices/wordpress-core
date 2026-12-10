<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Capability\Schema\Violation;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Meta\MetaKeySchemas;
use stdClass;
use Throwable;

final class SchemaValidation implements ValidationStage
{
    public function __construct(
        private readonly SchemaLoader $schemas,
        private readonly SchemaValidator $validator,
        private readonly ?MetaKeySchemas $metaKeys = null,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $schema = $this->schemas->load($context->capability->inputSchema->fileName);
        $violations = $this->validator->validate($this->payload($context), $schema);

        // A declared meta value schema only further constrains an input that already
        // satisfied the capability's own schema, so the caller fixes the envelope first
        // and is never shown a value refusal that depends on a key the schema refused.
        if ($violations === []) {
            try {
                $violations = $this->declaredValueViolations($context);
            } catch (Throwable) {
                // The schema library cannot use the document the key's owner declared,
                // at the top level or in a subschema it only parses now. The caller's
                // value was never judged, so it is not refused as a field: the site has
                // a declaration to correct, and the answer says exactly that.
                return PipelineResponse::refusal('joos.meta.schema_unusable');
            }
        }

        if ($violations === []) {
            return null;
        }

        $fieldErrors = [];

        foreach ($violations as $violation) {
            $fieldErrors[] = new FieldError($violation->pointer, 'invalid', $violation->message);
        }

        return PipelineResponse::refusal('joos.validation_failed', $fieldErrors);
    }

    /**
     * The value violations a declared meta key contributes for a meta.set, judged by the
     * same validator against the schema the key's owner declared. The pointer is rewritten
     * so a failure inside the value lands under "/value", the field the caller named.
     *
     * @return list<Violation>
     */
    private function declaredValueViolations(PipelineContext $context): array
    {
        if ($this->metaKeys === null || $context->capability->key->name !== 'meta.set') {
            return [];
        }

        $input = $this->payload($context);

        if (!is_array($input)) {
            return [];
        }

        $objectType = $input['object_type'] ?? null;
        $key = $input['key'] ?? null;

        if (!is_string($objectType) || !is_string($key)) {
            return [];
        }

        $declared = $this->metaKeys->schemaFor($objectType, $key);

        if ($declared === null) {
            return [];
        }

        $value = array_key_exists('value', $input) ? $input['value'] : null;
        $schema = $this->schemas->compileInline($declared, self::declaredMetaUri($objectType, $key));

        return array_values(array_map(
            static fn (Violation $violation): Violation => new Violation(
                $violation->pointer === '' ? '/value' : '/value' . $violation->pointer,
                $violation->message,
            ),
            $this->validator->validate($value, $schema),
        ));
    }

    /**
     * The name the declared schema is compiled under. Both segments are encoded,
     * because a meta key is any string WordPress accepts: a "#" in it would otherwise
     * become a URI fragment, and a root schema id with a fragment is refused by the
     * schema library, so a conforming write would answer with a fault.
     */
    private static function declaredMetaUri(string $objectType, string $key): string
    {
        return 'declared-meta/' . rawurlencode($objectType) . '/' . rawurlencode($key) . '.json';
    }

    /**
     * The input the capability's own schema judges.
     *
     * A list declares no cursor and no page size, because the paging layer owns both
     * and reads them after this stage. Judging them here would refuse every page but
     * the first. What remains is an object even when nothing remains: an empty PHP
     * array encodes as a JSON array, and the schema asks for an object.
     */
    private function payload(PipelineContext $context): mixed
    {
        $input = $context->input;

        if (!is_array($input)) {
            return $input;
        }

        if ($context->capability->pagination !== null) {
            // The paging members belong to the transport and not to the capability:
            // the paging stage reads them and no input schema declares them.
            unset($input['cursor'], $input['pageSize']);
        }

        // A transport that carried no member at all hands over an empty array, and PHP
        // cannot tell that from an empty list. Every input schema describes an object,
        // so an empty input is an empty object — otherwise a capability that takes
        // nothing, or a paginated read called with no query at all, would be refused
        // for sending an array.
        return $input === [] ? new stdClass() : $input;
    }
}
