// Products module: the list with quick edits, and the sub-menu screens, registered with the panel.

import { registerView } from '@storecockpit/app';
import { ProductsRouter } from './ProductsRouter';

registerView( 'products/list', ProductsRouter );
