// Receipts settings: the store details shown on invoices and packing slips (logo from the media library).

import {
	ErrorState,
	Extension,
	Icon,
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
		<div className="stcp-rcp__brand">
			<div className="stcp-rcp__logo">
				{ url ? (
					<img src={ url } alt="" />
				) : (
					<Icon name="upload" size={ 28 } />
				) }
			</div>
			<div className="stcp-rcp__brandside">
				<div className="stcp-label">{ t( 'rcpLogo' ) }</div>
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
			<Extension name="receipts-pro/design" />
			<p className="stcp-muted">{ t( 'rcpIntro' ) }</p>
			<section className="stcp-card stcp-form stcp-rcp">
				<div className="stcp-row__title">
					{ t( 'rcpStoreDetails' ) }
				</div>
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
				<div className="stcp-fieldgrid stcp-fieldgrid--stack">
					<div className="stcp-rcp__full">
						{ field( 'store_name', t( 'rcpName' ) ) }
					</div>
					{ field( 'phone', t( 'rcpPhone' ), { inputMode: 'tel' } ) }
					{ field( 'email', t( 'rcpEmail' ), {
						inputMode: 'email',
					} ) }
					<div className="stcp-rcp__full">
						{ field( 'store_address_multiline', t( 'rcpAddress' ), {
							multiline: true,
						} ) }
					</div>
					<div className="stcp-rcp__full">
						{ field( 'footer_note_multiline', t( 'rcpFooter' ), {
							multiline: true,
							help: t( 'rcpFooterHelp' ),
						} ) }
					</div>
				</div>
				<div className="stcp-actionrow stcp-actionrow--end">
					<button
						type="button"
						className="stcp-btn stcp-btn--primary"
						disabled={ form.saving }
						onClick={ () => form.save().catch( () => {} ) }
					>
						{ t( 'rcpSave' ) }
					</button>
				</div>
			</section>
			<Extension name="receipts-pro/options" />
		</>
	);
}
