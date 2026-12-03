import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Pencil, Play, Plus, Shield } from 'lucide-react';
import { useOutletContext } from 'react-router-dom';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData } from '@/types/core';

interface RoleDto {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  is_system: boolean;
  parent_role: { id: string; name: string; slug: string } | null;
  permissions: Array<{ key: string; module_slug: string }>;
}

interface SimulationResult {
  roles: Array<{ assigned_role: string; inheritance_chain: string[] }>;
  overrides: Array<{ permission: string; effect: string; reason: string | null }>;
  permission_keys: string[];
  catalog: Array<{
    key: string;
    module_slug: string;
    description: string;
    allowed: boolean;
    effective_scope: string | null;
    sources: string[];
  }>;
  visible_navigation: Array<{ label: string; path: string }>;
}

export function IamRolesPage() {
  const { bootstrap } = useOutletContext<{ bootstrap: BootstrapData }>();
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();

  const [createOpen, setCreateOpen] = useState(false);
  const [roleName, setRoleName] = useState('');
  const [roleDesc, setRoleDesc] = useState('');
  const [parentRoleId, setParentRoleId] = useState('');
  const [selectedPerms, setSelectedPerms] = useState<string[]>(['core.dashboard.view']);
  const [permScope, setPermScope] = useState<'own' | 'department' | 'company' | 'all'>('company');
  const [editingRole, setEditingRole] = useState<RoleDto | null>(null);

  const [simUserId, setSimUserId] = useState(bootstrap.user.id);
  const [simCompanyId, setSimCompanyId] = useState(bootstrap.active_company?.id || '');
  const [simResult, setSimResult] = useState<SimulationResult | null>(null);

  const { data: rolesRes } = useQuery({
    queryKey: ['iam-roles'],
    queryFn: () => apiRequest<RoleDto[]>('/iam/roles'),
  });

  const { data: permsRes } = useQuery({
    queryKey: ['iam-permissions'],
    queryFn: () => apiRequest<Array<{ key: string; module_slug: string; description: string }>>('/iam/permissions'),
  });

  const { data: usersRes } = useQuery({
    queryKey: ['iam-users'],
    queryFn: () => apiRequest<Array<{ id: string; name: string; email: string }>>('/iam/users'),
  });

  const saveRoleMutation = useMutation({
    mutationFn: () =>
      editingRole
        ? apiRequest(`/iam/roles/${editingRole.id}`, {
            method: 'PATCH',
            body: JSON.stringify({
              name: roleName,
              description: roleDesc,
              parent_role_id: parentRoleId || null,
              permissions: selectedPerms.map((key) => ({ key, scope: permScope })),
            }),
          })
        : apiRequest('/iam/roles', {
            method: 'POST',
            body: JSON.stringify({
              name: roleName,
              description: roleDesc,
              parent_role_id: parentRoleId || null,
              permissions: selectedPerms.map((key) => ({ key, scope: permScope })),
            }),
          }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['iam-roles'] });
      setCreateOpen(false);
      setEditingRole(null);
      setRoleName('');
      setRoleDesc('');
      addToast({ title: editingRole ? 'Role updated' : 'Role created', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Failed to save role', description: err.message, variant: 'error' }),
  });

  const simulateMutation = useMutation({
    mutationFn: () =>
      apiRequest<SimulationResult>('/iam/simulate', {
        method: 'POST',
        body: JSON.stringify({ user_id: simUserId, company_id: simCompanyId || null }),
      }),
    onSuccess: (res) => setSimResult(res.data),
    onError: (err: Error) => addToast({ title: 'Simulation failed', description: err.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Roles, Inheritance & Permission Simulator</h1>
          <p className="text-sm text-slate-500">
            Configure hierarchical RBAC roles and preview exact effective permissions for any user and company.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            onClick={async () => {
              try {
                await apiDownload('/iam/roles/export', 'iam-roles-matrix.csv');
                addToast({ title: 'Roles matrix CSV downloaded', variant: 'success' });
              } catch (e) {
                addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
              }
            }}
          >
            <Download className="h-4 w-4" /> Export Roles CSV
          </Button>
          <Button
            onClick={() => {
              setEditingRole(null);
              setRoleName('');
              setRoleDesc('');
              setParentRoleId('');
              setSelectedPerms(['core.dashboard.view']);
              setPermScope('company');
              setCreateOpen(true);
            }}
          >
            <Plus className="h-4 w-4" /> New Role
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Roles List */}
        <div className="space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">Defined Roles</h2>
          {(rolesRes?.data || []).map((role) => (
            <Card key={role.id} className="p-4">
              <div className="flex items-start justify-between gap-2">
                <div className="flex items-center gap-2">
                  <Shield className="h-4 w-4 text-indigo-600" />
                  <div>
                    <p className="text-sm font-semibold text-slate-900">{role.name}</p>
                    <p className="text-xs text-slate-500">
                      slug: <code>{role.slug}</code>
                      {role.parent_role && <> · inherits from <strong>{role.parent_role.name}</strong></>}
                    </p>
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={role.is_system ? 'info' : 'neutral'}>
                    {role.permissions.length} direct perms
                  </Badge>
                  {!role.is_system && (
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => {
                        setEditingRole(role);
                        setRoleName(role.name);
                        setRoleDesc(role.description || '');
                        setParentRoleId(role.parent_role?.id || '');
                        setSelectedPerms(role.permissions.map((p) => p.key));
                        setCreateOpen(true);
                      }}
                    >
                      <Pencil className="h-3.5 w-3.5" /> Edit
                    </Button>
                  )}
                </div>
              </div>
              {role.description && <p className="mt-2 text-xs text-slate-600">{role.description}</p>}
            </Card>
          ))}
        </div>

        {/* Permission Simulator */}
        <Card className="p-5 space-y-4">
          <div>
            <h2 className="text-sm font-semibold text-slate-900">Interactive Permission Simulator</h2>
            <p className="text-xs text-slate-500">
              Preview resolved inheritance, explicit overrides, scopes, and sidebar access before granting roles.
            </p>
          </div>

          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="sim-user">Target User</Label>
              <select
                id="sim-user"
                value={simUserId}
                onChange={(e) => setSimUserId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs"
              >
                {(usersRes?.data || []).map((u) => (
                  <option key={u.id} value={u.id}>{u.name} ({u.email})</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="sim-company">Company Context</Label>
              <select
                id="sim-company"
                value={simCompanyId}
                onChange={(e) => setSimCompanyId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs"
              >
                {bootstrap.companies.map((c) => (
                  <option key={c.id} value={c.id}>{c.name} ({c.code})</option>
                ))}
              </select>
            </div>
          </div>

          <Button onClick={() => simulateMutation.mutate()} loading={simulateMutation.isPending} className="w-full">
            <Play className="h-3.5 w-3.5" /> Run Permission Simulation
          </Button>

          {simResult && (
            <div className="space-y-3 border-t border-slate-100 pt-3 text-xs">
              <div>
                <p className="font-semibold text-slate-800">Visible Navigation ({simResult.visible_navigation.length})</p>
                <div className="mt-1 flex flex-wrap gap-1.5">
                  {simResult.visible_navigation.map((n) => (
                    <Badge key={n.path} variant="info">{n.label}</Badge>
                  ))}
                </div>
              </div>

              <div>
                <p className="font-semibold text-slate-800">Effective Permission Matrix</p>
                <div className="mt-1.5 max-h-64 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
                  {simResult.catalog.map((item) => (
                    <div key={item.key} className="flex items-center justify-between px-3 py-2">
                      <div>
                        <p className="font-mono font-medium text-slate-800">{item.key}</p>
                        {item.sources.length > 0 && (
                          <p className="text-[11px] text-slate-500">via {item.sources.join(', ')}</p>
                        )}
                      </div>
                      <Badge variant={item.allowed ? 'success' : 'neutral'}>
                        {item.allowed ? `Allow (${item.effective_scope})` : 'Denied'}
                      </Badge>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          )}
        </Card>
      </div>

      <Dialog open={createOpen} onOpenChange={(o) => { setCreateOpen(o); if (!o) setEditingRole(null); }}>
        <DialogContent title={editingRole ? `Edit Role — ${editingRole.name}` : 'Create Security Role'}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="r-name">Role Name</Label>
              <Input id="r-name" value={roleName} onChange={(e) => setRoleName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="r-desc">Description</Label>
              <Input id="r-desc" value={roleDesc} onChange={(e) => setRoleDesc(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="r-parent">Inherits From (Optional)</Label>
              <select
                id="r-parent"
                value={parentRoleId}
                onChange={(e) => setParentRoleId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="">No parent role</option>
                {(rolesRes?.data || []).map((r) => (
                  <option key={r.id} value={r.id}>{r.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="r-scope">Permission Data Scope</Label>
              <select
                id="r-scope"
                value={permScope}
                onChange={(e) => setPermScope(e.target.value as typeof permScope)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="own">Own Records</option>
                <option value="department">Department</option>
                <option value="company">Company Wide</option>
                <option value="all">All Tenant Companies</option>
              </select>
            </div>
            <div className="space-y-1">
              <Label>Direct Permissions</Label>
              <div className="max-h-48 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-2.5">
                {(permsRes?.data || []).map((p) => (
                  <label key={p.key} className="flex items-center gap-2 text-xs">
                    <input
                      type="checkbox"
                      checked={selectedPerms.includes(p.key)}
                      onChange={(e) =>
                        setSelectedPerms(
                          e.target.checked
                            ? [...selectedPerms, p.key]
                            : selectedPerms.filter((k) => k !== p.key),
                        )
                      }
                    />
                    <span className="font-mono">{p.key}</span>
                  </label>
                ))}
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => { setCreateOpen(false); setEditingRole(null); }}>Cancel</Button>
              <Button loading={saveRoleMutation.isPending} onClick={() => saveRoleMutation.mutate()}>
                {editingRole ? 'Save Role' : 'Create Role'}
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
