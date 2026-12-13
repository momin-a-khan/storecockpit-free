// The Products section: the list, and the screens of its sub-menu (add, import, categories, variations, brands).

import { Extension, ProOnly } from '@storecockpit/app';
import { Products } from './Products';
import { AddProduct } from './AddProduct';
import { EditProduct } from './EditProduct';
import { Terms } from './Terms';

export function ProductsRouter( { params, query } ) {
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

	return <>{ screen }</>;
}
