import * as React from 'react';
import { cn } from '@/lib/utils';

const badgeStyles: Record<string, string> = {
  neutral: 'bg-white/70 text-slate-700 border-white/85 shadow-[inset_0_1px_0_rgba(255,255,255,0.9)]',
  success: 'bg-emerald-500/12 text-emerald-800 border-emerald-300/60',
  warning: 'bg-amber-500/12 text-amber-800 border-amber-300/60',
  danger: 'bg-rose-500/12 text-rose-800 border-rose-300/60',
  info: 'bg-indigo-500/12 text-indigo-800 border-indigo-300/60',
};

export function Badge({
  children,
  variant = 'neutral',
  className,
}: {
  children: React.ReactNode;
  variant?: keyof typeof badgeStyles;
  className?: string;
}) {
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium backdrop-blur-md',
        badgeStyles[variant] || badgeStyles.neutral,
        className,
      )}
    >
      {children}
    </span>
  );
}
