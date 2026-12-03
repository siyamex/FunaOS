import { useEffect } from 'react';
import { CheckCircle2, AlertCircle, Info, X } from 'lucide-react';
import { useAppStore } from '@/store/useAppStore';
import { cn } from '@/lib/utils';

export function ToastContainer() {
  const { toasts, removeToast } = useAppStore();

  useEffect(() => {
    if (toasts.length === 0) return;
    const timer = setTimeout(() => {
      removeToast(toasts[0].id);
    }, 4500);
    return () => clearTimeout(timer);
  }, [toasts, removeToast]);

  if (toasts.length === 0) return null;

  return (
    <div className="fixed bottom-4 right-4 z-[60] flex max-w-sm flex-col gap-2" aria-live="polite">
      {toasts.map((t) => (
        <div
          key={t.id}
          className={cn(
            'liquid-glass-elevated flex items-start gap-3 rounded-2xl p-3.5',
            t.variant === 'error' && 'border-rose-300/80',
            t.variant === 'success' && 'border-emerald-300/80',
            (!t.variant || t.variant === 'default') && 'border-white/85',
          )}
        >
          {t.variant === 'success' && <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />}
          {t.variant === 'error' && <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />}
          {(!t.variant || t.variant === 'default') && <Info className="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" />}
          <div className="flex-1 text-xs">
            <p className="font-semibold text-slate-900">{t.title}</p>
            {t.description && <p className="mt-0.5 text-slate-600">{t.description}</p>}
          </div>
          <button
            type="button"
            onClick={() => removeToast(t.id)}
            className="text-slate-400 hover:text-slate-700"
            aria-label="Dismiss notification"
          >
            <X className="h-3.5 w-3.5" />
          </button>
        </div>
      ))}
    </div>
  );
}
