import { AllPages, Home } from './Home';
import { Board, Book, Calc, Calendar, Repairs, Worklist } from './Repairs';
import { Till } from './Till';
import { Prices } from './Prices';
import { Count, Customers, Products } from './Stock';
import { Dashboard, Reports } from './Reports';
import { Connectors, Drive, Google, Printers, Terminals } from './Connect';
import { Access, Clock, Plugins, Roles, Staff } from './Team';
import { Eva } from './Eva';
import { ThemePreview } from './ThemePreview';

// The names used by "c" lines in ../pages.data.js.
export default { home: Home, allpages: AllPages, repairs: Repairs, board: Board, cal: Calendar, book: Book, calc: Calc, worklist: Worklist, till: Till, prices: Prices, products: Products, count: Count, customers: Customers,
  reports: Reports, dash: Dashboard, connectors: Connectors, google: Google, drive: Drive, terminals: Terminals, printers: Printers, staff: Staff, roles: Roles, grants: Access, clock: Clock, plugins: Plugins, eva: Eva, themepreview: ThemePreview };
