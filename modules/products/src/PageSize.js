// "How many on a page": a number box that takes any whole number from 1 to 100 and is remembered in the browser,
// and a "Showing…" / Previous / numbers / Next bar for lists that are paged in the panel itself.

import { useEffect, useState } from '@wordpress/element';
import { t } from '@storecockpit/app';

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
				<span className="stcp-pgsize__long">{ label }</span>
				<span className="stcp-pgsize__short">{ t( 'pgShowing' ) }</span>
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

/**
 * "Showing 1 to 40 of 96 entries" above a list that grows with a "Load more" button: how many are on screen and how many
 * there are in all. Shows nothing until there is a list.
 */
export function LoadedCount( { shown, total } ) {
	if ( ! shown || typeof total !== 'number' ) {
		return null;
	}

	return (
		<p className="stcp-muted stcp-listcount">
			{ ( t( 'pgShowing' ) + ' ' + t( 'pgRange' ) )
				.replace( '%1$s', 1 )
				.replace( '%2$s', shown )
				.replace( '%3$s', total ) }
		</p>
	);
}

/**
 * "Showing 1 to 20 of 96 entries" on the left, Previous / page numbers / Next on the right (the same bar as the
 * User management table), for a list paged in the panel. Shows nothing when the list is empty, and when everything fits unless `always`;
 * `extra` is shown first on the left (for example the page-size box).
 */
export function Pager( { page, size, total, onPage, extra, always } ) {
	const pages = Math.max( 1, Math.ceil( total / size ) );
	// Nothing to page through: no bar at all, even with `always`.
	if ( ! total || ( pages < 2 && ! always ) ) {
		return null;
	}
	const from = ( page - 1 ) * size + 1;
	const to = Math.min( total, page * size );
	const numbers = [];
	// Three page numbers at a time, the current one in the middle (at the start or end of the list it sits at that edge).
	const first = Math.max( 1, Math.min( page - 1, pages - 2 ) );
	for ( let n = first; n <= Math.min( pages, first + 2 ); n++ ) {
		numbers.push( n );
	}

	return (
		<nav className="stcp-pagebar" aria-label={ t( 'tmPager' ) }>
			<span className="stcp-pagebar__info">
				{ extra }
				<span className="stcp-muted">
					{ total
						? (
								( extra ? '' : t( 'pgShowing' ) + ' ' ) +
								t( 'pgRange' )
							)
								.replace( '%1$s', from )
								.replace( '%2$s', to )
								.replace( '%3$s', total )
						: '' }
				</span>
			</span>
			<span className="stcp-utable__pages">
				<button
					type="button"
					className="stcp-btn stcp-btn--small"
					disabled={ page <= 1 }
					onClick={ () => onPage( page - 1 ) }
				>
					{ t( 'tmPrev' ) }
				</button>
				{ numbers.map( ( n ) => (
					<button
						key={ n }
						type="button"
						className={
							'stcp-btn stcp-btn--small' +
							( n === page ? ' stcp-btn--primary' : '' )
						}
						aria-current={ n === page ? 'page' : undefined }
						onClick={ () => onPage( n ) }
					>
						{ n }
					</button>
				) ) }
				<button
					type="button"
					className="stcp-btn stcp-btn--small"
					disabled={ page >= pages }
					onClick={ () => onPage( page + 1 ) }
				>
					{ t( 'tmNext' ) }
				</button>
			</span>
		</nav>
	);
}
