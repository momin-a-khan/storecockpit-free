// Shared panel components. Text only ever goes in as React children (escaped); never dangerouslySetInnerHTML.

import {
	createPortal,
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { t, tabCase } from '../i18n';
import { Icon } from './Icon';

export { Icon };

/** Where overlays (sheets, popovers, toasts) are drawn: inside the panel, so its colours and fonts apply. */
function overlayRoot() {
	return document.getElementById( 'stcp-app' ) || document.body;
}

/* ------------------------------------------------------------------ toast */

const toastListeners = new Set();
let toastId = 0;

/**
 * Short message above the bottom navigation, gone after 3 seconds. Can be called from anywhere.
 */
export function toast( message, type = 'success' ) {
	const item = { id: ++toastId, message, type };
	toastListeners.forEach( ( fn ) => fn( item ) );
}

export function Toasts() {
	const [ items, setItems ] = useState( [] );

	useEffect( () => {
		const add = ( item ) => {
			setItems( ( list ) => [ ...list, item ] );
			setTimeout(
				() =>
					setItems( ( list ) =>
						list.filter( ( i ) => i.id !== item.id )
					),
				3000
			);
		};
		toastListeners.add( add );
		return () => toastListeners.delete( add );
	}, [] );

	return createPortal(
		<div className="stcp-toasts" role="status" aria-live="polite">
			{ items.map( ( item ) => (
				<div
					key={ item.id }
					className={ 'stcp-toast stcp-toast--' + item.type }
				>
					{ item.message }
				</div>
			) ) }
		</div>,
		overlayRoot()
	);
}

/* ------------------------------------------------------------ small bits */

/**
 * Grey placeholder blocks while data loads.
 */
export function Skeleton( { rows = 3 } ) {
	return (
		<div className="stcp-skeletons" aria-hidden="true">
			{ Array.from( { length: rows }, ( _, i ) => (
				<div key={ i } className="stcp-skeleton" />
			) ) }
		</div>
	);
}

/**
 * Icon + one line + optional button.
 */
export function EmptyState( {
	icon = 'gauge',
	title,
	text,
	actionLabel,
	onAction,
} ) {
	return (
		<div className="stcp-empty">
			<div className="stcp-empty__icon">
				<Icon name={ icon } size={ 32 } />
			</div>
			{ title && <h2 className="stcp-empty__title">{ title }</h2> }
			{ text && <p className="stcp-empty__text">{ text }</p> }
			{ actionLabel && (
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					onClick={ onAction }
				>
					{ actionLabel }
				</button>
			) }
		</div>
	);
}

export function ErrorState( { message, onRetry } ) {
	return (
		<div className="stcp-empty" role="alert">
			<div className="stcp-empty__icon">
				<Icon name="alert" size={ 32 } />
			</div>
			<p className="stcp-empty__text">{ message }</p>
			{ onRetry && (
				<button
					type="button"
					className="stcp-btn stcp-btn--primary"
					onClick={ onRetry }
				>
					{ t( 'retry' ) }
				</button>
			) }
		</div>
	);
}

const STATUS_TONES = {
	pending: 'warning',
	'on-hold': 'warning',
	processing: 'info',
	completed: 'success',
	cancelled: 'danger',
	failed: 'danger',
	refunded: 'neutral',
	publish: 'success',
	draft: 'neutral',
	private: 'neutral',
	instock: 'success',
	outofstock: 'danger',
	onbackorder: 'warning',
};

/**
 * Small coloured label. The text always carries the meaning; colour only backs it up.
 */
export function Badge( { status, tone, children } ) {
	return (
		<span
			className={
				'stcp-pill stcp-pill--' +
				( tone || STATUS_TONES[ status ] || 'neutral' )
			}
		>
			{ children }
		</span>
	);
}

/**
 * On/off switch with a visible On/Off word (state is never colour alone).
 * onToggle(next) may throw (or reject) to signal failure; the switch then goes back.
 */
export function Toggle( { checked, label, disabled, onToggle } ) {
	const [ on, setOn ] = useState( !! checked );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => setOn( !! checked ), [ checked ] );

	const click = async () => {
		const next = ! on;
		setBusy( true );
		setOn( next );
		try {
			await onToggle( next );
		} catch {
			setOn( ! next );
		} finally {
			setBusy( false );
		}
	};

	return (
		<span className="stcp-switch">
			<button
				type="button"
				className="stcp-toggle"
				role="switch"
				aria-checked={ on }
				aria-label={ label }
				disabled={ disabled || busy }
				onClick={ click }
			>
				<span className="stcp-toggle__knob" />
			</button>
			<span className="stcp-switch__text">
				{ on ? t( 'on' ) : t( 'off' ) }
			</span>
		</span>
	);
}

