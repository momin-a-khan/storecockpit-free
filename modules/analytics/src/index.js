// Analytics module: WooCommerce's own analytics figures in the panel, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Analytics } from './Analytics';

registerView( 'analytics/overview', Analytics );
