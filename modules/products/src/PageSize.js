// "How many on a page": a number box that takes any whole number from 1 to 100 and is remembered in the browser,
// and a Previous / Next bar for lists that are paged in the panel itself.

import { useEffect, useState } from '@wordpress/element';
import { Icon, t } from '@storecockpit/app';

export const MAX_PAGE_SIZE = 100;

function read( key, fallback ) {
	try {
		const size = Number( window.localStorage.getItem( key ) );
		return size >= 1 && size <= MAX_PAGE_SIZE
			? Math.floor( size )
			: fallback;
	} catch {
		return fallback;
	}
}

/**
 * The chosen size and the text in the box. The list follows when typing pauses (0.7 s), on Enter, or when the box
 * is left; out-of-range values are clamped, an empty or zero box keeps the current size.
 *
 * @param {string} storageKey localStorage key the choice is kept under.
 * @param {number} fallback   Size when nothing is saved yet.
 */
export function usePageSize( storageKey, fallback = 20 ) {
	const [ size, setSize ] = useState( () => read( storageKey, fallback ) );
	const [ text, setText ] = useState( String( size ) );

	const apply = ( value ) => {
		const number = Math.floor( Number( value ) );
		const next = Math.min(
			MAX_PAGE_SIZE,
			Math.max( 1, Number.isFinite( number ) && number ? number : size )
		);
		setText( String( next ) );
		if ( next === size ) {
			return;
		}
		setSize( next );
		try {
			window.localStorage.setItem( storageKey, String( next ) );
		} catch {
			// Not remembered; the choice still applies now.
		}
	};

	useEffect( () => {
		const timer = setTimeout( () => {
			const number = Math.floor( Number( text ) );
			if ( number >= 1 && number <= MAX_PAGE_SIZE ) {
				apply( text );
			}
		}, 700 );
		return () => clearTimeout( timer );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only typing should restart the wait.
	}, [ text ] );

	return { size, text, setText, apply };
}

/**
 * @param {Object} props
 * @param {string} props.id    Input id.
 * @param {string} props.label Visible label.
 * @param {Object} props.state What usePageSize() returned.
 */
export function PageSizeField( { id, label, state } ) {
	return (
		<div className="stcp-listbar__size">
			<label className="stcp-muted" htmlFor={ id }>
				{ label }
			</label>
			<input
				id={ id }
				className="stcp-input stcp-input--short"
				type="number"
				inputMode="numeric"
				min="1"
				max={ MAX_PAGE_SIZE }
				value={ state.text }
				onChange={ ( event ) => state.setText( event.target.value ) }
				onBlur={ () => state.apply( state.text ) }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						state.apply( state.text );
					}
				} }
			/>
		</div>
	);
}

/** "1–20 of 96" with Previous and Next, for a list paged in the panel. Shows nothing when everything fits. */
export function Pager( { page, size, total, onPage } ) {
	const pages = Math.max( 1, Math.ceil( total / size ) );
	if ( pages < 2 ) {
		return null;
	}
	const from = ( page - 1 ) * size + 1;
	const to = Math.min( total, page * size );

	return (
		<nav className="stcp-pager" aria-label={ t( 'tmPager' ) }>
			<button
				type="button"
				className="stcp-btn stcp-btn--secondary stcp-btn--small"
				disabled={ page <= 1 }
				onClick={ () => onPage( page - 1 ) }
			>
				<Icon name="back" size={ 16 } />
				{ t( 'tmPrev' ) }
			</button>
			<span className="stcp-muted">
				{ t( 'tmRange' )
					.replace( '%1$s', from )
					.replace( '%2$s', to )
					.replace( '%3$s', total ) }
			</span>
			<button
				type="button"
				className="stcp-btn stcp-btn--secondary stcp-btn--small"
				disabled={ page >= pages }
				onClick={ () => onPage( page + 1 ) }
			>
				{ t( 'tmNext' ) }
				<span className="stcp-flip">
					<Icon name="back" size={ 16 } />
				</span>
			</button>
		</nav>
	);
}