/**
 * A list of choices (one active), used in sheets and popovers.
 */
export function Choices( { items, active, onPick } ) {
	return (
		<div className="stcp-choices">
			{ items.map( ( item ) => {
				const isActive = item.value === active;
				return (
					<button
						key={ item.value }
						type="button"
						className={
							'stcp-choice' + ( isActive ? ' is-active' : '' )
						}
						aria-pressed={ isActive }
						onClick={ () => onPick( item.value ) }
					>
						<span className="stcp-choice__label">
							{ item.icon && (
								<Icon name={ item.icon } size={ 18 } />
							) }
							{ item.note ? (
								<span className="stcp-choice__text">
									{ item.label }
									<small className="stcp-choice__note">
										{ item.note }
									</small>
								</span>
							) : (
								item.label
							) }
						</span>
						{ isActive && <Icon name="check" size={ 18 } /> }
					</button>
				);
			} ) }
		</div>
	);
}

/* ---------------------------------------------------------------- overlays */

function useEscape( onClose ) {
	useEffect( () => {
		const onKey = ( event ) => {
			if ( event.key === 'Escape' ) {
				onClose( true );
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ onClose ] );
}

/**
 * Focus the panel on open; give focus back to whatever had it on close.
 */
function useFocusReturn( ref ) {
	useEffect( () => {
		const doc = ref.current ? ref.current.ownerDocument : document;
		const previous = doc.activeElement;
		if ( ref.current ) {
			ref.current.focus();
		}
		return () => {
			if ( previous && previous.focus && document.contains( previous ) ) {
				previous.focus();
			}
		};
	}, [ ref ] );
}

/**
 * Bottom sheet (centred dialog on desktop). Escape and the backdrop close it.
 */
export function Sheet( { title, onClose, children } ) {
	const ref = useRef( null );
	useEscape( onClose );
	useFocusReturn( ref );

	return createPortal(
		// Clicking the dimmed area closes the sheet; keyboard users have Escape and the close button.
		// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
		<div
			className="stcp-backdrop"
			onClick={ ( event ) => {
				if ( event.target === event.currentTarget ) {
					onClose();
				}
			} }
		>
			<div
				ref={ ref }
				className="stcp-sheet"
				role="dialog"
				aria-modal="true"
				aria-label={ title }
				tabIndex={ -1 }
			>
				<div className="stcp-sheet__head">
					<h2 className="stcp-sheet__title">{ title }</h2>
					<button
						type="button"
						className="stcp-iconbtn"
						aria-label={ t( 'sheetClose' ) }
						onClick={ () => onClose() }
					>
						<Icon name="x" size={ 22 } />
					</button>
				</div>
				<div className="stcp-sheet__body">{ children }</div>
			</div>
		</div>,
		overlayRoot()
	);
}

/**
 * A small panel that drops down from a button (desktop). Closes on a click outside, Escape, a route change
 * or a resize. `anchor` is a ref to the button.
 */
export function Popover( { anchor, label, title, onClose, children } ) {
	const ref = useRef( null );
	const [ place, setPlace ] = useState( { top: 0, right: 8 } );

	useLayoutEffect( () => {
		const rect = anchor.current.getBoundingClientRect();
		setPlace( {
			top: Math.round( rect.bottom + 8 ),
			right: Math.max( 8, Math.round( window.innerWidth - rect.right ) ),
		} );
	}, [ anchor ] );

	const escape = useCallback( () => {
		onClose();
		if ( anchor.current ) {
			anchor.current.focus(); // Escape returns to the button that opened the popover.
		}
	}, [ anchor, onClose ] );

	useEscape( escape );
	useFocusReturn( ref );

	useEffect( () => {
		const onPointer = ( event ) => {
			if (
				ref.current &&
				! ref.current.contains( event.target ) &&
				! anchor.current.contains( event.target )
			) {
				onClose();
			}
		};
		const close = () => onClose();
		document.addEventListener( 'pointerdown', onPointer, true );
		window.addEventListener( 'hashchange', close );
		window.addEventListener( 'resize', close );
		return () => {
			document.removeEventListener( 'pointerdown', onPointer, true );
			window.removeEventListener( 'hashchange', close );
			window.removeEventListener( 'resize', close );
		};
	}, [ anchor, onClose ] );

	return createPortal(
		<div
			ref={ ref }
			className="stcp-popover"
			role="dialog"
			aria-label={ label || title }
			tabIndex={ -1 }
			style={ place }
		>
			{ title && <div className="stcp-popover__title">{ title }</div> }
			{ children }
		</div>,
		overlayRoot()
	);
}

const wideQuery = window.matchMedia
	? window.matchMedia( '(min-width: 768px)' )
	: { matches: true };

/**
 * A popover under its button on desktop, a bottom sheet on phones.
 */
export function Dropdown( { anchor, title, onClose, children } ) {
	if ( wideQuery.matches && anchor && anchor.current ) {
		return (
			<Popover anchor={ anchor } title={ title } onClose={ onClose }>
				{ children }
			</Popover>
		);
	}
	return (
		<Sheet title={ title } onClose={ onClose }>
			{ children }
		</Sheet>
	);
}

/* ----------------------------------------------------------------- Select */

/** True on desktop-width screens; follows the window as it is resized. */
function useWide() {
	const [ wide, setWide ] = useState( wideQuery.matches );
	useEffect( () => {
		if ( ! wideQuery.addEventListener ) {
			return undefined;
		}
		const change = () => setWide( wideQuery.matches );
		wideQuery.addEventListener( 'change', change );
		return () => wideQuery.removeEventListener( 'change', change );
	}, [] );
	return wide;
}

const OPTION_HEIGHT = 40;

/**
 * A drop-down choice. Desktop: our own styled list (keyboard: arrows, Home/End, Enter/Space, Escape, typing the
 * first letters); phones: the device's own picker, which is easier to use there. `onChange` gets the option's
 * value; options are `{ value, label }`.
 */
export function Select( {
	value,
	options,
	onChange,
	id,
	label,
	disabled,
	block,
	className,
} ) {
	const wide = useWide();
	const button = useRef( null );
	const list = useRef( null );
	const typed = useRef( { text: '', at: 0 } );
	const [ open, setOpen ] = useState( false );
	const [ active, setActive ] = useState( 0 );
	const [ place, setPlace ] = useState( null );

	const selected = options.findIndex(
		( o ) => String( o.value ) === String( value )
	);
	const classes =
		'stcp-select' +
		( block ? ' stcp-select--block' : '' ) +
		( className ? ' ' + className : '' );

	const close = useCallback( () => setOpen( false ), [] );

	const show = () => {
		if ( disabled || ! button.current ) {
			return;
		}
		const rect = button.current.getBoundingClientRect();
		const height = Math.min( options.length * OPTION_HEIGHT + 8, 320 );
		const below = window.innerHeight - rect.bottom - 8;
		const up = below < height && rect.top > below;
		setPlace( {
			left: Math.round( rect.left ),
			minWidth: Math.round( rect.width ),
			maxHeight: Math.max(
				120,
				Math.round( up ? rect.top - 12 : below )
			),
			...( up
				? { bottom: Math.round( window.innerHeight - rect.top + 4 ) }
				: { top: Math.round( rect.bottom + 4 ) } ),
		} );
		setActive( Math.max( 0, selected ) );
		setOpen( true );
	};

	const choose = ( index ) => {
		const option = options[ index ];
		close();
		if ( button.current ) {
			button.current.focus();
		}
		if ( option && String( option.value ) !== String( value ) ) {
			onChange( option.value );
		}
	};

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const onPointer = ( event ) => {
			if (
				list.current &&
				! list.current.contains( event.target ) &&
				button.current &&
				! button.current.contains( event.target )
			) {
				close();
			}
		};
		const onScroll = ( event ) => {
			if ( ! list.current || ! list.current.contains( event.target ) ) {
				close();
			}
		};
		document.addEventListener( 'pointerdown', onPointer, true );
		document.addEventListener( 'scroll', onScroll, true );
		window.addEventListener( 'hashchange', close );
		window.addEventListener( 'resize', close );
		return () => {
			document.removeEventListener( 'pointerdown', onPointer, true );
			document.removeEventListener( 'scroll', onScroll, true );
			window.removeEventListener( 'hashchange', close );
			window.removeEventListener( 'resize', close );
		};
	}, [ open, close ] );

	// Keep the highlighted option in view.
	useEffect( () => {
		if ( open && list.current ) {
			const node = list.current.children[ active ];
			if ( node && node.scrollIntoView ) {
				node.scrollIntoView( { block: 'nearest' } );
			}
		}
	}, [ open, active ] );

	if ( ! wide ) {
		return (
			<select
				id={ id }
				className={ classes }
				aria-label={ label }
				value={ value }
				disabled={ disabled }
				onChange={ ( event ) => {
					const option = options.find(
						( o ) => String( o.value ) === event.target.value
					);
					if ( option ) {
						onChange( option.value );
					}
				} }
			>
				{ options.map( ( o ) => (
					<option key={ o.value } value={ o.value }>
						{ o.label }
					</option>
				) ) }
			</select>
		);
	}

	const onKeyDown = ( event ) => {
		const { key } = event;
		if ( ! open ) {
			if ( [ 'ArrowDown', 'ArrowUp', 'Enter', ' ' ].includes( key ) ) {
				event.preventDefault();
				show();
			}
			return;
		}
		const last = options.length - 1;
		if ( key === 'Escape' ) {
			event.preventDefault();
			event.stopPropagation(); // Closes the list only, not a sheet around it.
			close();
		} else if ( key === 'Tab' ) {
			close();
		} else if ( key === 'ArrowDown' ) {
			event.preventDefault();
			setActive( Math.min( last, active + 1 ) );
		} else if ( key === 'ArrowUp' ) {
			event.preventDefault();
			setActive( Math.max( 0, active - 1 ) );
		} else if ( key === 'Home' ) {
			event.preventDefault();
			setActive( 0 );
		} else if ( key === 'End' ) {
			event.preventDefault();
			setActive( last );
		} else if ( key === 'Enter' || key === ' ' ) {
			event.preventDefault();
			choose( active );
		} else if ( key.length === 1 && ! event.ctrlKey && ! event.metaKey ) {
			const now = Date.now();
			const text =
				( now - typed.current.at < 700 ? typed.current.text : '' ) +
				key.toLowerCase();
			typed.current = { text, at: now };
			const found = options.findIndex( ( o ) =>
				String( o.label ).toLowerCase().startsWith( text )
			);
			if ( found >= 0 ) {
				setActive( found );
			}
		}
	};

	const listId = ( id || 'stcp-select' ) + '-list';

	return (
		<>
			<button
				ref={ button }
				type="button"
				id={ id }
				className={ classes + ' stcp-select--custom' }
				role="combobox"
				aria-haspopup="listbox"
				aria-expanded={ open }
				aria-controls={ open ? listId : undefined }
				aria-activedescendant={
					open ? listId + '-' + active : undefined
				}
				aria-label={ label }
				disabled={ disabled }
				onClick={ () => ( open ? close() : show() ) }
				onKeyDown={ onKeyDown }
			>
				<span className="stcp-select__value">
					{ selected >= 0 ? options[ selected ].label : '' }
				</span>
				<Icon name={ open ? 'up' : 'down' } size={ 16 } />
			</button>
			{ open &&
				place &&
				createPortal(
					<div
						ref={ list }
						id={ listId }
						className="stcp-selectlist"
						role="listbox"
						aria-label={ label }
						style={ place }
					>
						{ options.map( ( o, index ) => (
							// Keyboard use is on the button (the combobox keeps focus); the list is for the pointer.
							// eslint-disable-next-line jsx-a11y/click-events-have-key-events
							<div
								key={ o.value }
								id={ listId + '-' + index }
								role="option"
								tabIndex={ -1 }
								aria-selected={ index === selected }
								className={
									'stcp-selectlist__option' +
									( index === active ? ' is-active' : '' ) +
									( index === selected ? ' is-selected' : '' )
								}
								onPointerDown={ ( event ) =>
									event.preventDefault()
								}
								onMouseEnter={ () => setActive( index ) }
								onClick={ () => choose( index ) }
							>
								<span>{ o.label }</span>
								{ index === selected && (
									<Icon name="check" size={ 16 } />
								) }
							</div>
						) ) }
					</div>,
					overlayRoot()
				) }
		</>
	);
}

