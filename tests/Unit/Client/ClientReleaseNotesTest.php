<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Client;

use JOOservices\Core\Client\ClientReleaseNotes;
use PHPUnit\Framework\TestCase;

/**
 * The notes of a client release, read from the two generated modules.
 *
 * A consumer upgrading asks which operations it gains, which have gone, and which take
 * or answer something different. These tests hold those three answers, and the fourth:
 * that a release which changed no operation says so rather than printing nothing.
 */
final class ClientReleaseNotesTest extends TestCase
{
    public function testAC4AnOperationAddedRemovedAndChangedAreEachNamed(): void
    {
        $notes = new ClientReleaseNotes(
            self::client([
                'settings.get@v1' => ['SettingsGetV1', "{\n    key: string;\n}", '{ key: string }'],
                'role.delete@v1' => ['RoleDeleteV1', '{ slug: string }', '{ deleted: boolean }'],
            ]),
            self::client([
                'settings.get@v1' => [
                    'SettingsGetV1',
                    "{\n    key: string;\n    context?: string;\n}",
                    '{ key: string }',
                ],
                'token.issue@v1' => ['TokenIssueV1', '{ label: string }', '{ token: string }'],
            ]),
        );

        self::assertSame(['token.issue@v1'], $notes->added());
        self::assertSame(['role.delete@v1'], $notes->removed());
        self::assertSame(['settings.get@v1 (input)'], $notes->changed());

        $markdown = $notes->markdown();

        self::assertStringContainsString("### Operations added\n\n- token.issue@v1", $markdown);
        self::assertStringContainsString("### Operations removed\n\n- role.delete@v1", $markdown);
        self::assertStringContainsString("### Operations changed\n\n- settings.get@v1 (input)", $markdown);
    }

