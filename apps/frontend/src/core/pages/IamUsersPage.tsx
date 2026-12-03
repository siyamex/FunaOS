import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ColumnDef } from '@tanstack/react-table';
import { Download, Pencil, Plus, Shield, SlidersHorizontal } from 'lucide-react';
import { useOutletContext } from 'react-router-dom';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { DataTable } from '@/components/ui/DataTable';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData } from '@/types/core';

interface IamUserRow {
  id: string;
  name: string;
  email: string;
  status: string;
  locale?: string;
  timezone?: string;
  mfa_enabled: boolean;
  companies: Array<{ id: string; name: string; code: string }>;
  role_assignments: Array<{
    id: number;
    role_id: string;
    role_name: string;
    role_slug: string;
    company_id: string | null;
  }>;
}

interface RoleRow {
  id: string;
  name: string;
  slug: string;
}

interface PermissionRow {
  key: string;
  module_slug: string;
  description: string;
}

export function IamUsersPage() {
  const { bootstrap } = useOutletContext<{ bootstrap: BootstrapData }>();
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();

  const [createOpen, setCreateOpen] = useState(false);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [selectedCompanies, setSelectedCompanies] = useState<string[]>(
    bootstrap.active_company ? [bootstrap.active_company.id] : [],
  );
  const [selectedRoleId, setSelectedRoleId] = useState('');

  const [roleModalUser, setRoleModalUser] = useState<IamUserRow | null>(null);
  const [assignRoleIds, setAssignRoleIds] = useState<string[]>([]);
  const [assignCompanyId, setAssignCompanyId] = useState<string>('');

  const [overrideUser, setOverrideUser] = useState<IamUserRow | null>(null);
  const [overridePermKey, setOverridePermKey] = useState('core.audit.view');
  const [overrideEffect, setOverrideEffect] = useState<'allow' | 'deny' | 'clear'>('allow');
  const [overrideReason, setOverrideReason] = useState('');

  const [editUser, setEditUser] = useState<IamUserRow | null>(null);
  const [editName, setEditName] = useState('');
  const [editStatus, setEditStatus] = useState<'active' | 'disabled' | 'locked'>('active');
  const [editCompanies, setEditCompanies] = useState<string[]>([]);

  const { data: usersRes } = useQuery({
    queryKey: ['iam-users'],
    queryFn: () => apiRequest<IamUserRow[]>('/iam/users'),
  });

  const { data: rolesRes } = useQuery({
    queryKey: ['iam-roles'],
    queryFn: () => apiRequest<RoleRow[]>('/iam/roles'),
  });

  const { data: permsRes } = useQuery({
    queryKey: ['iam-permissions'],
    queryFn: () => apiRequest<PermissionRow[]>('/iam/permissions'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/iam/users', {
        method: 'POST',
        body: JSON.stringify({
          name,
          email,
          password,
          company_ids: selectedCompanies,
          role_id: selectedRoleId || null,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['iam-users'] });
      setCreateOpen(false);
      setName('');
      setEmail('');
      setPassword('');
      addToast({ title: 'User created', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Could not create user', description: err.message, variant: 'error' }),
  });

  const assignRoleMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/iam/users/${roleModalUser?.id}/roles`, {
        method: 'POST',
        body: JSON.stringify({
          role_ids: assignRoleIds,
          company_id: assignCompanyId || null,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['iam-users'] });
      setRoleModalUser(null);
      addToast({ title: 'User roles updated', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Role assignment failed', description: err.message, variant: 'error' }),
  });

  const overrideMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/iam/users/${overrideUser?.id}/overrides`, {
        method: 'POST',
        body: JSON.stringify({
          permission_key: overridePermKey,
          effect: overrideEffect,
          scope: 'company',
          company_id: bootstrap.active_company?.id || null,
          reason: overrideReason,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['iam-users'] });
      setOverrideUser(null);
      setOverrideReason('');
      addToast({ title: 'Permission override saved', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Override failed', description: err.message, variant: 'error' }),
  });

  const updateUserMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/iam/users/${editUser?.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          name: editName,
          status: editStatus,
          company_ids: editCompanies,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['iam-users'] });
      setEditUser(null);
      addToast({ title: 'User profile updated', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Update failed', description: err.message, variant: 'error' }),
  });

  const columns: ColumnDef<IamUserRow>[] = [
    {
      accessorKey: 'name',
      header: 'User',
      cell: ({ row }) => (
        <div>
          <p className="font-medium text-slate-900">{row.original.name}</p>
          <p className="text-xs text-slate-500">{row.original.email}</p>
        </div>
      ),
    },
    {
      id: 'companies',
      header: 'Companies',
      cell: ({ row }) => (
        <div className="flex flex-wrap gap-1">
          {row.original.companies.map((c) => (
            <Badge key={c.id}>{c.code}</Badge>
          ))}
        </div>
      ),
    },
    {
      id: 'roles',
      header: 'Assigned Roles',
      cell: ({ row }) => (
        <div className="flex flex-wrap gap-1">
          {row.original.role_assignments.map((r) => (
            <Badge key={r.id} variant="info">
              {r.role_name}
            </Badge>
          ))}
        </div>
      ),
    },
    {
      accessorKey: 'mfa_enabled',
      header: 'Security',
      cell: ({ row }) => (
        <div className="flex items-center gap-1.5">
          <Badge variant={row.original.status === 'active' ? 'success' : 'danger'}>
            {row.original.status}
          </Badge>
          {row.original.mfa_enabled && <Badge variant="success">MFA</Badge>}
        </div>
      ),
    },
    {
      id: 'actions',
      header: '',
      cell: ({ row }) => (
        <div className="flex justify-end gap-1">
          <Button
            size="sm"
            variant="ghost"
            onClick={() => {
              setEditUser(row.original);
              setEditName(row.original.name);
              setEditStatus((row.original.status as typeof editStatus) || 'active');
              setEditCompanies(row.original.companies.map((c) => c.id));
            }}
          >
            <Pencil className="h-3.5 w-3.5" /> Edit
          </Button>
          <Button
            size="sm"
            variant="outline"
            onClick={() => {
              setRoleModalUser(row.original);
              setAssignRoleIds(row.original.role_assignments.map((r) => r.role_id));
              setAssignCompanyId('');
            }}
          >
            <Shield className="h-3.5 w-3.5" /> Roles
          </Button>
          <Button
            size="sm"
            variant="ghost"
            onClick={() => setOverrideUser(row.original)}
          >
            <SlidersHorizontal className="h-3.5 w-3.5" /> Override
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Users & Company Access</h1>
          <p className="text-sm text-slate-500">
            Manage tenant identities, company memberships, role assignments, and per-user permission overrides.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            onClick={async () => {
              try {
                await apiDownload('/iam/users/export', 'iam-users-access-matrix.csv');
                addToast({ title: 'IAM access matrix CSV downloaded', variant: 'success' });
              } catch (e) {
                addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
              }
            }}
          >
            <Download className="h-4 w-4" /> Export Users CSV
          </Button>
          <Button onClick={() => setCreateOpen(true)}>
            <Plus className="h-4 w-4" /> Add User
          </Button>
        </div>
      </div>

      <DataTable data={usersRes?.data || []} columns={columns} searchPlaceholder="Search users by name or email..." />

      {/* Create User Dialog */}
      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent title="Create Tenant User">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="u-name">Full Name</Label>
              <Input id="u-name" value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="u-email">Email</Label>
              <Input id="u-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="u-pass">Initial Password (min 8 chars)</Label>
              <Input id="u-pass" type="password" value={password} onChange={(e) => setPassword(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label>Company Access</Label>
              <div className="space-y-1 rounded-lg border border-slate-200 p-2.5">
                {bootstrap.companies.map((c) => (
                  <label key={c.id} className="flex items-center gap-2 text-xs">
                    <input
                      type="checkbox"
                      checked={selectedCompanies.includes(c.id)}
                      onChange={(e) =>
                        setSelectedCompanies(
                          e.target.checked
                            ? [...selectedCompanies, c.id]
                            : selectedCompanies.filter((id) => id !== c.id),
                        )
                      }
                    />
                    {c.name} ({c.code})
                  </label>
                ))}
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="u-role">Initial Role</Label>
              <select
                id="u-role"
                value={selectedRoleId}
                onChange={(e) => setSelectedRoleId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm"
              >
                <option value="">None (assign later)</option>
                {(rolesRes?.data || []).map((r) => (
                  <option key={r.id} value={r.id}>
                    {r.name}
                  </option>
                ))}
              </select>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>
                Create User
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      {/* Assign Roles Dialog */}
      <Dialog open={!!roleModalUser} onOpenChange={(o) => !o && setRoleModalUser(null)}>
        <DialogContent title={`Assign Roles — ${roleModalUser?.name || ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="assign-scope">Company Scope</Label>
              <select
                id="assign-scope"
                value={assignCompanyId}
                onChange={(e) => setAssignCompanyId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm"
              >
                <option value="">All Tenant Companies</option>
                {bootstrap.companies.map((c) => (
                  <option key={c.id} value={c.id}>{c.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1.5">
              <Label>Roles</Label>
              {(rolesRes?.data || []).map((r) => (
                <label key={r.id} className="flex items-center gap-2 rounded-lg border border-slate-200 p-2 text-xs">
                  <input
                    type="checkbox"
                    checked={assignRoleIds.includes(r.id)}
                    onChange={(e) =>
                      setAssignRoleIds(
                        e.target.checked
                          ? [...assignRoleIds, r.id]
                          : assignRoleIds.filter((id) => id !== r.id),
                      )
                    }
                  />
                  <span className="font-medium text-slate-900">{r.name}</span>
                  <span className="text-slate-400">({r.slug})</span>
                </label>
              ))}
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setRoleModalUser(null)}>Cancel</Button>
              <Button loading={assignRoleMutation.isPending} onClick={() => assignRoleMutation.mutate()}>
                Save Roles
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      {/* Permission Override Dialog */}
      <Dialog open={!!overrideUser} onOpenChange={(o) => !o && setOverrideUser(null)}>
        <DialogContent
          title={`Permission Override — ${overrideUser?.name || ''}`}
          description="Explicitly allow, deny, or clear a permission for this user in the active company."
        >
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ov-perm">Permission</Label>
              <select
                id="ov-perm"
                value={overridePermKey}
                onChange={(e) => setOverridePermKey(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm"
              >
                {(permsRes?.data || []).map((p) => (
                  <option key={p.key} value={p.key}>
                    {p.key} — {p.description}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="ov-effect">Override Effect</Label>
              <select
                id="ov-effect"
                value={overrideEffect}
                onChange={(e) => setOverrideEffect(e.target.value as 'allow' | 'deny' | 'clear')}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm"
              >
                <option value="allow">Explicit Allow</option>
                <option value="deny">Explicit Deny (blocks inherited role permissions)</option>
                <option value="clear">Clear Override</option>
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="ov-reason">Audit Reason</Label>
              <Input
                id="ov-reason"
                value={overrideReason}
                onChange={(e) => setOverrideReason(e.target.value)}
                placeholder="Reason recorded in audit log..."
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOverrideUser(null)}>Cancel</Button>
              <Button loading={overrideMutation.isPending} onClick={() => overrideMutation.mutate()}>
                Apply Override
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!editUser} onOpenChange={(o) => !o && setEditUser(null)}>
        <DialogContent title={`Edit User — ${editUser?.name || ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ed-u-name">Full Name</Label>
              <Input id="ed-u-name" value={editName} onChange={(e) => setEditName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ed-u-status">Status</Label>
              <select
                id="ed-u-status"
                value={editStatus}
                onChange={(e) => setEditStatus(e.target.value as typeof editStatus)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm"
              >
                <option value="active">Active</option>
                <option value="disabled">Disabled</option>
                <option value="locked">Locked</option>
              </select>
            </div>
            <div className="space-y-1">
              <Label>Company Access</Label>
              <div className="space-y-1 rounded-lg border border-slate-200 p-2.5">
                {bootstrap.companies.map((c) => (
                  <label key={c.id} className="flex items-center gap-2 text-xs">
                    <input
                      type="checkbox"
                      checked={editCompanies.includes(c.id)}
                      onChange={(e) =>
                        setEditCompanies(
                          e.target.checked
                            ? [...editCompanies, c.id]
                            : editCompanies.filter((id) => id !== c.id),
                        )
                      }
                    />
                    {c.name} ({c.code})
                  </label>
                ))}
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditUser(null)}>Cancel</Button>
              <Button disabled={editCompanies.length === 0} loading={updateUserMutation.isPending} onClick={() => updateUserMutation.mutate()}>
                Save User
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
