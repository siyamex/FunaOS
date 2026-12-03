import * as React from 'react';
import { cn } from '@/lib/utils';

export function Card({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) {
  return (
    <div
      className={cn(
        'liquid-glass rounded-2xl transition-all duration-200',
        className,
      )}
      {...props}
    />
  );
}
