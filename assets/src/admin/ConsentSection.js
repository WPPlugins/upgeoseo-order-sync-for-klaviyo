import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import * as api from './api';

/**
 * @param {string} process single_opt_in or double_opt_in.
 * @return {string} The label, or '' when unknown.
 */
const optInLabel = ( process ) => {
	if ( 'double_opt_in' === process ) {
		return __( 'double opt-in', 'upgeoseo-order-sync-for-klaviyo' );
	}
	if ( 'single_opt_in' === process ) {
		return __( 'single opt-in', 'upgeoseo-order-sync-for-klaviyo' );
	}
	return '';
};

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
 * @return {Element} The card.
 */
export default function ConsentSection() {
	const [ settings, setSettings ] = useState( null );
	const [ lists, setLists ] = useState( null );
	const [ truncated, setTruncated ] = useState( false );
	const [ listId, setListId ] = useState( '' );
	const [ label, setLabel ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ success, setSuccess ] = useState( '' );

	const show = ( saved ) => {
		setSettings( saved );
		setListId( saved.consent_list_id );
		setLabel( saved.consent_label );
	};

	useEffect( () => {
		api.getSettings().then( show, ( failure ) =>
			setError( message( failure ) )
		);
	}, [] );

	const run = ( request, done ) => {
		setBusy( true );
		setError( '' );
		setSuccess( '' );
		return request()
			.then( done )
			.catch( ( failure ) => setError( message( failure ) ) )
			.finally( () => setBusy( false ) );
	};

	const loadLists = () =>
		run( api.getLists, ( result ) => {
			setLists( result.lists );
			setTruncated( result.truncated );
		} );

	const save = ( nextListId ) => {
		const data = { consent_label: label };
		if ( nextListId !== settings.consent_list_id ) {
			data.consent_list_id = nextListId;
		}
		return run(
			() => api.saveSettings( data ),
			( saved ) => {
				show( saved );
				setSuccess( __( 'Saved.', 'upgeoseo-order-sync-for-klaviyo' ) );
			}
		);
	};

	if ( null === settings ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const options = [
		{
			label: __(
				"Don't show the checkbox",
				'upgeoseo-order-sync-for-klaviyo'
			),
			value: '',
		},
		...( lists || [] ).map( ( list ) => ( {
			label: optInLabel( list.opt_in_process )
				? `${ list.name } (${ optInLabel( list.opt_in_process ) })`
				: list.name,
			value: list.id,
		} ) ),
	];
	if (
		settings.consent_list_id &&
		! options.some(
			( option ) => option.value === settings.consent_list_id
		)
	) {
		options.push( {
			label: settings.consent_list_name || settings.consent_list_id,
			value: settings.consent_list_id,
		} );
	}
	const chosen = ( lists || [] ).find( ( list ) => list.id === listId );

	return (
		<Card style={ { maxWidth: '48em', marginTop: '16px' } }>
			<CardHeader>
				<h2>
					{ __(
						'Email marketing at checkout',
						'upgeoseo-order-sync-for-klaviyo'
					) }
				</h2>
			</CardHeader>
			<CardBody>
				{ error && (
					<Notice status="error" onRemove={ () => setError( '' ) }>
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
				<p>
					{ __(
						'Show a checkbox at checkout. Customers who tick it are subscribed to email marketing and join the Klaviyo list you choose. The box is never ticked in advance.',
						'upgeoseo-order-sync-for-klaviyo'
					) }
				</p>
				<p>
					<strong>
						{ settings.consent_list_id
							? sprintf(
									/* translators: 1: Klaviyo list name, 2: list ID. */
									__(
										'Checkbox: on, list “%1$s” (%2$s).',
										'upgeoseo-order-sync-for-klaviyo'
									),
									settings.consent_list_name,
									settings.consent_list_id
								)
							: __(
									'Checkbox: off.',
									'upgeoseo-order-sync-for-klaviyo'
								) }
					</strong>
				</p>
				{ null === lists ? (
					<p>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							onClick={ loadLists }
							isBusy={ busy }
							disabled={ busy }
						>
							{ __(
								'Choose a list',
								'upgeoseo-order-sync-for-klaviyo'
							) }
						</Button>{ ' ' }
						{ settings.consent_list_id && (
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								isDestructive
								onClick={ () => save( '' ) }
								disabled={ busy }
							>
								{ __(
									'Turn off',
									'upgeoseo-order-sync-for-klaviyo'
								) }
							</Button>
						) }
					</p>
				) : (
					<>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Klaviyo list',
								'upgeoseo-order-sync-for-klaviyo'
							) }
							value={ listId }
							options={ options }
							onChange={ setListId }
						/>
						{ truncated && (
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'List ID',
									'upgeoseo-order-sync-for-klaviyo'
								) }
								help={ __(
									'Your account has more lists than shown. Paste the list ID from the list’s settings in Klaviyo.',
									'upgeoseo-order-sync-for-klaviyo'
								) }
								value={ listId }
								onChange={ ( value ) =>
									setListId( value.trim() )
								}
							/>
						) }
						{ 'double_opt_in' === chosen?.opt_in_process && (
							<Notice status="info" isDismissible={ false }>
								{ __(
									'This list uses double opt-in: Klaviyo emails each customer a confirmation link, and subscribes them once they click it.',
									'upgeoseo-order-sync-for-klaviyo'
								) }
							</Notice>
						) }
					</>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Checkbox label',
						'upgeoseo-order-sync-for-klaviyo'
					) }
					help={ sprintf(
						/* translators: %s: the default checkbox label. */
						__(
							'Leave empty for the default: “%s”',
							'upgeoseo-order-sync-for-klaviyo'
						),
						settings.default_label
					) }
					placeholder={ settings.default_label }
					value={ label }
					maxLength={ 200 }
					onChange={ setLabel }
				/>
				<p>
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ () => save( listId ) }
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save', 'upgeoseo-order-sync-for-klaviyo' ) }
					</Button>
				</p>
			</CardBody>
		</Card>
	);
}
