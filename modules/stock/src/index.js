// Stock module: low / out-of-stock lists with + and −, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Stock } from './Stock';

registerView( 'stock/list', Stock );
