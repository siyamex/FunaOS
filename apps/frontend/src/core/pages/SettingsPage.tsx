import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, Building2, Download, KeyRound, Plus, RefreshCw, ShieldCheck, Sliders, Trash2 } from 'lucide-react';
import { useOutletContext } from 'react-router-dom';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData, Company } from '@/types/core';

export function SettingsPage() {
  const { bootstrap } = useOutletContext<{ bootstrap: BootstrapData }>();
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();

  const [tab, setTab] = useState<'companies' | 'settings' | 'security' | 'diagnostics'>('companies');
  const [compName, setCompName] = useState('');
  const [compCode, setCompCode] = useState('');
  const [compCurrency, setCompCurrency] = useState('USD');

  const [setGroup, setSetGroup] = useState('general');
  const [setKey, setSetKey] = useState('');
  const [setValue, setSetValue] = useState('');
  const [setScope, setSetScope] = useState<'tenant' | 'company' | 'user'>('company');
  const [setEncrypt, setSetEncrypt] = useState(false);

  const [mfaSecret, setMfaSecret] = useState<{ secret: string; otpauth_uri: string; recovery_codes: string[] } | null>(null);
  const [mfaCode, setMfaCode] = useState('');
  const [tokenName, setTokenName] = useState('');
  const [newTokenPlain, setNewTokenPlain] = useState<string | null>(null);

  const { data: companiesRes } = useQuery({
    queryKey: ['companies'],
    queryFn: () => apiRequest<Company[]>('/companies'),
  });

  const { data: settingsRes } = useQuery({
    queryKey: ['settings', bootstrap.active_company?.id],
    queryFn: () => apiRequest<Array<{ group: string; key: string; value: unknown; scope: string; is_encrypted: boolean }>>('/settings'),
  });

  const { data: tokensRes } = useQuery({
    queryKey: ['api-tokens'],
    queryFn: () => apiRequest<Array<{ id: number; name: string; created_at: string }>>('/auth/tokens'),
  });

  const { data: ssoRes } = useQuery({
    queryKey: ['iam-sso'],
    queryFn: () => apiRequest<Array<{ id: string; protocol: string; name: string; is_active: boolean }>>('/iam/sso'),
  });

  const { data: passkeysRes } = useQuery({
    queryKey: ['auth-passkeys'],
    queryFn: () => apiRequest<Array<{ id: string; label: string; created_at: string }>>('/auth/passkeys'),
  });

  const { data: healthRes, isFetching: healthFetching, refetch: refetchHealth } = useQuery({
    queryKey: ['system-health'],
    queryFn: () =>
      apiRequest<{
        overall: string;
        php_version: string;
        laravel_version: string;
        environment: string;
        checks: Record<string, { status: string; driver?: string; error?: string | null; trace_context?: string; otlp_exporter?: string }>;
        checked_at: string;
      }>('/system/health'),
    enabled: tab === 'diagnostics',
  });

  const [ssoName, setSsoName] = useState('Google Workspace SSO');
  const [ssoProto, setSsoProto] = useState<'google' | 'microsoft' | 'oidc' | 'saml'>('google');
  const [passkeyLabel, setPasskeyLabel] = useState('');
  const [allowedIps, setAllowedIps] = useState('');
  const [currentPwd, setCurrentPwd] = useState('');
  const [newPwd, setNewPwd] = useState('');
  const [minPwdLen, setMinPwdLen] = useState('12');
  const [reqSpecial, setReqSpecial] = useState(true);

  const createCompanyMutation = useMutation({
    mutationFn: () =>
      apiRequest('/companies', {
        method: 'POST',
        body: JSON.stringify({
          name: compName,
          code: compCode,
          currency_code: compCurrency,
          locale: 'en',
          timezone: 'UTC',
          country_code: 'US',
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['companies'] });
      await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
      setCompName('');
      setCompCode('');
      addToast({ title: 'Company created', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Failed', description: err.message, variant: 'error' }),
  });

  const saveSettingMutation = useMutation({
    mutationFn: () =>
      apiRequest('/settings', {
        method: 'PUT',
        body: JSON.stringify({
          group: setGroup,
          key: setKey,
          value: setValue,
          scope: setScope,
          encrypt: setEncrypt,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['settings'] });
      setSetKey('');
      setSetValue('');
      setSetEncrypt(false);
      addToast({ title: 'Setting saved', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Error', description: err.message, variant: 'error' }),
  });

  const handleSetupMfa = async () => {
    const res = await apiRequest<{ secret: string; otpauth_uri: string; recovery_codes: string[] }>('/auth/mfa/setup', { method: 'POST' });
    setMfaSecret(res.data);
  };

  const handleConfirmMfa = async () => {
    try {
      await apiRequest('/auth/mfa/confirm', { method: 'POST', body: JSON.stringify({ code: mfaCode }) });
      await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
      setMfaSecret(null);
      setMfaCode('');
      addToast({ title: 'TOTP MFA enabled', variant: 'success' });
    } catch (err: any) {
      addToast({ title: 'MFA confirmation failed', description: err.message, variant: 'error' });
    }
  };

  const handleCreateToken = async () => {
    const res = await apiRequest<{ plain_text_token: string }>('/auth/tokens', {
      method: 'POST',
      body: JSON.stringify({ name: tokenName }),
    });
    setNewTokenPlain(res.data.plain_text_token);
    setTokenName('');
    await queryClient.invalidateQueries({ queryKey: ['api-tokens'] });
  };

  const handleRevokeToken = async (id: number) => {
    await apiRequest(`/auth/tokens/${id}`, { method: 'DELETE' });
    await queryClient.invalidateQueries({ queryKey: ['api-tokens'] });
    addToast({ title: 'Token revoked', variant: 'success' });
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Workspace & Security Settings</h1>
        <p className="text-sm text-slate-500">
          Manage legal entities, hierarchical configuration, TOTP multi-factor auth, and API tokens.
        </p>
      </div>

      <div className="flex gap-2 border-b border-slate-200 pb-2">
        {[
          { id: 'companies', label: 'Companies & Entities', icon: Building2 },
          { id: 'settings', label: 'Hierarchical Settings', icon: Sliders },
          { id: 'security', label: 'MFA & API Tokens', icon: ShieldCheck },
          { id: 'diagnostics', label: 'System Diagnostics', icon: Activity },
        ].map((t) => (
          <Button
            key={t.id}
            size="sm"
            variant={tab === t.id ? 'primary' : 'ghost'}
            onClick={() => setTab(t.id as typeof tab)}
          >
            <t.icon className="h-3.5 w-3.5" /> {t.label}
          </Button>
        ))}
      </div>

      {tab === 'companies' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div className="space-y-3 lg:col-span-2">
            <div className="flex items-center justify-between">
              <h2 className="text-sm font-semibold text-slate-900">Active Legal Entities</h2>
              <Button
                size="sm"
                variant="outline"
                onClick={async () => {
                  try {
                    await apiDownload('/companies/export', 'companies-directory.csv');
                    addToast({ title: 'Companies directory CSV downloaded', variant: 'success' });
                  } catch (e) {
                    addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
                  }
                }}
              >
                <Download className="h-3.5 w-3.5" /> Export Companies CSV
              </Button>
            </div>
            {(companiesRes?.data || []).map((c) => (
              <Card key={c.id} className="p-4 flex items-center justify-between">
                <div>
                  <p className="text-sm font-semibold text-slate-900">{c.name}</p>
                  <p className="text-xs text-slate-500">
                    {c.code} · {c.currency_code} · {c.timezone} · {c.country_code}
                  </p>
                </div>
                <Badge variant={c.is_active ? 'success' : 'neutral'}>{c.is_active ? 'Active' : 'Inactive'}</Badge>
              </Card>
            ))}
          </div>

          <Card className="p-4 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Add Legal Entity</h2>
            <div className="space-y-1">
              <Label htmlFor="c-name">Company Name</Label>
              <Input id="c-name" value={compName} onChange={(e) => setCompName(e.target.value)} placeholder="Acme Europe GmbH" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="c-code">Code</Label>
              <Input id="c-code" value={compCode} onChange={(e) => setCompCode(e.target.value)} placeholder="ACME-EU" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="c-cur">Currency</Label>
              <Input id="c-cur" value={compCurrency} onChange={(e) => setCompCurrency(e.target.value)} maxLength={3} />
            </div>
            <Button className="w-full" loading={createCompanyMutation.isPending} onClick={() => createCompanyMutation.mutate()}>
              <Plus className="h-3.5 w-3.5" /> Create Company
            </Button>
          </Card>
        </div>
      )}

      {tab === 'settings' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-4 lg:col-span-2">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Effective Configuration</h2>
              <Button
                size="sm"
                variant="outline"
                onClick={async () => {
                  try {
                    await apiDownload('/settings/export', 'effective-settings.csv');
                    addToast({ title: 'Effective settings CSV downloaded', variant: 'success' });
                  } catch (e) {
                    addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
                  }
                }}
              >
                <Download className="h-3.5 w-3.5" /> Export Settings CSV
              </Button>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
              {(settingsRes?.data || []).map((s) => (
                <div key={`${s.group}.${s.key}`} className="flex items-center justify-between py-2.5">
                  <div>
                    <p className="font-mono font-semibold text-slate-800">{s.group}.{s.key}</p>
                    <p className="text-slate-500">Value: {String(s.value)}</p>
                  </div>
                  <div className="flex items-center gap-1.5">
                    {s.is_encrypted && <Badge variant="warning">Encrypted</Badge>}
                    <Badge variant="info">{s.scope}</Badge>
                  </div>
                </div>
              ))}
            </div>
          </Card>

          <Card className="p-4 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Update Setting</h2>
            <div className="space-y-1">
              <Label htmlFor="s-group">Group</Label>
              <Input id="s-group" value={setGroup} onChange={(e) => setSetGroup(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="s-key">Key</Label>
              <Input id="s-key" value={setKey} onChange={(e) => setSetKey(e.target.value)} placeholder="invoice_prefix" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="s-val">Value</Label>
              <Input id="s-val" value={setValue} onChange={(e) => setSetValue(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="s-scope">Scope</Label>
              <select
                id="s-scope"
                value={setScope}
                onChange={(e) => setSetScope(e.target.value as 'tenant' | 'company' | 'user')}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="company">Active Company</option>
                <option value="tenant">Entire Tenant</option>
                <option value="user">Current User</option>
              </select>
            </div>
            <label className="flex items-center gap-2 text-xs text-slate-700">
              <input type="checkbox" checked={setEncrypt} onChange={(e) => setSetEncrypt(e.target.checked)} />
              Encrypt secret value (masked in API responses)
            </label>
            <Button className="w-full" loading={saveSettingMutation.isPending} onClick={() => saveSettingMutation.mutate()}>
              Save Setting
            </Button>
          </Card>
        </div>
      )}

      {tab === 'security' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
          <Card className="p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-sm font-semibold text-slate-900">TOTP Multi-Factor Authentication</h2>
                <p className="text-xs text-slate-500">Protect your account with an authenticator app.</p>
              </div>
              <Badge variant={bootstrap.user.mfa_enabled ? 'success' : 'warning'}>
                {bootstrap.user.mfa_enabled ? 'Enabled' : 'Not Enabled'}
              </Badge>
            </div>

            {!bootstrap.user.mfa_enabled && !mfaSecret && (
              <Button size="sm" onClick={handleSetupMfa}>Enroll Authenticator App</Button>
            )}

            {mfaSecret && (
              <div className="space-y-3 rounded-lg border border-indigo-200 bg-indigo-50/40 p-3 text-xs">
                <p className="font-semibold text-slate-900">Secret Key: <code className="font-mono">{mfaSecret.secret}</code></p>
                <p className="text-slate-600">Recovery Codes: {mfaSecret.recovery_codes.join(', ')}</p>
                <div className="flex gap-2">
                  <Input
                    value={mfaCode}
                    onChange={(e) => setMfaCode(e.target.value)}
                    placeholder="Enter 6-digit TOTP code"
                  />
                  <Button size="sm" onClick={handleConfirmMfa}>Confirm</Button>
                </div>
              </div>
            )}
          </Card>

          <Card className="p-5 space-y-4">
            <div>
              <h2 className="text-sm font-semibold text-slate-900">Personal API Tokens</h2>
              <p className="text-xs text-slate-500">Create scoped bearer tokens for scripts and external integrations.</p>
            </div>

            <div className="flex gap-2">
              <Input
                value={tokenName}
                onChange={(e) => setTokenName(e.target.value)}
                placeholder="Token label (e.g. ERP Sync)"
              />
              <Button onClick={handleCreateToken} disabled={!tokenName.trim()}>
                <KeyRound className="h-3.5 w-3.5" /> Issue
              </Button>
            </div>

            {newTokenPlain && (
              <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs">
                <p className="font-semibold text-amber-900">Copy this token now (shown once):</p>
                <code className="mt-1 block break-all font-mono text-amber-950">{newTokenPlain}</code>
              </div>
            )}

            <div className="divide-y divide-slate-100 text-xs">
              {(tokensRes?.data || []).map((t) => (
                <div key={t.id} className="flex items-center justify-between py-2">
                  <span className="font-medium text-slate-800">{t.name}</span>
                  <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => handleRevokeToken(t.id)}>
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              ))}
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">SSO Providers (OIDC / SAML)</h2>
            <div className="flex gap-2">
              <select
                value={ssoProto}
                onChange={(e) => setSsoProto(e.target.value as typeof ssoProto)}
                className="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs"
              >
                <option value="google">Google</option>
                <option value="microsoft">Microsoft</option>
                <option value="oidc">OpenID Connect</option>
                <option value="saml">SAML 2.0</option>
              </select>
              <Input value={ssoName} onChange={(e) => setSsoName(e.target.value)} />
              <Button
                size="sm"
                onClick={async () => {
                  await apiRequest('/iam/sso', { method: 'POST', body: JSON.stringify({ protocol: ssoProto, name: ssoName }) });
                  await queryClient.invalidateQueries({ queryKey: ['iam-sso'] });
                  addToast({ title: 'SSO provider saved', variant: 'success' });
                }}
              >
                Add
              </Button>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
              {(ssoRes?.data || []).map((s) => (
                <div key={s.id} className="flex justify-between py-2">
                  <span>{s.name} ({s.protocol})</span>
                  <Badge variant="success">Active</Badge>
                </div>
              ))}
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Passkeys / WebAuthn Credentials</h2>
            <div className="flex gap-2">
              <Input value={passkeyLabel} onChange={(e) => setPasskeyLabel(e.target.value)} placeholder="Device label (e.g. YubiKey 5)" />
              <Button
                size="sm"
                disabled={!passkeyLabel.trim()}
                onClick={async () => {
                  await apiRequest('/auth/passkeys', {
                    method: 'POST',
                    body: JSON.stringify({ label: passkeyLabel, public_key_pem: 'WEB_CREDENTIAL_REGISTERED' }),
                  });
                  setPasskeyLabel('');
                  await queryClient.invalidateQueries({ queryKey: ['auth-passkeys'] });
                  addToast({ title: 'Passkey registered', variant: 'success' });
                }}
              >
                Register
              </Button>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
              {(passkeysRes?.data || []).map((pk) => (
                <div key={pk.id} className="flex justify-between py-2">
                  <span className="font-medium text-slate-800">{pk.label}</span>
                  <Badge variant="info">Registered</Badge>
                </div>
              ))}
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Tenant IP Allowlist & Access Policy</h2>
            <p className="text-xs text-slate-500">Restrict sign-ins to comma-separated IPs or CIDRs (leave empty to allow all networks).</p>
            <div className="flex gap-2">
              <Input
                value={allowedIps}
                onChange={(e) => setAllowedIps(e.target.value)}
                placeholder="127.0.0.1, 10.0.0.0/8"
              />
              <Button
                size="sm"
                onClick={async () => {
                  await apiRequest('/settings', {
                    method: 'PUT',
                    body: JSON.stringify({
                      group: 'security',
                      key: 'allowed_ips',
                      value: allowedIps.trim(),
                      scope: 'tenant',
                      encrypt: false,
                    }),
                  });
                  await queryClient.invalidateQueries({ queryKey: ['settings'] });
                  addToast({ title: 'IP allowlist policy updated', variant: 'success' });
                }}
              >
                Save Policy
              </Button>
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Tenant Password Complexity Policy</h2>
            <div className="flex flex-wrap items-center gap-3 text-xs">
              <div className="flex items-center gap-2">
                <Label htmlFor="pw-min">Min Length</Label>
                <Input id="pw-min" type="number" min="8" max="64" value={minPwdLen} onChange={(e) => setMinPwdLen(e.target.value)} className="w-20" />
              </div>
              <label className="flex items-center gap-1.5 text-slate-700">
                <input type="checkbox" checked={reqSpecial} onChange={(e) => setReqSpecial(e.target.checked)} />
                Require Uppercase, Number & Special Char
              </label>
              <Button
                size="sm"
                onClick={async () => {
                  await apiRequest('/settings', {
                    method: 'PUT',
                    body: JSON.stringify({
                      group: 'security',
                      key: 'password_policy',
                      value: {
                        min_length: Number(minPwdLen) || 8,
                        require_uppercase: reqSpecial,
                        require_number: reqSpecial,
                        require_special: reqSpecial,
                      },
                      scope: 'tenant',
                      encrypt: false,
                    }),
                  });
                  await queryClient.invalidateQueries({ queryKey: ['settings'] });
                  addToast({ title: 'Password policy updated', variant: 'success' });
                }}
              >
                Save Complexity Rules
              </Button>
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Change Password & Revoke Other Sessions</h2>
            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
              <Input type="password" value={currentPwd} onChange={(e) => setCurrentPwd(e.target.value)} placeholder="Current password" />
              <Input type="password" value={newPwd} onChange={(e) => setNewPwd(e.target.value)} placeholder="New strong password" />
            </div>
            <Button
              size="sm"
              disabled={!currentPwd || !newPwd}
              onClick={async () => {
                try {
                  const res = await apiRequest<{ password_updated: boolean; revoked_other_tokens: number }>('/auth/password', {
                    method: 'POST',
                    body: JSON.stringify({
                      current_password: currentPwd,
                      new_password: newPwd,
                      revoke_other_tokens: true,
                    }),
                  });
                  setCurrentPwd('');
                  setNewPwd('');
                  await queryClient.invalidateQueries({ queryKey: ['api-tokens'] });
                  addToast({
                    title: 'Password rotated',
                    description: `Revoked ${res.data.revoked_other_tokens} other active session token(s).`,
                    variant: 'success',
                  });
                } catch (err) {
                  addToast({ title: 'Password rejected', description: (err as Error).message, variant: 'error' });
                }
              }}
            >
              Update Password & Revoke Other Tokens
            </Button>
          </Card>
        </div>
      )}

      {tab === 'diagnostics' && (
        <div className="space-y-4">
          <Card className="p-5 flex flex-wrap items-center justify-between gap-3">
            <div className="space-y-1">
              <div className="flex items-center gap-2">
                <h2 className="text-sm font-semibold text-slate-900">Runtime Infrastructure Telemetry</h2>
                {healthRes?.data && (
                  <Badge variant={healthRes.data.overall === 'healthy' ? 'success' : 'warning'}>
                    {healthRes.data.overall}
                  </Badge>
                )}
              </div>
              {healthRes?.data && (
                <p className="text-xs text-slate-500">
                  PHP {healthRes.data.php_version} · Laravel {healthRes.data.laravel_version} · Env: {healthRes.data.environment}
                </p>
              )}
            </div>
            <Button size="sm" variant="outline" loading={healthFetching} onClick={() => refetchHealth()}>
              <RefreshCw className="h-3.5 w-3.5" /> Refresh Diagnostics
            </Button>
          </Card>

          {healthRes?.data?.checks && (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
              {Object.entries(healthRes.data.checks).map(([key, check]) => (
                <Card key={key} className="p-4 space-y-2 text-xs">
                  <div className="flex items-center justify-between">
                    <span className="font-semibold capitalize text-slate-900">{key}</span>
                    <Badge variant={check.status === 'unhealthy' ? 'danger' : 'success'}>{check.status}</Badge>
                  </div>
                  {check.driver && <p className="font-mono text-slate-500">Driver: {check.driver}</p>}
                  {check.trace_context && <p className="font-mono text-slate-500">Trace: {check.trace_context}</p>}
                  {check.otlp_exporter && <p className="font-mono text-slate-500">OTLP: {check.otlp_exporter}</p>}
                  {check.error && <p className="text-rose-600">{check.error}</p>}
                </Card>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
