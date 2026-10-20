// Fake-order module: the blocklist and order-limit settings, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Blocklist } from './Blocklist';

registerView( 'fake-order/blocklist', Blocklist );