/* ----------------------------------------------------------- list helpers */

/** Row of filter chips (one active). */
export function Chips( { items, active, onSelect } ) {
	return (
		<div className="stcp-chips" role="group">
			{ items.map( ( item ) => (
				<button
					key={ item.value }
					type="button"
					className={
						'stcp-chip' +
						( item.value === active ? ' is-active' : '' )
					}
					aria-pressed={ item.value === active }
					onClick={ () => onSelect( item.value ) }
				>
					{ tabCase( item.label ) }
				</button>
			) ) }
		</div>
	);
}

/** Search box that reports 300ms after typing stops. */
export function SearchBar( { placeholder, onSearch } ) {
	const [ value, setValue ] = useState( '' );
	const first = useRef( true );

	useEffect( () => {
		if ( first.current ) {
			first.current = false;
			return;
		}
		const timer = setTimeout( () => onSearch( value.trim() ), 300 );
		return () => clearTimeout( timer );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Report only when the text changes.
	}, [ value ] );

	return (
		<div className="stcp-search">
			<input
				type="search"
				className="stcp-search__input"
				placeholder={ placeholder }
				aria-label={ placeholder }
				autoComplete="off"
				value={ value }
				onChange={ ( event ) => setValue( event.target.value ) }
			/>
		</div>
	);
}

