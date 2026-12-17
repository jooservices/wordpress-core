/**
 * An RFC 6901 token: the two characters the pointer syntax reserves are escaped. One
 * definition, because the pointers the validator reports and the ones the form looks its
 * controls up by must be spelled the same way.
 *
 * @param name a member name or a position
 */
export function pointerToken( name: string ): string {
	return name.replaceAll( '~', '~0' ).replaceAll( '/', '~1' );
}
