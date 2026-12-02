import {
  Blocks,
  Building2,
  FileCheck,
  GraduationCap,
  HeartPulse,
  Landmark,
  LayoutDashboard,
  ScrollText,
  Settings,
  Shield,
  ShieldCheck,
  Users,
  Webhook,
  type LucideIcon,
} from 'lucide-react';

const ICON_MAP: Record<string, LucideIcon> = {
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
};

export function NavIcon({ name, className }: { name: string; className?: string }) {
  const Icon = ICON_MAP[name] || Blocks;
  return <Icon className={className} />;
}