export function LoadMore( { onClick, busy } ) {
	return (
		<button
			type="button"
			className="stcp-btn stcp-btn--secondary stcp-btn--block"
			disabled={ busy }
			onClick={ onClick }
		>
			{ t( 'loadMore' ) }
		</button>
	);
}

/**
 * Ask before something that cannot be undone. onConfirm may throw (or reject) to keep the sheet open
 * (a toast should explain).
 */
export function ConfirmSheet( {
	title,
	text,
	confirmLabel,
	cancelLabel,
	tone = 'danger',
	onConfirm,
	onClose,
} ) {
	const [ busy, setBusy ] = useState( false );

	const confirm = async () => {
		setBusy( true );
		try {
			await onConfirm();
			onClose();
		} catch {
			setBusy( false );
		}
	};

	return (
		<Sheet title={ title } onClose={ onClose }>
			<div className="stcp-confirm">
				{ text && <p className="stcp-muted">{ text }</p> }
				<div className="stcp-actionrow">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => onClose() }
					>
						{ cancelLabel || t( 'formCancel' ) }
					</button>
					<button
						type="button"
						className={
							'stcp-btn stcp-btn--' +
							( tone === 'danger' ? 'danger' : 'primary' )
						}
						disabled={ busy }
						onClick={ confirm }
					>
						{ confirmLabel }
					</button>
				</div>
			</div>
		</Sheet>
	);
}

