export interface QuickCreateAction {
  id: string;
  label: string;
  path: string;
  appId: string;
  icon: string;
  keywords: string;
}

export const QUICK_CREATE_ACTIONS: QuickCreateAction[] = [
  { id: 'qc-contact', label: 'New Contact Partner', path: '/contacts?create=1', appId: 'contacts', icon: 'Users', keywords: 'customer vendor partner' },
  { id: 'qc-invoice', label: 'New Customer Invoice', path: '/invoicing?create=1', appId: 'invoicing', icon: 'Receipt', keywords: 'bill billing ar' },
  { id: 'qc-quote', label: 'New Sales Quotation', path: '/sales?create=1', appId: 'sales', icon: 'TrendingUp', keywords: 'order crm quote' },
  { id: 'qc-po', label: 'New Purchase Request', path: '/purchase?create=1', appId: 'purchase', icon: 'ShoppingCart', keywords: 'supplier vendor po' },
  { id: 'qc-product', label: 'New Product SKU', path: '/products?create=1', appId: 'products', icon: 'Package', keywords: 'item inventory catalog' },
  { id: 'qc-journal', label: 'Post Journal Entry', path: '/accounting?create=1', appId: 'accounting', icon: 'Calculator', keywords: 'gl accounting journal debit credit' },
  { id: 'qc-ticket', label: 'New Helpdesk Ticket', path: '/helpdesk?create=1', appId: 'helpdesk', icon: 'LifeBuoy', keywords: 'support issue sla' },
];
