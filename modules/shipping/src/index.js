// Shipping module: delivery charges by district, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Delivery } from './Delivery';

registerView( 'shipping/delivery', Delivery );