/**
 * A small form in a sheet. fields: [{ key, label, required, help, type: 'text' | 'url' | 'textarea' | 'select',
 * options: [{ value, label }] }]. `initial` is { key: value }. onSubmit(values) may throw (or reject) to keep the
 * sheet open (a toast should explain).
 */
export function FormSheet( {
	title,
	fields,
	initial = {},
	submitLabel,
	cancelLabel,
	onSubmit,
	onClose,
} ) {
	const [ values, setValues ] = useState( initial );
	const [ busy, setBusy ] = useState( false );
	const form = useRef( null );

	useEffect( () => {
		const input = form.current && form.current.querySelector( 'input' );
		if ( input ) {
			input.focus();
		}
	}, [] );

	const submit = async ( event ) => {
		event.preventDefault();
		const missing = fields.find(
			( field ) =>
				field.required && ! String( values[ field.key ] ?? '' ).trim()
		);
		if ( missing ) {
			form.current.querySelector( '#stcp-form-' + missing.key ).focus();
			return;
		}
		setBusy( true );
		try {
			const clean = {};
			fields.forEach( ( field ) => {
				clean[ field.key ] = String( values[ field.key ] ?? '' ).trim();
			} );
			await onSubmit( clean );
			onClose();
		} catch {
			setBusy( false );
		}
	};

	const control = ( field ) => {
		const id = 'stcp-form-' + field.key;
		const common = {
			id,
			value: values[ field.key ] ?? '',
			onChange: ( event ) =>
				setValues( { ...values, [ field.key ]: event.target.value } ),
		};
		if ( field.type === 'textarea' ) {
			return <textarea className="stcp-input" rows="3" { ...common } />;
		}
		if ( field.type === 'select' ) {
			return (
				<Select
					block
					id={ id }
					value={ common.value }
					options={ field.options }
					onChange={ ( next ) =>
						setValues( { ...values, [ field.key ]: next } )
					}
				/>
			);
		}
		return (
			<input
				className="stcp-input"
				type={ field.type === 'url' ? 'url' : 'text' }
				required={ !! field.required }
				autoComplete="off"
				{ ...common }
			/>
		);
	};

	return (
		<Sheet title={ title } onClose={ onClose }>
			<form
				ref={ form }
				className="stcp-form"
				noValidate
				onSubmit={ submit }
			>
				{ fields.map( ( field ) => (
					<div key={ field.key } className="stcp-field">
						<label
							className="stcp-label"
							htmlFor={ 'stcp-form-' + field.key }
						>
							{ field.label }
						</label>
						{ control( field ) }
						{ field.help && (
							<div className="stcp-muted">{ field.help }</div>
						) }
					</div>
				) ) }
				<div className="stcp-actionrow">
					<button
						type="button"
						className="stcp-btn stcp-btn--secondary"
						onClick={ () => onClose() }
					>
						{ cancelLabel || t( 'formCancel' ) }
					</button>
					<button
						type="submit"
						className="stcp-btn stcp-btn--primary"
						disabled={ busy }
					>
						{ submitLabel || t( 'formSubmit' ) }
					</button>
				</div>
			</form>
		</Sheet>
	);
}

