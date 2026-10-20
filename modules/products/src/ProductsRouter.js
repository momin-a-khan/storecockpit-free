// The Products section: the list, and the screens of its sub-menu (add, import, categories, variations, brands).

import { Chips, Extension, ProOnly, navigate, useApp } from '@storecockpit/app';
import { Products } from './Products';
import { AddProduct } from './AddProduct';
import { EditProduct } from './EditProduct';
import { Terms } from './Terms';

/**
 * The sub-menu as a row of tabs on phones, where the sidebar (which shows it on bigger screens) is not there.
 *
 * @param {Object} props      Component props.
 * @param {string} props.path The current route, with its query.
 */
function SubNav( { path } ) {
	const { navItems } = useApp();
	const section = navItems.find( ( item ) => item.route === '/products' );
	const pathname = path.split( '?' )[ 0 ];

	if ( ! section || ! section.children ) {
		return null;
	}

	return (
		<div className="stcp-subnav">
			<Chips
				items={ section.children.map( ( child ) => ( {
					value: child.route,
					label: child.label,
				} ) ) }
				active={ pathname }
				onSelect={ navigate }
			/>
		</div>
	);
}

export function ProductsRouter( { params, query, path } ) {
	let screen;

	switch ( params[ 0 ] ) {
		case 'new':
			screen = (
				<Extension
					name="products-pro/add"
					fallback={ <AddProduct /> }
				/>
			);
			break;
		case 'edit':
			screen = <EditProduct key={ params[ 1 ] } id={ params[ 1 ] } />;
			break;
		case 'import':
			screen = (
				<Extension
					name="products-pro/import"
					fallback={ <ProOnly /> }
				/>
			);
			break;
		case 'categories':
			screen = <Terms kind="categories" />;
			break;
		case 'brands':
			screen = <Terms kind="brands" />;
			break;
		case 'attributes':
			screen = (
				<Extension
					name="products-pro/attributes"
					fallback={ <ProOnly /> }
				/>
			);
			break;
		default:
			screen = <Products query={ query } />;
	}

	return (
		<>
			<SubNav path={ path } />
			{ screen }
		</>
	);
}
