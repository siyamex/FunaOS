import {
  AppWindow,
  Banknote,
  BarChart3,
  Blocks,
  Building2,
  Cloud,
  Contact,
  Cpu,
  ExternalLink,
  Factory,
  FileCheck,
  FileSpreadsheet,
  FileText,
  FolderKanban,
  GitBranch,
  Globe,
  GraduationCap,
  HeartHandshake,
  HeartPulse,
  Landmark,
  Layers,
  LayoutDashboard,
  LifeBuoy,
  Megaphone,
  MessagesSquare,
  Package,
  Receipt,
  ScrollText,
  Settings,
  Shield,
  ShieldCheck,
  ShoppingBag,
  ShoppingCart,
  Sparkles,
  Store,
  Target,
  Truck,
  Upload,
  UserCheck,
  Users,
  Wallet,
  Warehouse,
  Webhook,
  type LucideIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';

export interface AppVisualMeta {
  icon: LucideIcon;
  gradient: string;
  glow: string;
  tagline: string;
}

const APP_THEME_MAP: Record<string, AppVisualMeta> = {
  dashboard: {
    icon: LayoutDashboard,
    gradient: 'from-blue-500 via-indigo-500 to-violet-600',
    glow: 'shadow-indigo-500/30',
    tagline: 'Live company overview & KPIs',
  },
  collaboration: {
    icon: MessagesSquare,
    gradient: 'from-sky-400 via-blue-500 to-indigo-600',
    glow: 'shadow-sky-500/30',
    tagline: 'Team channels & record threads',
  },
  contacts: {
    icon: Contact,
    gradient: 'from-teal-400 via-emerald-500 to-green-600',
    glow: 'shadow-emerald-500/30',
    tagline: 'Customers, vendors & 360 statements',
  },
  products: {
    icon: Package,
    gradient: 'from-amber-400 via-orange-500 to-red-500',
    glow: 'shadow-orange-500/30',
    tagline: 'Catalog, margins & price lists',
  },
  crm: {
    icon: Target,
    gradient: 'from-rose-400 via-pink-500 to-fuchsia-600',
    glow: 'shadow-pink-500/30',
    tagline: 'Deals, weighted pipeline & quotes',
  },
  marketing: {
    icon: Megaphone,
    gradient: 'from-fuchsia-500 via-purple-500 to-indigo-600',
    glow: 'shadow-fuchsia-500/30',
    tagline: 'Audiences, consent & campaigns',
  },
  sales: {
    icon: ShoppingCart,
    gradient: 'from-indigo-500 via-blue-500 to-cyan-500',
    glow: 'shadow-blue-500/30',
    tagline: 'Orders, deliveries & subscriptions',
  },
  pos: {
    icon: Store,
    gradient: 'from-emerald-400 via-teal-500 to-cyan-600',
    glow: 'shadow-teal-500/30',
    tagline: 'Fast retail checkout & Z-reports',
  },
  website: {
    icon: Globe,
    gradient: 'from-cyan-400 via-sky-500 to-blue-600',
    glow: 'shadow-cyan-500/30',
    tagline: 'Pages, blog posts & publishing',
  },
  ecommerce: {
    icon: ShoppingBag,
    gradient: 'from-pink-500 via-rose-500 to-orange-500',
    glow: 'shadow-rose-500/30',
    tagline: 'Online storefront & order tracking',
  },
  purchase: {
    icon: Receipt,
    gradient: 'from-orange-400 via-amber-500 to-yellow-600',
    glow: 'shadow-amber-500/30',
    tagline: 'Vendor POs, receipts & approvals',
  },
  inventory: {
    icon: Warehouse,
    gradient: 'from-violet-500 via-purple-600 to-indigo-700',
    glow: 'shadow-violet-500/30',
    tagline: 'Warehouses, transfers & lot trace',
  },
  manufacturing: {
    icon: Factory,
    gradient: 'from-slate-600 via-zinc-700 to-slate-900',
    glow: 'shadow-slate-500/30',
    tagline: 'BOMs, MRP shortages & work orders',
  },
  invoicing: {
    icon: FileSpreadsheet,
    gradient: 'from-emerald-500 via-green-500 to-teal-600',
    glow: 'shadow-emerald-500/30',
    tagline: 'Bills, payments & AR dunning',
  },
  accounting: {
    icon: Landmark,
    gradient: 'from-blue-600 via-indigo-600 to-slate-800',
    glow: 'shadow-indigo-500/30',
    tagline: 'General ledger, budgets & FX',
  },
  expenses: {
    icon: Wallet,
    gradient: 'from-amber-500 via-orange-500 to-rose-500',
    glow: 'shadow-orange-500/30',
    tagline: 'Team claims & receipt posting',
  },
  hr: {
    icon: Users,
    gradient: 'from-sky-500 via-cyan-500 to-teal-500',
    glow: 'shadow-sky-500/30',
    tagline: 'Employees, attendance & leave',
  },
  payroll: {
    icon: Banknote,
    gradient: 'from-lime-500 via-emerald-500 to-green-600',
    glow: 'shadow-emerald-500/30',
    tagline: 'Payslips, taxes & bank CSVs',
  },
  projects: {
    icon: FolderKanban,
    gradient: 'from-violet-500 via-indigo-500 to-blue-600',
    glow: 'shadow-violet-500/30',
    tagline: 'Boards, milestones & timesheets',
  },
  helpdesk: {
    icon: LifeBuoy,
    gradient: 'from-rose-500 via-red-500 to-orange-500',
    glow: 'shadow-rose-500/30',
    tagline: 'Support tickets & SLA tracking',
  },
  documents: {
    icon: FileText,
    gradient: 'from-blue-500 via-sky-500 to-cyan-500',
    glow: 'shadow-blue-500/30',
    tagline: 'Versioned wiki & binary vault',
  },
  fleet: {
    icon: Truck,
    gradient: 'from-cyan-500 via-teal-600 to-emerald-600',
    glow: 'shadow-teal-500/30',
    tagline: 'Vehicles, service & compliance',
  },
  assets: {
    icon: Cpu,
    gradient: 'from-indigo-500 via-slate-700 to-zinc-800',
    glow: 'shadow-indigo-500/30',
    tagline: 'Hardware, machinery & locations',
  },
  'ai-assistant': {
    icon: Sparkles,
    gradient: 'from-fuchsia-500 via-violet-500 to-cyan-400',
    glow: 'shadow-fuchsia-500/35',
    tagline: 'Governed copilot & LLM bridge',
  },
  ai: {
    icon: Sparkles,
    gradient: 'from-fuchsia-500 via-violet-500 to-cyan-400',
    glow: 'shadow-fuchsia-500/35',
    tagline: 'Governed copilot & LLM bridge',
  },
  workflows: {
    icon: GitBranch,
    gradient: 'from-purple-500 via-indigo-500 to-sky-500',
    glow: 'shadow-purple-500/30',
    tagline: 'No-code triggers & run exports',
  },
  workflow: {
    icon: GitBranch,
    gradient: 'from-purple-500 via-indigo-500 to-sky-500',
    glow: 'shadow-purple-500/30',
    tagline: 'No-code triggers & run exports',
  },
  'app-builder': {
    icon: AppWindow,
    gradient: 'from-pink-500 via-purple-500 to-indigo-600',
    glow: 'shadow-purple-500/30',
    tagline: 'Custom schemas & record apps',
  },
  reports: {
    icon: BarChart3,
    gradient: 'from-amber-400 via-rose-500 to-purple-600',
    glow: 'shadow-rose-500/30',
    tagline: 'Live BI insights & CSV exports',
  },
  healthcare: {
    icon: HeartPulse,
    gradient: 'from-rose-500 via-pink-500 to-red-600',
    glow: 'shadow-rose-500/35',
    tagline: 'Patients, encounters & clinical logs',
  },
  education: {
    icon: GraduationCap,
    gradient: 'from-indigo-500 via-blue-500 to-sky-500',
    glow: 'shadow-blue-500/30',
    tagline: 'Courses, rosters & grading',
  },
  grants: {
    icon: HeartHandshake,
    gradient: 'from-emerald-400 via-teal-500 to-sky-600',
    glow: 'shadow-teal-500/30',
    tagline: 'Restricted funds & disbursements',
  },
  marketplace: {
    icon: Store,
    gradient: 'from-orange-500 via-pink-500 to-purple-600',
    glow: 'shadow-pink-500/30',
    tagline: 'Install extensions & packages',
  },
  saas: {
    icon: Cloud,
    gradient: 'from-sky-400 via-indigo-500 to-purple-600',
    glow: 'shadow-indigo-500/30',
    tagline: 'Tenants, snapshots & suspensions',
  },
  portal: {
    icon: ExternalLink,
    gradient: 'from-teal-400 via-cyan-500 to-blue-600',
    glow: 'shadow-cyan-500/30',
    tagline: 'Self-service customer & vendor hub',
  },
  'iam-users': {
    icon: UserCheck,
    gradient: 'from-indigo-500 via-blue-600 to-violet-600',
    glow: 'shadow-indigo-500/30',
    tagline: 'Directory, MFA & access policies',
  },
  'iam-roles': {
    icon: Shield,
    gradient: 'from-violet-500 via-purple-600 to-fuchsia-600',
    glow: 'shadow-purple-500/30',
    tagline: 'RBAC inheritance & simulator',
  },
  'core-iam': {
    icon: ShieldCheck,
    gradient: 'from-indigo-500 via-violet-600 to-purple-700',
    glow: 'shadow-indigo-500/30',
    tagline: 'Identity, roles & policy simulator',
  },
  'audit-logs': {
    icon: ScrollText,
    gradient: 'from-emerald-500 via-teal-600 to-slate-700',
    glow: 'shadow-teal-500/30',
    tagline: 'Hash-chained compliance ledger',
  },
  'core-audit': {
    icon: FileCheck,
    gradient: 'from-emerald-500 via-teal-600 to-slate-700',
    glow: 'shadow-teal-500/30',
    tagline: 'Immutable tamper-evident audit trail',
  },
  webhooks: {
    icon: Webhook,
    gradient: 'from-cyan-500 via-blue-600 to-indigo-700',
    glow: 'shadow-blue-500/30',
    tagline: 'Signed outbound events & rotation',
  },
  'data-import': {
    icon: Upload,
    gradient: 'from-amber-400 via-orange-500 to-pink-500',
    glow: 'shadow-orange-500/30',
    tagline: 'CSV preview, dedupe & report export',
  },
  modules: {
    icon: Blocks,
    gradient: 'from-indigo-500 via-purple-500 to-pink-500',
    glow: 'shadow-purple-500/30',
    tagline: 'Enable, configure & manage apps',
  },
  'core-platform': {
    icon: Layers,
    gradient: 'from-indigo-500 via-blue-600 to-cyan-500',
    glow: 'shadow-indigo-500/30',
    tagline: 'Core workspace & multi-company OS',
  },
  settings: {
    icon: Settings,
    gradient: 'from-slate-500 via-slate-600 to-slate-800',
    glow: 'shadow-slate-500/25',
    tagline: 'Workspace, security & SSO config',
  },
};

const ICON_FALLBACK: Record<string, LucideIcon> = {
  'layout-dashboard': LayoutDashboard,
  blocks: Blocks,
  settings: Settings,
  users: Users,
  shield: Shield,
  'shield-check': ShieldCheck,
  'scroll-text': ScrollText,
  'file-check': FileCheck,
  webhook: Webhook,
  building: Building2,
  'heart-pulse': HeartPulse,
  'graduation-cap': GraduationCap,
  landmark: Landmark,
  layers: Layers,
  sparkles: Sparkles,
  'app-window': AppWindow,
  cpu: Cpu,
  'messages-square': MessagesSquare,
  contact: Contact,
  target: Target,
  upload: Upload,
  'file-text': FileText,
  'shopping-bag': ShoppingBag,
  receipt: Receipt,
  truck: Truck,
  'life-buoy': LifeBuoy,
  warehouse: Warehouse,
  factory: Factory,
  megaphone: Megaphone,
  store: Store,
  banknote: Banknote,
  'external-link': ExternalLink,
  package: Package,
  'folder-kanban': FolderKanban,
  'bar-chart-3': BarChart3,
  cloud: Cloud,
  'shopping-cart': ShoppingCart,
  globe: Globe,
  'git-branch': GitBranch,
};

export function getAppVisualMeta(key?: string, fallbackIcon?: string): AppVisualMeta {
  const normalized = (key || '').toLowerCase().replace(/^\//, '');
  if (APP_THEME_MAP[normalized]) {
    return APP_THEME_MAP[normalized];
  }
  const iconComp = (fallbackIcon && ICON_FALLBACK[fallbackIcon]) || Blocks;
  return {
    icon: iconComp,
    gradient: 'from-indigo-500 via-blue-500 to-cyan-500',
    glow: 'shadow-indigo-500/25',
    tagline: 'FunaOS modular business app',
  };
}

export function AppIcon({
  appKey,
  iconName,
  size = 'sm',
  className,
}: {
  appKey?: string;
  iconName?: string;
  size?: 'xs' | 'sm' | 'md' | 'lg';
  className?: string;
}) {
  const meta = getAppVisualMeta(appKey, iconName);
  const Icon = meta.icon;

  const sizeClasses = {
    xs: 'h-6 w-6 rounded-lg',
    sm: 'h-7 w-7 rounded-[9px]',
    md: 'h-10 w-10 rounded-xl',
    lg: 'h-12 w-12 rounded-2xl',
  }[size];

  const iconSizeClasses = {
    xs: 'h-3.5 w-3.5',
    sm: 'h-4 w-4',
    md: 'h-5 w-5',
    lg: 'h-6 w-6',
  }[size];

  return (
    <span
      className={cn(
        'liquid-squircle inline-flex shrink-0 items-center justify-center bg-gradient-to-br text-white transition-transform duration-200',
        meta.gradient,
        meta.glow,
        sizeClasses,
        className,
      )}
    >
      <Icon className={cn('relative z-10 drop-shadow-xs', iconSizeClasses)} />
    </span>
  );
}

export function NavIcon({ name, appKey, className }: { name: string; appKey?: string; className?: string }) {
  const meta = getAppVisualMeta(appKey, name);
  const Icon = meta.icon;
  return <Icon className={className} />;
}
