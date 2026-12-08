import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import * as api from './api';

/**
 * @param {string} iso ISO 8601, as the route returns it.
 * @return {string} The formatted time, or '' when there is none.
 */
const when = ( iso ) =>
	typeof iso === 'string' && iso !== ''
		? dateI18n( getSettings().formats.datetime, iso )
		: '';

/**
 * @param {string} state State.
 * @return {string} The label.
 */
const stateLabel = ( state ) =>
	( {
		accepted: __( 'Sent', 'upgeoseo-order-sync-for-klaviyo' ),
		queued: __( 'Queued', 'upgeoseo-order-sync-for-klaviyo' ),
		retrying: __( 'Retrying', 'upgeoseo-order-sync-for-klaviyo' ),
		needs_attention: __(
			'Needs attention',
			'upgeoseo-order-sync-for-klaviyo'
		),
		skipped: __( 'Skipped', 'upgeoseo-order-sync-for-klaviyo' ),
	} )[ state ] || '—';

/**
 * @param {Object} failure The rejection of apiFetch.
 * @return {string} The message.
 */
const message = ( failure ) =>
	failure?.message ||
	__(
		'The request failed. Please try again.',
		'upgeoseo-order-sync-for-klaviyo'
	);

/**
 * @param {Object}                   props
 * @param {Object}                   props.progress GET import.
 * @param {boolean}                  props.busy     A request is running.
 * @param {(action: string) => void} props.onAction Called with start, pause or resume.
 * @return {Element} The card.
 */
const ImportCard = ( { progress, busy, onAction } ) => {
	const running = 'running' === progress.status;
	return (
		<Card style={ { maxWidth: '48em', marginTop: '16px' } }>
			<CardHeader>
				<h2>
					{ __(
						'Import past orders',
						'upgeoseo-order-sync-for-klaviyo'
					) }
				</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'Sends the orders placed before the plugin was connected, in the background. Klaviyo records them without starting any flow. An order Klaviyo already has is skipped, so running the import again sends nothing twice.',
						'upgeoseo-order-sync-for-klaviyo'
					) }
				</p>
				{ 'idle' !== progress.status && (
					<p>
						<strong>
							{ sprintf(
								/* translators: 1: status, 2: orders done, 3: orders in total, 4: events sent. */
								__(
									'%1$s: %2$d of %3$d orders, %4$d events sent.',
									'upgeoseo-order-sync-for-klaviyo'
								),
								{
									running: __(
										'Running',
										'upgeoseo-order-sync-for-klaviyo'
									),
									paused: __(
										'Paused',
										'upgeoseo-order-sync-for-klaviyo'
									),
									done: __(
										'Done',
										'upgeoseo-order-sync-for-klaviyo'
									),
								}[ progress.status ] || progress.status,
								progress.orders_done,
								progress.total,
								progress.events_sent
							) }
						</strong>
					</p>
				) }
				{ progress.last_error?.kind && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: 1: error kind, 2: HTTP status, 3: Klaviyo's detail. */
							__(
								'Last error: %1$s %2$s %3$s',
								'upgeoseo-order-sync-for-klaviyo'
							),
							progress.last_error.kind,
							progress.last_error.status || '',
							progress.last_error.detail || ''
						) }
					</Notice>
				) }
				<p>
					{ running && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ () => onAction( 'pause' ) }
							disabled={ busy }
						>
							{ __( 'Pause', 'upgeoseo-order-sync-for-klaviyo' ) }
						</Button>
					) }
					{ 'paused' === progress.status && (
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ () => onAction( 'resume' ) }
							disabled={ busy }
						>
							{ __(
								'Resume',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</Button>
					) }
					{ ! running && 'paused' !== progress.status && (
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ () => onAction( 'start' ) }
							isBusy={ busy }
							disabled={ busy }
						>
							{ 'done' === progress.status
								? __(
										'Import again',
										'upgeoseo-order-sync-for-klaviyo'
									)
								: __(
										'Start import',
										'upgeoseo-order-sync-for-klaviyo'
									) }
						</Button>
					) }
				</p>
			</CardBody>
		</Card>
	);
};

/**
 * @return {Element} The health card and the import card.
 */