/**
 * Tap a value to edit it in place. Enter or the tick saves, Escape or the cross cancels.
 * onSave(text) resolves to { display, value }; if it throws, the old value stays and a message shows.
 */
export function InlineEdit( {
	label,
	display,
	value,
	inputMode = 'decimal',
	placeholder = '',
	onSave,
} ) {
	const [ current, setCurrent ] = useState( { display, value } );
	const [ editing, setEditing ] = useState( false );
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const input = useRef( null );

	useEffect( () => {
		if ( editing && input.current ) {
			input.current.focus();
			input.current.select();
		}
	}, [ editing ] );

	useEffect( () => {
		if ( ! saved ) {
			return;
		}
		const timer = setTimeout( () => setSaved( false ), 1500 );
		return () => clearTimeout( timer );
	}, [ saved ] );

	const save = async () => {
		if ( busy ) {
			return;
		}
		setBusy( true );
		try {
			setCurrent( await onSave( text.trim() ) );
			setSaved( true );
		} catch ( error ) {
			toast( error.message, 'error' );
		} finally {
			setBusy( false );
			setEditing( false );
		}
	};

	if ( ! editing ) {
		return (
			<span className="stcp-inline">
				<button
					type="button"
					className="stcp-inline__btn"
					aria-label={ label + ': ' + current.display }
					onClick={ () => {
						setText( String( current.value ?? '' ) );
						setEditing( true );
					} }
				>
					<span className="stcp-inline__label">{ label }</span>
					<strong>{ current.display }</strong>
					{ saved && <Icon name="check" size={ 16 } /> }
				</button>
			</span>
		);
	}

	return (
		<span className="stcp-inline">
			<span className="stcp-inline__label">{ label }</span>
			<input
				ref={ input }
				type="text"
				inputMode={ inputMode }
				className="stcp-inline__input"
				aria-label={ label }
				placeholder={ placeholder }
				value={ text }
				onChange={ ( event ) => setText( event.target.value ) }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						save();
					} else if ( event.key === 'Escape' ) {
						event.stopPropagation();
						setEditing( false );
					}
				} }
			/>
			<button
				type="button"
				className="stcp-iconbtn stcp-iconbtn--ok"
				aria-label={ t( 'editSave' ) }
				disabled={ busy }
				onClick={ save }
			>
				<Icon name="check" size={ 20 } />
			</button>
			<button
				type="button"
				className="stcp-iconbtn"
				aria-label={ t( 'editCancel' ) }
				onClick={ () => setEditing( false ) }
			>
				<Icon name="x" size={ 20 } />
			</button>
		</span>
	);
}

