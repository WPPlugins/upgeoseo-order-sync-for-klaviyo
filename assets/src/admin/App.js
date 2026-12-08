import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import * as api from './api';
import ConsentSection from './ConsentSection';
import HealthCard from './HealthCard';

/**
 * @param {string} status present, missing or unchecked.
 * @return {string} The label.
 */
const statusLabel = ( status ) => {
	if ( 'present' === status ) {
		return __( 'OK', 'upgeoseo-order-sync-for-klaviyo' );
	}
	if ( 'missing' === status ) {
		return __( 'Missing', 'upgeoseo-order-sync-for-klaviyo' );
	}
	return __( 'Not checked', 'upgeoseo-order-sync-for-klaviyo' );
};

/**
 * @param {string} reason undecryptable or rejected.
 * @return {string} The explanation.
 */
const reconnectReason = ( reason ) =>
	'rejected' === reason
		? __(
				'Klaviyo no longer accepts the stored key. It may have been revoked: enter a new private API key.',
				'upgeoseo-order-sync-for-klaviyo'
			)
		: __(
				"The stored key can no longer be read, usually because the site's security keys (salts) changed. Enter the key again.",
				'upgeoseo-order-sync-for-klaviyo'
			);

/**
 * @param {Object}                props
 * @param {boolean}               props.busy      A request is running.
 * @param {(key: string) => void} props.onConnect Called with the key.
 * @return {Element} The form.
 */
const ConnectForm = ( { busy, onConnect } ) => {
	const [ key, setKey ] = useState( '' );
	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				onConnect( key );
				setKey( '' );
			} }
		>
			<p>
				{ __(
					'In Klaviyo, open Settings → API keys and create a private API key with Read access to Accounts, and Full access to Events, Profiles, Lists and Subscriptions. Paste it here.',
					'upgeoseo-order-sync-for-klaviyo'
				) }
			</p>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __(
					'Private API key',
					'upgeoseo-order-sync-for-klaviyo'
				) }
				help={ __(
					'Starts with pk_. It is stored encrypted, and only its last 4 characters are ever shown.',
					'upgeoseo-order-sync-for-klaviyo'
				) }
				type="password"
				autoComplete="off"
				value={ key }
				onChange={ setKey }
			/>
			<p>
				<Button
					__next40pxDefaultSize
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || '' === key.trim() }
				>
					{ __( 'Connect', 'upgeoseo-order-sync-for-klaviyo' ) }
				</Button>
			</p>
		</form>
	);
};

/**
 * @param {Object}     props
 * @param {Object}     props.connection   GET connection.
 * @param {boolean}    props.busy         A request is running.
 * @param {() => void} props.onRecheck    Rechecks the key.
 * @param {() => void} props.onDisconnect Forgets the key.
 * @return {Element} The details.
 */
