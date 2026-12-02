export interface Company {
  id: string;
  tenant_id: string;
  name: string;
  legal_name?: string | null;
  code: string;
  tax_id?: string | null;
  currency_code: string;
  locale: string;
  timezone: string;
  fiscal_year_start_month: number;
  country_code: string;
  is_active: boolean;
  departments?: Department[];
}

export interface Department {
  id: string;
  company_id: string;
  name: string;
  code: string;
}

export interface NavItem {
  id: string;
  module_slug: string;
  label: string;
  path: string;
  icon: string;
  group: string;
  permission: string | null;
  order: number;
}

export interface BootstrapData {
  tenant: {
    id: string;
    name: string;
    slug: string;
    plan: string;
    status: string;
  };
  user: {
    id: string;
    name: string;
    email: string;
    locale: string;
    timezone: string;
    mfa_enabled: boolean;
  };
  active_company: Company | null;
  companies: Company[];
  navigation: NavItem[];
  enabled_modules: string[];
  permissions: string[];
  unread_notifications: number;
}

export interface ModuleInfo {
  slug: string;
  name: string;
  version: string;
  category: string;
  description: string;
  icon: string;
  is_core: boolean;
  dependencies: string[];
  dependents: string[];
  status: 'not_installed' | 'installed_disabled' | 'enabled' | 'uninstalled_retained';
  installed_version?: string | null;
  config: Record<string, unknown>;
  settings_schema: Record<string, { type: string; label: string; default: unknown }>;
  changelog: Array<{ version: string; date: string; notes: string[] }>;
  health: { status: string; dependencies_satisfied: boolean };
}

export interface SearchResult {
  id: string;
  type: string;
  title: string;
  subtitle: string;
  url: string;
  module: string;
  badge: string;
}

export interface NotificationItem {
  id: string;
  title: string;
  body: string;
  severity: 'info' | 'success' | 'warning' | 'critical';
  action_url?: string | null;
  read_at?: string | null;
  created_at: string;
}