/** A native select that saves when changed and goes back to the old value on failure. onChange resolves to the saved value. */
export function SaveSelect( { label, value, options, onChange, bare } ) {
	const [ current, setCurrent ] = useState( value );
	const [ busy, setBusy ] = useState( false );

	const change = async ( next ) => {
		const before = current;
		setCurrent( next );
		setBusy( true );
		try {
			setCurrent( await onChange( next ) );
		} catch ( error ) {
			toast( error.message, 'error' );
			setCurrent( before );
		} finally {
			setBusy( false );
		}
	};

	const select = (
		<Select
			label={ label || options.map( ( o ) => o.label ).join( ' / ' ) }
			value={ current }
			options={ options }
			disabled={ busy }
			onChange={ change }
		/>
	);

	return bare ? (
		select
	) : (
		<span className="stcp-inline">
			{ label && <span className="stcp-inline__label">{ label }</span> }
			{ select }
		</span>
	);
}

/** A labelled text input or textarea, with optional help text under it. */
export function TextField( {
	id,
	label,
	value,
	onChange,
	multiline = false,
	rows = 3,
	help = '',
	inputMode,
	type = 'text',
	placeholder,
	inputProps = {},
	readOnly = false,
} ) {
	return (
		<div className="stcp-field">
			<label className="stcp-label" htmlFor={ id }>
				{ label }
			</label>
			{ multiline ? (
				<textarea
					className="stcp-input"
					id={ id }
					rows={ rows }
					placeholder={ placeholder }
					value={ value ?? '' }
					onChange={ ( event ) => onChange( event.target.value ) }
				/>
			) : (
				<input
					className="stcp-input"
					id={ id }
					type={ type }
					inputMode={ inputMode }
					placeholder={ placeholder }
					readOnly={ readOnly }
					value={ value ?? '' }
					onChange={ ( event ) => onChange( event.target.value ) }
					{ ...inputProps }
				/>
			) }
			{ help && <div className="stcp-muted">{ help }</div> }
		</div>
	);
}
