// Checkout module: phone check and checkout fields, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Checkout } from './Checkout';

registerView( 'checkout/fields', Checkout );
