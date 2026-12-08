import apiFetch from '@wordpress/api-fetch';

const PATH = '/upgeoseo-kl/v1/connection';
const SETTINGS = '/upgeoseo-kl/v1/settings';

export const getConnection = () => apiFetch( { path: PATH } );

export const connect = ( privateKey ) =>
	apiFetch( {
		path: PATH,
		method: 'POST',
		data: { private_key: privateKey },
	} );

export const recheck = () =>
	apiFetch( { path: PATH + '/check', method: 'POST' } );

export const disconnect = () => apiFetch( { path: PATH, method: 'DELETE' } );

export const getSettings = () => apiFetch( { path: SETTINGS } );

export const saveSettings = ( data ) =>
	apiFetch( { path: SETTINGS, method: 'POST', data } );

export const getLists = () => apiFetch( { path: '/upgeoseo-kl/v1/lists' } );

export const getHealth = () => apiFetch( { path: '/upgeoseo-kl/v1/health' } );

export const getImport = () => apiFetch( { path: '/upgeoseo-kl/v1/import' } );

export const importAction = ( action ) =>
	apiFetch( {
		path: '/upgeoseo-kl/v1/import',
		method: 'POST',
		data: { action },
	} );