const ConnectionDetails = ( { connection, busy, onRecheck, onDisconnect } ) => {
	const [ confirming, setConfirming ] = useState( false );
	const missing = connection.missing_scopes || [];
	return (
		<>
			<p>
				{ sprintf(
					/* translators: %s: the Klaviyo account's organization name. */
					__(
						'Connected to Klaviyo account “%s”.',
						'upgeoseo-order-sync-for-klaviyo'
					),
					connection.account?.name || connection.account?.id || ''
				) }
			</p>
			<p>
				{ sprintf(
					/* translators: %s: the key's mask, such as ••••ab12. */
					__(
						'Private API key: %s',
						'upgeoseo-order-sync-for-klaviyo'
					),
					connection.key_mask
				) }
			</p>
			<table className="widefat striped" style={ { maxWidth: '32em' } }>
				<thead>
					<tr>
						<th>
							{ __( 'Scope', 'upgeoseo-order-sync-for-klaviyo' ) }
						</th>
						<th>
							{ __(
								'Status',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ Object.entries( connection.scopes || {} ).map(
						( [ scope, status ] ) => (
							<tr key={ scope }>
								<td>
									<code>{ scope }</code>
								</td>
								<td>{ statusLabel( status ) }</td>
							</tr>
						)
					) }
				</tbody>
			</table>
			{ missing.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: comma-separated scopes, such as lists:write. */
						__(
							'The key lacks %s. In Klaviyo → Settings → API keys, give the key these scopes, or create a new private key with them and connect it here. Then click Recheck.',
							'upgeoseo-order-sync-for-klaviyo'
						),
						missing.join( ', ' )
					) }
				</Notice>
			) }
			<p>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ onRecheck }
					isBusy={ busy }
					disabled={ busy }
				>
					{ __( 'Recheck', 'upgeoseo-order-sync-for-klaviyo' ) }
				</Button>{ ' ' }
				{ confirming ? (
					<>
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							onClick={ () => {
								setConfirming( false );
								onDisconnect();
							} }
							disabled={ busy }
						>
							{ __(
								'Yes, disconnect',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</Button>{ ' ' }
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setConfirming( false ) }
						>
							{ __(
								'Cancel',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</Button>
					</>
				) : (
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						onClick={ () => setConfirming( true ) }
						disabled={ busy }
					>
						{ __(
							'Disconnect',
							'upgeoseo-order-sync-for-klaviyo'
						) }
					</Button>
				) }
			</p>
			{ confirming && (
				<p>
					{ __(
						'The plugin forgets the key. The key stays valid in Klaviyo until you revoke it there.',
						'upgeoseo-order-sync-for-klaviyo'
					) }
				</p>
			) }
		</>
	);
};

/**
 * @return {Element} The app.
 */
export default function App() {
	const [ connection, setConnection ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ success, setSuccess ] = useState( '' );

	const run = ( request, done ) => {
		setBusy( true );
		setError( '' );
		setSuccess( '' );
		return request()
			.then( ( result ) => {
				setConnection( result );
				if ( done ) {
					setSuccess( done );
				}
			} )
			.catch( ( failure ) => {
				setError(
					failure?.message ||
						__(
							'The request failed. Please try again.',
							'upgeoseo-order-sync-for-klaviyo'
						)
				);
				return api.getConnection().then( setConnection, () => {} );
			} )
			.finally( () => setBusy( false ) );
	};

	useEffect( () => {
		run( api.getConnection );
	}, [] );

	if ( null === connection ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const connected = 'connected' === connection.status;
	return (
		<>
			<Card style={ { maxWidth: '48em' } }>
				<CardHeader>
					<h2>
						{ __(
							'Klaviyo connection',
							'upgeoseo-order-sync-for-klaviyo'
						) }
					</h2>
				</CardHeader>
				<CardBody>
					{ error && (
						<Notice
							status="error"
							onRemove={ () => setError( '' ) }
						>
							{ error }
						</Notice>
					) }
					{ success && (
						<Notice
							status="success"
							onRemove={ () => setSuccess( '' ) }
						>
							{ success }
						</Notice>
					) }
					{ 'needs_reconnect' === connection.status && (
						<Notice status="warning" isDismissible={ false }>
							{ reconnectReason( connection.reason ) }
						</Notice>
					) }
					{ connected ? (
						<ConnectionDetails
							connection={ connection }
							busy={ busy }
							onRecheck={ () =>
								run(
									api.recheck,
									__(
										'Checked again.',
										'upgeoseo-order-sync-for-klaviyo'
									)
								)
							}
							onDisconnect={ () =>
								run(
									api.disconnect,
									__(
										'Disconnected.',
										'upgeoseo-order-sync-for-klaviyo'
									)
								)
							}
						/>
					) : (
						<ConnectForm
							busy={ busy }
							onConnect={ ( key ) =>
								run(
									() => api.connect( key ),
									__(
										'Connected.',
										'upgeoseo-order-sync-for-klaviyo'
									)
								)
							}
						/>
					) }
				</CardBody>
			</Card>
			{ connected && <ConsentSection /> }
			{ connected && <HealthCard /> }
		</>
	);
}
