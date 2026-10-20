// Receipts module: the store details for invoices and packing slips, registered with the panel.

import { registerView } from '@storecockpit/app';
import { Receipts } from './Receipts';

registerView( 'receipts/settings', Receipts );
