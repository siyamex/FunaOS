import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const buttonVariants = cva(
  'inline-flex items-center justify-center gap-2 rounded-xl text-sm font-medium transition-all duration-150 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/70 focus-visible:ring-offset-1 disabled:pointer-events-none disabled:opacity-50 cursor-pointer',
  {
    variants: {
      variant: {
        primary:
          'bg-gradient-to-b from-indigo-500 to-indigo-600 text-white shadow-[0_6px_16px_-4px_rgba(79,70,229,0.45),inset_0_1px_0_rgba(255,255,255,0.35)] hover:from-indigo-500 hover:to-indigo-700',
        secondary:
          'border border-white/80 bg-white/75 backdrop-blur-md text-slate-800 shadow-[0_2px_8px_rgba(15,23,42,0.05),inset_0_1px_0_rgba(255,255,255,0.9)] hover:bg-white/95',
        outline:
          'border border-white/85 bg-white/55 backdrop-blur-md text-slate-700 shadow-[inset_0_1px_0_rgba(255,255,255,0.85)] hover:bg-white/85 hover:text-slate-900',
        ghost:
          'text-slate-600 hover:bg-white/65 hover:text-slate-900 hover:backdrop-blur-md',
        danger:
          'bg-gradient-to-b from-rose-500 to-rose-600 text-white shadow-[0_6px_16px_-4px_rgba(225,29,72,0.4),inset_0_1px_0_rgba(255,255,255,0.3)] hover:to-rose-700',
      },
      size: {
        sm: 'h-8 px-3 text-xs rounded-lg',
        md: 'h-9 px-4',
        lg: 'h-10 px-5',
        icon: 'h-9 w-9',
      },
    },
    defaultVariants: {
      variant: 'primary',
      size: 'md',
    },
  },
);

export interface ButtonProps
  extends React.ButtonHTMLAttributes<HTMLButtonElement>,
    VariantProps<typeof buttonVariants> {
  loading?: boolean;
}

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant, size, loading, children, disabled, ...props }, ref) => (
    <button
      ref={ref}
      disabled={disabled || loading}
      className={cn(buttonVariants({ variant, size }), className)}
      {...props}
    >
      {loading && (
        <span className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-t-transparent" />
      )}
      {children}
    </button>
  ),
);
Button.displayName = 'Button';
