/*
 * Which file builds which page, and which API address delivers its data:
 *
 *   'address of the page': ['file below /pages', 'address below /api']
 *
 * "#" stands for a number and is passed on; without a second entry both addresses are the same.
 */
const ROUTES = {
  'dashboard': ['dashboard/index', 'dashboard/summary'],
  'inventory': ['inventory/index', 'dashboard/inventory'],
  'analytics': ['analytics/index'],
  'search': ['search/index'],
  'profile': ['profile/index'],
  'profile/password': ['profile/password', null], // needs no data
  'notifications': ['notifications/index'],
  'notifications/preferences': ['notifications/preferences'],
  'notifications/#': ['notifications/show'],
  'announcements': ['notifications/announcements'],
  'notification-settings': ['notifications/settings'],
  'notification-settings/templates/*': ['notifications/template'],

  'users': ['users/index'], 'users/create': ['users/form', 'users/form'], 'users/edit/#': ['users/form', 'users/#/form'], 'users/#': ['users/show'],
  'roles': ['roles/index'], 'roles/create': ['roles/form', 'roles/form'], 'roles/edit/#': ['roles/form', 'roles/#/form'],
  'suppliers/#': ['suppliers/show'], 'categories/#': ['categories/show'],

  'catalogue': ['assets/catalogue'],
  'assets': ['assets/index'], 'assets/create': ['assets/form', 'assets/form'], 'assets/edit/#': ['assets/form', 'assets/#/form'], 'assets/#': ['assets/show'],
  'asset-history': ['assets/history'], 'assets/#/history': ['assets/history'],

  'stock': ['stock/index'], 'stock/low': ['stock/low'],
  'stock/items/create': ['stock/form', 'stock/items/form'], 'stock/items/edit/#': ['stock/form', 'stock/items/#/form'], 'stock/items/#': ['stock/show'],
  'stock/in': ['stock/move', 'stock/in/form'], 'stock/out': ['stock/move', 'stock/out/form'], 'stock/adjust': ['stock/move', 'stock/adjustment/form'],
  'stock/transactions': ['stock/transactions', 'stock/history'], 'stock/transactions/#': ['stock/transaction', 'stock/history/#'],
  'purchases': ['stock/purchases'], 'purchases/create': ['stock/purchase-form', 'purchases/form'], 'purchases/#': ['stock/purchase'],

  'requests': ['requests/index', 'equipment-requests'], 'requests/create': ['requests/form', 'equipment-requests/form'], 'requests/#': ['requests/show', 'equipment-requests/#'],
  'allocations': ['allocations/index'], 'allocations/create': ['allocations/form', 'allocations/form'], 'allocations/#': ['allocations/show'],
  'returns': ['returns/index'], 'returns/#': ['returns/show'],
  'transfers': ['transfers/index'], 'transfers/create': ['transfers/form', 'transfers/form'], 'transfers/#': ['transfers/show'],

  'tickets': ['tickets/index'], 'tickets/dashboard': ['tickets/dashboard', 'dashboard/tickets'], 'tickets/create': ['tickets/form', 'tickets/form'], 'tickets/#/edit': ['tickets/form', 'tickets/#/form'], 'tickets/#': ['tickets/show'],
  'ticket-history': ['tickets/history'], 'ticket-workload': ['tickets/workload'], 'ticket-feedback': ['tickets/feedback'], 'ticket-policies': ['tickets/policies'],

  'maintenance': ['maintenance/index'], 'maintenance/dashboard': ['maintenance/dashboard', 'dashboard/maintenance'], 'maintenance/create': ['maintenance/form', 'maintenance/form'], 'maintenance/#': ['maintenance/show'],
  'maintenance/history': ['maintenance/history'], 'maintenance/calendar': ['maintenance/calendar'], 'maintenance/assignments': ['maintenance/assignments'], 'maintenance/settings': ['maintenance/settings'],
  'maintenance/requests': ['maintenance/requests'], 'maintenance/requests/create': ['maintenance/request-form', 'maintenance/requests/form'], 'maintenance/requests/edit/#': ['maintenance/request-form', 'maintenance/requests/#/form'], 'maintenance/requests/#': ['maintenance/request'],
  'maintenance/schedules': ['maintenance/schedules'], 'maintenance/schedules/create': ['maintenance/schedule-form', 'maintenance/schedules/form'], 'maintenance/schedules/edit/#': ['maintenance/schedule-form', 'maintenance/schedules/#/form'], 'maintenance/schedules/#': ['maintenance/schedule'],
  'maintenance/work-orders': ['maintenance/work-orders'], 'maintenance/work-orders/#': ['maintenance/work-order'], 'maintenance/work-orders/#/print': ['maintenance/work-order-print'],
  'maintenance/inspections': ['maintenance/inspections'], 'maintenance/inspections/#': ['maintenance/inspection'],
  'maintenance/checklists': ['maintenance/checklists'], 'maintenance/checklists/create': ['maintenance/checklist-form', 'maintenance/checklists/form'], 'maintenance/checklists/edit/#': ['maintenance/checklist-form', 'maintenance/checklists/#/form'],
  'maintenance/parts': ['maintenance/parts'], 'maintenance/expenses': ['maintenance/expenses'], 'maintenance/expenses/edit/#': ['maintenance/expense-form', 'maintenance/expenses/#/form'],

  'reports': ['reports/index'], 'reports/*/print': ['reports/print'], 'reports/*': ['reports/show'],
  'audit-logs': ['audit/index'], 'settings': ['settings/index'],
};
// Branches, departments and other reference data share one list and one form.
for (const name of ['branches', 'locations', 'departments', 'categories', 'suppliers', 'ticket-categories']) {
  ROUTES[name] = ['shared/list'];
  ROUTES[`${name}/create`] = ['shared/form', `${name}/form`];
  ROUTES[`${name}/edit/#`] = ['shared/form', `${name}/#/form`];
}

const table = Object.entries(ROUTES).map(([page, [file, source = page]]) => ({ test: new RegExp(`^/${page.replaceAll('#', '(\\d+)').replaceAll('*', '([a-z_-]+)')}/?$`), file, source }));

/** '/assets/edit/5' -> { file: 'assets/form', source: '/assets/5/form' }, or NULL for an unknown address */
export function findRoute(path) {
  for (const { test, file, source } of table) {
    const parts = path.match(test);
    if (parts) return { file, source: source === null ? null : `/${source.replace(/[#*]/g, () => parts.splice(1, 1)[0])}` };
  }
  return null;
}
