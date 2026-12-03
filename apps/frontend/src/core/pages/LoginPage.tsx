import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { ApiError, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

const loginSchema = z.object({
  email: z.string().email('Enter a valid email address'),
  password: z.string().min(1, 'Password is required'),
  mfa_code: z.string().optional(),
});

type LoginForm = z.infer<typeof loginSchema>;

export function LoginPage() {
  const navigate = useNavigate();
  const { setToken, setActiveCompanyId, addToast } = useAppStore();
  const [mfaRequired, setMfaRequired] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm<LoginForm>({
    resolver: zodResolver(loginSchema),
    defaultValues: { email: '', password: '', mfa_code: '' },
  });

  const onSubmit = async (values: LoginForm) => {
    setServerError(null);
    try {
      const res = await apiRequest<{
        token: string;
        user: { default_company_id: string | null; name: string };
      }>('/auth/login', {
        method: 'POST',
        body: JSON.stringify(values),
      });

      setToken(res.data.token);
      if (res.data.user.default_company_id) {
        setActiveCompanyId(res.data.user.default_company_id);
      }
      addToast({ title: `Welcome back, ${res.data.user.name}`, variant: 'success' });
      navigate('/');
    } catch (err) {
      if (err instanceof ApiError && err.code === 'MFA_REQUIRED') {
        setMfaRequired(true);
        setServerError('Enter your 6-digit authenticator code or recovery code.');
        return;
      }
      setServerError(err instanceof Error ? err.message : 'Unable to sign in.');
    }
  };

  const fillDemo = (email: string, password: string) => {
    setValue('email', email);
    setValue('password', password);
  };

  return (
    <div className="liquid-canvas flex min-h-screen items-center justify-center p-4">
      <div className="w-full max-w-md space-y-5">
        <div className="text-center">
          <div className="liquid-squircle mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 via-violet-600 to-cyan-500 text-2xl font-bold text-white shadow-indigo-500/35">
            <span className="relative z-10">F</span>
          </div>
          <h1 className="mt-4 text-2xl font-bold tracking-tight text-slate-900">Sign in to FunaOS</h1>
          <p className="mt-1 text-sm text-slate-500">Enterprise Operating System & Multi-Company Workspace</p>
        </div>

        <Card className="liquid-glass-elevated rounded-3xl p-7">
          <form noValidate onSubmit={handleSubmit(onSubmit)} className="space-y-4">
            {serverError && (
              <div className="rounded-xl border border-rose-200/80 bg-rose-50/80 px-3 py-2 text-xs font-medium text-rose-700 backdrop-blur-sm">
                {serverError}
              </div>
            )}

            <div className="space-y-1.5">
              <Label htmlFor="email">Work Email</Label>
              <Input id="email" type="email" placeholder="admin@funaos.local" {...register('email')} />
              {errors.email && <p className="text-xs text-rose-600">{errors.email.message}</p>}
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="password">Password</Label>
              <Input id="password" type="password" placeholder="••••••••" {...register('password')} />
              {errors.password && <p className="text-xs text-rose-600">{errors.password.message}</p>}
            </div>

            {mfaRequired && (
              <div className="space-y-1.5 rounded-xl border border-indigo-200/80 bg-indigo-50/60 p-3 backdrop-blur-sm">
                <Label htmlFor="mfa_code" className="flex items-center gap-1.5 text-indigo-900">
                  <ShieldCheck className="h-3.5 w-3.5" /> Authenticator / Recovery Code
                </Label>
                <Input id="mfa_code" placeholder="123456 or XXXX-XXXX" {...register('mfa_code')} />
              </div>
            )}

            <Button type="submit" className="w-full" loading={isSubmitting}>
              {mfaRequired ? 'Verify & Sign In' : 'Sign In'}
            </Button>
          </form>
        </Card>

        {import.meta.env.DEV && (
          <Card className="border-dashed p-4 text-xs text-slate-600">
            <p className="font-semibold text-slate-800">Development Seed Accounts</p>
            <div className="mt-2 flex flex-wrap gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => fillDemo('admin@funaos.local', 'Admin@123456')}
              >
                Use Super Admin
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => fillDemo('analyst@funaos.local', 'Analyst@123456')}
              >
                Use Compliance Auditor
              </Button>
            </div>
          </Card>
        )}
      </div>
    </div>
  );
}
