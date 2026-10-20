// Data loading for screens: { data, error, loading, reload, setData }.

import { useCallback, useEffect, useState } from '@wordpress/element';
import { api } from './api';
import { t } from './i18n';
import { toast } from './components';

/**
 * GET a REST path when the screen opens (and whenever `path` changes). Errors keep their message for an
 * ErrorState; `setData` lets a screen show the server's reply after a change without fetching again.
 */
export function useApi( path ) {
	const [ state, setState ] = useState( {
		data: null,
		error: '',
		loading: true,
	} );
	const [ round, setRound ] = useState( 0 );

	useEffect( () => {
		let live = true;
		setState( ( s ) => ( { ...s, error: '', loading: true } ) );
		api.get( path ).then(
			( data ) => live && setState( { data, error: '', loading: false } ),
			( error ) =>
				live &&
				setState( { data: null, error: error.message, loading: false } )
		);
		return () => {
			live = false;
		};
	}, [ path, round ] );

	const reload = useCallback( () => setRound( ( n ) => n + 1 ), [] );
	const setData = useCallback(
		( data ) => setState( { data, error: '', loading: false } ),
		[]
	);

	return { ...state, reload, setData };
}

/**
 * A list with "Load more": GET `path?{params}&page=N`. Changing `params` starts again at page 1; `loadMore()` adds
 * the next page. `pick( data )` returns the rows from a reply. Returns { items, data, pages, page, loading,
 * error, loadMore, reload }.
 */
export function usePagedList( path, params, pick ) {
	const [ round, setRound ] = useState( 0 );
	const [ state, setState ] = useState( {
		items: [],
		data: null,
		loading: true,
		error: '',
	} );
	const key = new URLSearchParams( params ).toString();

	// The page belongs to the filters it was reached with: new filters or search start again at page 1.
	const [ paging, setPaging ] = useState( { key, page: 1 } );
	const page = paging.key === key ? paging.page : 1;

	useEffect( () => {
		let live = true;
		const query = new URLSearchParams( params );
		query.set( 'page', String( page ) );
		setState( ( s ) => ( { ...s, loading: true, error: '' } ) );
		api.get( path + '?' + query.toString() ).then(
			( data ) =>
				live &&
				setState( ( s ) => ( {
					items:
						page === 1
							? pick( data )
							: [ ...s.items, ...pick( data ) ],
					data,
					loading: false,
					error: '',
				} ) ),
			( error ) =>
				live &&
				setState( ( s ) => ( {
					...s,
					loading: false,
					error: error.message,
				} ) )
		);
		return () => {
			live = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `key` stands for `params`.
	}, [ path, key, page, round ] );

	return {
		...state,
		page,
		pages: state.data ? state.data.pages : 0,
		loadMore: () => setPaging( { key, page: page + 1 } ),
		reload: () => {
			setPaging( { key, page: 1 } );
			setRound( ( n ) => n + 1 );
		},
	};
}

/**
 * A module's settings form: GET /settings/{group} and POST { values } back. Returns { values, set( key, value ),
 * setValues, save(), loading, error, saving, reload }. save() shows "Saved" or the server's message, and takes the
 * server's cleaned values back (so the form shows what was really stored). `savedMessage` replaces "Saved".
 */
export function useSettings( group, { savedMessage } = {} ) {
	const { data, error, loading, reload } = useApi( '/settings/' + group );
	const [ values, setValues ] = useState( null );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		if ( data ) {
			setValues( { ...data.settings } );
		}
	}, [ data ] );

	const set = useCallback(
		( key, value ) => setValues( ( v ) => ( { ...v, [ key ]: value } ) ),
		[]
	);

	const save = async ( override ) => {
		setSaving( true );
		try {
			const saved = await api.post( '/settings/' + group, {
				values: override || values,
			} );
			setValues( { ...saved.settings } );
			toast( savedMessage || t( 'saved' ) );
			return saved.settings;
		} catch ( e ) {
			toast( e.message, 'error' );
			throw e;
		} finally {
			setSaving( false );
		}
	};

	return {
		values,
		set,
		setValues,
		save,
		loading: loading || ( ! error && ! values ),
		error,
		saving,
		reload,
	};
}
