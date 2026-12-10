/**
 * A refusal is shown from the problem document Core answered, and from nothing of ours.
 *
 * The client throws a CoreError carrying that document. Everything a person needs to
 * report or fix the refusal is in it — what happened, which field, which request — so
 * the screen reads it and does not translate the status code into a sentence of its own.
 */

import { test } from 'vitest';
import assert from 'node:assert/strict';
import { CoreError, type CoreProblem } from '@jooservices/core-client';
import { describeProblem } from '../problem.ts';

const document: CoreProblem = {
	type: 'urn:joos:problem:validation_failed',
	title: 'Validation failed',
	status: 422,
	detail: 'The input does not match the schema.',
	instance: '/joos/v1/capabilities/settings/set/v1',
	code: 'joos.validation_failed',
	errors: [
		{ path: '/key', code: 'invalid', message: 'The key is not allowed.' },
		{ path: '/value', code: 'invalid', message: 'The value is too long.' },
	],
};

test( 'a refusal carries the title, detail and code of the document Core answered', () => {
	const view = describeProblem( new CoreError( document, 422, 'req-7' ) );

	assert.equal( view.title, 'Validation failed' );
	assert.equal( view.detail, 'The input does not match the schema.' );
	assert.equal( view.code, 'joos.validation_failed' );
	assert.equal( view.status, 422 );
	assert.equal( view.requestId, 'req-7' );
} );

test( 'each field that was refused is listed with the reason Core gave', () => {
	const view = describeProblem( new CoreError( document, 422, null ) );

	assert.deepEqual( view.fields, [
		{ path: '/key', message: 'The key is not allowed.' },
		{ path: '/value', message: 'The value is too long.' },
	] );
	assert.equal( view.requestId, null );
} );

test( 'a refusal without field errors lists no fields', () => {
	const { errors: _unused, ...withoutErrors } = document;
	const view = describeProblem(
		new CoreError( withoutErrors, 403, 'req-8' )
	);

	assert.deepEqual( view.fields, [] );
} );

test( 'an answer that was not a document still shows what it can', () => {
	// A gateway answers HTML, so the parsed body has none of the members.
	const view = describeProblem(
		new CoreError( {} as CoreProblem, 502, 'req-9' )
	);

	assert.equal( view.title, 'Core answered with an error' );
	assert.equal(
		view.detail,
		'The answer was not a problem document (HTTP 502).'
	);
	assert.equal( view.code, 'unknown' );
	assert.equal( view.requestId, 'req-9' );
} );

test( 'a failure that never reached Core is reported as that, with its own message', () => {
	const view = describeProblem( new TypeError( 'Failed to fetch' ) );

	assert.equal( view.title, 'Core could not be reached' );
	assert.equal( view.detail, 'Failed to fetch' );
	assert.equal( view.code, 'unreachable' );
	assert.equal( view.status, null );
	assert.deepEqual( view.fields, [] );
} );

test( 'something that is not even an error is not guessed at', () => {
	const view = describeProblem( 'boom' );

	assert.equal( view.detail, 'An unexpected failure.' );
	assert.equal( view.code, 'unreachable' );
} );