export default function HealthCard() {
	const [ health, setHealth ] = useState( null );
	const [ logBodies, setLogBodies ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const load = () =>
		api
			.getHealth()
			.then( setHealth, ( failure ) => setError( message( failure ) ) );

	useEffect( () => {
		load();
		api.getSettings().then(
			( settings ) => setLogBodies( !! settings.log_bodies ),
			() => {}
		);
	}, [] );

	const running = 'running' === health?.import?.status;
	useEffect( () => {
		if ( ! running ) {
			return undefined;
		}
		const timer = setInterval( () => {
			api.getImport().then(
				( progress ) =>
					setHealth( ( current ) => ( {
						...current,
						import: progress,
					} ) ),
				() => {}
			);
		}, 10000 );
		return () => clearInterval( timer );
	}, [ running ] );

	const onAction = ( action ) => {
		setBusy( true );
		setError( '' );
		api.importAction( action )
			.then( ( progress ) =>
				setHealth( ( current ) => ( { ...current, import: progress } ) )
			)
			.catch( ( failure ) => setError( message( failure ) ) )
			.finally( () => setBusy( false ) );
	};

	const toggleBodies = ( value ) => {
		setLogBodies( value );
		api.saveSettings( { log_bodies: value } ).catch( ( failure ) => {
			setLogBodies( ! value );
			setError( message( failure ) );
		} );
	};

	if ( null === health ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const calls = health.calls_24h;
	return (
		<>
			<Card style={ { maxWidth: '48em', marginTop: '16px' } }>
				<CardHeader>
					<h2>
						{ __(
							'Sync health',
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
					<ul>
						<li>
							{ sprintf(
								/* translators: %s: date and time, or "never". */
								__(
									'Last call Klaviyo accepted: %s',
									'upgeoseo-order-sync-for-klaviyo'
								),
								when( health.last_ok_at ) ||
									__(
										'never',
										'upgeoseo-order-sync-for-klaviyo'
									)
							) }
						</li>
						{ typeof health.last_failure?.at === 'string' && (
							<li>
								{ sprintf(
									/* translators: 1: date and time, 2: error kind, 3: HTTP status, 4: Klaviyo's detail. */
									__(
										'Last failure: %1$s, %2$s %3$s %4$s',
										'upgeoseo-order-sync-for-klaviyo'
									),
									when( health.last_failure.at ),
									health.last_failure.kind,
									health.last_failure.status || '',
									health.last_failure.detail || ''
								) }
							</li>
						) }
						<li>
							{ sprintf(
								/* translators: 1: calls accepted, 2: calls failed, 3: error rate in percent. */
								__(
									'Last 24 hours: %1$d calls accepted, %2$d failed (%3$s%% errors).',
									'upgeoseo-order-sync-for-klaviyo'
								),
								calls.ok,
								calls.failed,
								( calls.error_rate * 100 ).toFixed( 1 )
							) }
						</li>
						<li>
							{ sprintf(
								/* translators: 1: pending actions, 2: failed actions. */
								__(
									'Queue: %1$d waiting, %2$d failed.',
									'upgeoseo-order-sync-for-klaviyo'
								),
								health.queue.pending,
								health.queue.failed
							) }
						</li>
					</ul>
					{ health.needs_attention.length > 0 && (
						<>
							<h3>
								{ __(
									'Needs attention',
									'upgeoseo-order-sync-for-klaviyo'
								) }
							</h3>
							<ul>
								{ health.needs_attention.map( ( row ) => (
									<li key={ row.id + row.moment }>
										<a href={ row.edit_url }>
											{ sprintf(
												/* translators: %s: order number. */
												__(
													'Order %s',
													'upgeoseo-order-sync-for-klaviyo'
												),
												row.number
											) }
										</a>{ ' ' }
										{ row.moment_label || row.moment } —{ ' ' }
										{ row.reason }
									</li>
								) ) }
							</ul>
						</>
					) }
					{ health.recent.length > 0 && (
						<>
							<h3>
								{ __(
									'Recent orders',
									'upgeoseo-order-sync-for-klaviyo'
								) }
							</h3>
							<ul>
								{ health.recent.map( ( row ) => (
									<li key={ row.id }>
										<a href={ row.edit_url }>
											{ sprintf(
												/* translators: %s: order number. */
												__(
													'Order %s',
													'upgeoseo-order-sync-for-klaviyo'
												),
												row.number
											) }
										</a>{ ' ' }
										{ stateLabel( row.states.placed ) }
									</li>
								) ) }
							</ul>
						</>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Log request and response bodies',
							'upgeoseo-order-sync-for-klaviyo'
						) }
						help={ __(
							'Every call is logged under WooCommerce → Status → Logs (source upgeoseo-order-sync-for-klaviyo). With this on, the log also keeps what was sent, customer email addresses included, until WooCommerce removes old logs.',
							'upgeoseo-order-sync-for-klaviyo'
						) }
						checked={ logBodies }
						onChange={ toggleBodies }
					/>
					<p>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ load }
						>
							{ __(
								'Refresh',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</Button>
					</p>
				</CardBody>
			</Card>
			<ImportCard
				progress={ health.import }
				busy={ busy }
				onAction={ onAction }
			/>
		</>
	);
}