    public function testAnAnswerThatChangedIsNamedAsTheAnswer(): void
    {
        $notes = new ClientReleaseNotes(
            self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }']]),
            self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: unknown }']]),
        );

        self::assertSame(['settings.get@v1 (answer)'], $notes->changed());
    }

    public function testAnOperationWhoseInputAndAnswerBothChangedNamesBoth(): void
    {
        $notes = new ClientReleaseNotes(
            self::client(['meta.set@v1' => ['MetaSetV1', '{ key: string }', '{ value: string }']]),
            self::client(['meta.set@v1' => ['MetaSetV1', '{ key: number }', '{ value: unknown }']]),
        );

        self::assertSame(['meta.set@v1 (input and answer)'], $notes->changed());
    }

    public function testAReleaseThatChangedNoOperationSaysSo(): void
    {
        // A client regenerated from the same contract is a release of something else:
        // the transport, the readme, the packaging. Empty notes would say nothing.
        $client = self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }']]);

        self::assertSame(
            "No operation was added, removed or changed: the contract this client was generated from is the"
            . " same one.\n",
            (new ClientReleaseNotes($client, $client))->markdown(),
        );
    }

    public function testTheFirstReleaseHasNoClientToCompareWithAndEveryOperationIsNew(): void
    {
        $notes = new ClientReleaseNotes('', self::client([
            'settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }'],
        ]));

        self::assertSame(['settings.get@v1'], $notes->added());
        self::assertSame([], $notes->removed());
        self::assertSame([], $notes->changed());
    }

    public function testATypeTheModuleDoesNotDeclareIsNotTakenForAnEmptyOne(): void
    {
        // A module whose answer type is missing is a module that was written by
        // something other than the generator; it must not read as a changed answer.
        $before = self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }']]);
        $after = str_replace("export type SettingsGetV1Output = { value: string };\n", '', $before);

        self::assertSame(['settings.get@v1 (answer)'], (new ClientReleaseNotes($before, $after))->changed());
    }

    public function testATypeWrittenOverLinesBracketsAndParenthesesIsReadWhole(): void
    {
        // A list of objects is written as (…)[] over several lines, and each member ends
        // in a semicolon of its own: a reader that stopped at the first would see every
        // such type as unchanged.
        $list = "{\n    items: ({\n        key: string;\n        value: unknown;\n    })[];\n"
            . "    next: string | null;\n}";
        $wider = str_replace('value: unknown;', 'value: unknown;\n        registered: boolean;', $list);

        $notes = new ClientReleaseNotes(
            self::client(['settings.list@v1' => ['SettingsListV1', '{ pageSize?: number }', $list]]),
            self::client(['settings.list@v1' => ['SettingsListV1', '{ pageSize?: number }', $wider]]),
        );

        self::assertSame(['settings.list@v1 (answer)'], $notes->changed());
    }

    public function testAQuotedMemberNameHoldingADelimiterDoesNotEndTheType(): void
    {
        // A setting or a meta key may hold any character, and the generator quotes a
        // member name that is not an identifier: a brace or a semicolon inside those
        // quotes is text, and a reader that counted it would end the type early and
        // then report an operation that changed as unchanged.
        $awkward = "{\n    '};x': string;\n    value: string;\n}";
        $changed = str_replace('value: string;', 'value: number;', $awkward);

        $notes = new ClientReleaseNotes(
            self::client(['meta.set@v1' => ['MetaSetV1', $awkward, '{ changed: boolean }']]),
            self::client(['meta.set@v1' => ['MetaSetV1', $changed, '{ changed: boolean }']]),
        );

        self::assertSame(['meta.set@v1 (input)'], $notes->changed());
    }

    public function testAnEscapedQuoteInsideAMemberNameDoesNotEndIt(): void
    {
        // The generator writes a quote inside a name as \', so the character after the
        // backslash is part of the name and not the end of the quoting.
        $awkward = "{\n    'it\\'s;}': string;\n    value: string;\n}";
        $changed = str_replace('value: string;', 'value: number;', $awkward);

        $notes = new ClientReleaseNotes(
            self::client(['meta.set@v1' => ['MetaSetV1', $awkward, '{ changed: boolean }']]),
            self::client(['meta.set@v1' => ['MetaSetV1', $changed, '{ changed: boolean }']]),
        );

        self::assertSame(['meta.set@v1 (input)'], $notes->changed());
    }

    public function testATypeThatIsNeverClosedIsReadToTheEndRatherThanDropped(): void
    {
        // A type with no semicolon of its own is not what the generator writes, and
        // reading it as nothing would make an unchanged operation look changed.
        $before = self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }']]);
        $unterminated = str_replace('Output = { value: string };', 'Output = { value: string }', $before);

        self::assertSame([], (new ClientReleaseNotes($unterminated, $unterminated))->changed());
        self::assertSame(['settings.get@v1 (answer)'], (new ClientReleaseNotes($before, $unterminated))->changed());
    }

    public function testOnlyTheSectionsThatHaveSomethingToSayAreWritten(): void
    {
        // A release that only added operations prints one section: an empty "removed"
        // heading would read as a claim that something was removed.
        $notes = new ClientReleaseNotes(
            self::client(['settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }']]),
            self::client([
                'settings.get@v1' => ['SettingsGetV1', '{ key: string }', '{ value: string }'],
                'token.issue@v1' => ['TokenIssueV1', '{ label: string }', '{ token: string }'],
            ]),
        );

        $markdown = $notes->markdown();

        self::assertStringContainsString('### Operations added', $markdown);
        self::assertStringNotContainsString('### Operations removed', $markdown);
        self::assertStringNotContainsString('### Operations changed', $markdown);
    }

    /**
     * A generated module of the shape the generator writes: the two types of each
     * operation, then one method each.
     *
     * @param array<string, array{0: string, 1: string, 2: string}> $operations
     */
    private static function client(array $operations): string
    {
        $types = '';
        $methods = '';

        foreach ($operations as $capability => [$name, $input, $output]) {
            $types .= 'export type ' . $name . 'Input = ' . $input . ";\n\n";
            $types .= 'export type ' . $name . 'Output = ' . $output . ";\n\n";
            $methods .= sprintf(
                "    async %s(input: %sInput, request: CoreRequest = {}): Promise<%sOutput> {\n"
                . "        return this.transport.call<%sOutput>({\n"
                . "            capability: '%s',\n        });\n    }\n\n",
                lcfirst($name),
                $name,
                $name,
                $name,
                $capability,
            );
        }

        return $types . "export class CoreClient {\n" . $methods . "}\n";
    }
}
