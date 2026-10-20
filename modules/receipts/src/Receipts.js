// Receipts settings: the store details shown on invoices and packing slips (logo from the media library).

import {
	ErrorState,
	Skeleton,
	TextField,
	t,
	toast,
	useSettings,
} from '@storecockpit/app';

function LogoField( { url, onPick, onRemove } ) {
	const pick = () => {
		if ( ! window.wp || ! window.wp.media ) {
			toast( t( 'rcpNoMedia' ), 'error' );
			return;
		}
		const frame = window.wp.media( {
			title: t( 'rcpLogo' ),
			multiple: false,
			library: { type: 'image' },
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();
			onPick(
				picked.id,
				( picked.sizes && picked.sizes.medium
					? picked.sizes.medium.url
					: picked.url ) || ''
			);
		} );
		frame.open();
	};

	return (
		<div className="stcp-field">
			<div className="stcp-label">{ t( 'rcpLogo' ) }</div>
			{ url && <img className="stcp-logo" src={ url } alt="" /> }
			<div className="stcp-inline-form">
				<button
					type="button"
					className="stcp-btn stcp-btn--secondary"
					onClick={ pick }
				>
					{ url ? t( 'rcpChangeLogo' ) : t( 'rcpChooseLogo' ) }
				</button>
				{ url && (
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ onRemove }
					>
						{ t( 'rcpRemoveLogo' ) }
					</button>
				) }
			</div>
		</div>
	);
}

export function Receipts() {
	const form = useSettings( 'receipts' );

	if ( form.error ) {
		return <ErrorState message={ form.error } onRetry={ form.reload } />;
	}
	if ( form.loading ) {
		return <Skeleton />;
	}

	const { values, set } = form;
	const field = ( key, label, extra = {} ) => (
		<TextField
			id={ 'stcp-rcp-' + key }
			label={ label }
			value={ values[ key ] }
			onChange={ ( value ) => set( key, value ) }
			{ ...extra }
		/>
	);

	return (
		<>
			<p className="stcp-muted">{ t( 'rcpIntro' ) }</p>
			<section className="stcp-card stcp-form">
				<LogoField
					url={ values.logo_url }
					onPick={ ( id, url ) =>
						form.setValues( {
							...values,
							logo_id: id,
							logo_url: url,
						} )
					}
					onRemove={ () =>
						form.setValues( {
							...values,
							logo_id: 0,
							logo_url: '',
						} )
					}
				/>
				{ field( 'store_name', t( 'rcpName' ) ) }
				{ field( 'store_address_multiline', t( 'rcpAddress' ), {
					multiline: true,
				} ) }
				{ field( 'phone', t( 'rcpPhone' ), { inputMode: 'tel' } ) }
				{ field( 'email', t( 'rcpEmail' ), { inputMode: 'email' } ) }
				{ field( 'footer_note_multiline', t( 'rcpFooter' ), {
					multiline: true,
					help: t( 'rcpFooterHelp' ),
				} ) }
			</section>
			<button
				type="button"
				className="stcp-btn stcp-btn--primary stcp-btn--block"
				disabled={ form.saving }
				onClick={ () => form.save().catch( () => {} ) }
			>
				{ t( 'rcpSave' ) }
			</button>
		</>
	);
}
