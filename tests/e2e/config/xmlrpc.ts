
import { expect } from '@playwright/test';
import type { APIRequestContext } from '@playwright/test';

export const ADMIN_USERNAME = 'admin';
export const ADMIN_PASSWORD = 'password';

export function escapeXml( value: string ): string {
	return value
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );
}

export type XmlRpcValue = string | number | XmlRpcValue[] | { [ member: string ]: XmlRpcValue };

function xmlRpcValue( value: XmlRpcValue ): string {
	if ( 'number' === typeof value ) {
		return `<value><int>${ value }</int></value>`;
	}

	if ( 'string' === typeof value ) {
		return `<value><string>${ escapeXml( value ) }</string></value>`;
	}

	if ( Array.isArray( value ) ) {
		return `<value><array><data>${ value.map( xmlRpcValue ).join( '' ) }</data></array></value>`;
	}

	const members = Object.entries( value )
		.map( ( [ name, member ] ) => `<member><name>${ escapeXml( name ) }</name>${ xmlRpcValue( member ) }</member>` )
		.join( '' );

	return `<value><struct>${ members }</struct></value>`;
}

export function xmlRpcParam( value: XmlRpcValue ): string {
	return `<param>${ xmlRpcValue( value ) }</param>`;
}

export function methodCallXml( methodName: string, params: XmlRpcValue[] = [] ): string {
	const paramsXml = params.map( xmlRpcParam ).join( '' );

	return (
		'<?xml version="1.0"?>' +
		`<methodCall><methodName>${ escapeXml( methodName ) }</methodName>` +
		`<params>${ paramsXml }</params></methodCall>`
	);
}

export async function callXmlRpc(
	request: APIRequestContext,
	methodName: string,
	params: XmlRpcValue[] = []
): Promise< string > {
	const response = await request.post( '/xmlrpc.php', {
		headers: { 'Content-Type': 'text/xml' },
		data: methodCallXml( methodName, params ),
	} );

	return response.text();
}

export function expectXmlRpcFault( body: string, faultCode: number ): void {
	expect( body ).toContain( '<name>faultCode</name>' );
	expect( body ).toContain( `<int>${ faultCode }</int>` );
}
