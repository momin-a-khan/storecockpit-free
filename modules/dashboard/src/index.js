// Dashboard module: the home screen and the orders screens, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Dashboard } from './Dashboard';
import { Orders } from './Orders';

registerView( 'dashboard/home', Dashboard );
registerView( 'dashboard/orders', Orders );
