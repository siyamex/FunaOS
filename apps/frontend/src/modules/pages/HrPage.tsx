import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Briefcase, Check, Clock, Download, Pencil, Plus, Users, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface HrOverview {
  departments?: Array<{
    id: string;
    code?: string;
    name: string;
    employees_count?: number;
    manager?: { id: string; full_name: string } | null;
  }>;
  employees: Array<{
    id: string;
    employee_code: string;
    full_name: string;
    work_email: string;
    job_title: string;
    status: string;
    base_salary: string;
    currency_code: string;
    annual_leave_balance_days: string;
    department_id?: string | null;
    manager_id?: string | null;
    contract_end_date?: string | null;
    department?: { id: string; name: string } | null;
    manager?: { id: string; full_name: string } | null;
  }>;
  attendances: Array<{
    id: string;
    work_date: string;
    worked_hours: string;
    overtime_hours: string;
    employee: { full_name: string; employee_code: string };
  }>;
  leave_requests: Array<{
    id: string;
    leave_type: string;
    start_date: string;
    end_date: string;
    days_requested: string;
    status: string;
    employee: { full_name: string; employee_code: string };
  }>;
  job_postings: Array<{
    id: string;
    title: string;
    employment_type: string;
    status: string;
    applicants: Array<{ id: string; full_name: string; email: string; stage: string }>;
  }>;
}

export function HrPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tab, setTab] = useState<'directory' | 'attendance' | 'leave' | 'recruitment'>('directory');

  const [open, setOpen] = useState(false);
  const [code, setCode] = useState('EMP-101');
  const [fullName, setFullName] = useState('');
  const [email, setEmail] = useState('');
  const [jobTitle, setJobTitle] = useState('Account Executive');
  const [salary, setSalary] = useState('3000');

  const [attEmpId, setAttEmpId] = useState('');
  const [workedHours, setWorkedHours] = useState('8');
  const [otHours, setOtHours] = useState('2');

  const [leaveEmpId, setLeaveEmpId] = useState('');
  const [leaveType, setLeaveType] = useState<'annual' | 'sick' | 'unpaid' | 'parental'>('annual');
  const [leaveStartDate, setLeaveStartDate] = useState(new Date().toISOString().slice(0, 10));
  const [leaveEndDate, setLeaveEndDate] = useState(new Date().toISOString().slice(0, 10));
  const [leaveDays, setLeaveDays] = useState('2');
  const [leaveReason, setLeaveReason] = useState('Annual vacation');

  const [editingEmp, setEditingEmp] = useState<HrOverview['employees'][number] | null>(null);
  const [editJobTitle, setEditJobTitle] = useState('');
  const [editSalary, setEditSalary] = useState('');
  const [editDepartmentId, setEditDepartmentId] = useState('');
  const [editManagerId, setEditManagerId] = useState('');
  const [editContractEnd, setEditContractEnd] = useState('');
  const [editStatus, setEditStatus] = useState('active');

  const [jobTitleInput, setJobTitleInput] = useState('');
  const [appName, setAppName] = useState('');
  const [appEmail, setAppEmail] = useState('');

  const { data: res } = useQuery({
    queryKey: ['hr-overview'],
    queryFn: () => apiRequest<HrOverview>('/hr/overview'),
  });

  const d = res?.data;

  const createEmpMutation = useMutation({
    mutationFn: () =>
      apiRequest('/hr/employees', {
        method: 'POST',
        body: JSON.stringify({
          employee_code: code,
          full_name: fullName,
          work_email: email,
          job_title: jobTitle,
          hire_date: new Date().toISOString().slice(0, 10),
          base_salary: Number(salary),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      setOpen(false);
      setFullName('');
      setEmail('');
      addToast({ title: 'Employee onboarded', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const logAttMutation = useMutation({
    mutationFn: () =>
      apiRequest('/hr/attendance', {
        method: 'POST',
        body: JSON.stringify({
          employee_id: attEmpId || d?.employees[0]?.id,
          work_date: new Date().toISOString().slice(0, 10),
          worked_hours: Number(workedHours),
          overtime_hours: Number(otHours),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: 'Attendance logged', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const reqLeaveMutation = useMutation({
    mutationFn: () => {
      return apiRequest('/hr/leave', {
        method: 'POST',
        body: JSON.stringify({
          employee_id: leaveEmpId || d?.employees[0]?.id,
          leave_type: leaveType,
          start_date: leaveStartDate,
          end_date: leaveEndDate,
          days_requested: Number(leaveDays),
          reason: leaveReason,
        }),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: 'Leave request submitted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const updateEmpMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/hr/employees/${editingEmp?.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          job_title: editJobTitle,
          base_salary: Number(editSalary),
          department_id: editDepartmentId || null,
          manager_id: editManagerId || null,
          contract_end_date: editContractEnd || null,
          status: editStatus,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      setEditingEmp(null);
      addToast({ title: 'Employee profile updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Update failed', description: e.message, variant: 'error' }),
  });

  const stageApplicantMutation = useMutation({
    mutationFn: ({ applicantId, stage }: { applicantId: string; stage: string }) =>
      apiRequest(`/hr/applicants/${applicantId}/stage`, {
        method: 'PATCH',
        body: JSON.stringify({ stage }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: 'Applicant stage updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Stage update failed', description: e.message, variant: 'error' }),
  });

  const approveLeaveMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/hr/leave/${id}/approve`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: 'Leave request approved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const rejectLeaveMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/hr/leave/${id}/reject`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: 'Leave request rejected', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const exportEmployees = async () => {
    try {
      await apiDownload('/hr/employees/export', 'employees.csv');
      addToast({ title: 'Employee directory CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const createJobMutation = useMutation({
    mutationFn: () =>
      apiRequest('/hr/jobs', {
        method: 'POST',
        body: JSON.stringify({ title: jobTitleInput, employment_type: 'full_time' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      setJobTitleInput('');
      addToast({ title: 'Job posting published', variant: 'success' });
    },
  });

  const addApplicantMutation = useMutation({
    mutationFn: (jobId: string) =>
      apiRequest(`/hr/jobs/${jobId}/applicants`, {
        method: 'POST',
        body: JSON.stringify({ full_name: appName, email: appEmail }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      setAppName('');
      setAppEmail('');
      addToast({ title: 'Applicant added to requisition', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const hireMutation = useMutation({
    mutationFn: (applicantId: string) =>
      apiRequest<{ employee: { employee_code: string; full_name: string } }>(`/hr/applicants/${applicantId}/hire`, {
        method: 'POST',
        body: JSON.stringify({}),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['hr-overview'] });
      addToast({ title: `Onboarded ${resp.data.employee.full_name} (${resp.data.employee.employee_code})`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Hire failed', description: e.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Human Resources</h1>
          <p className="text-sm text-slate-500">Employees, attendance & overtime, leave approvals, and recruitment ATS.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportEmployees}>
            <Download className="h-4 w-4" /> Export Directory CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> Onboard Employee
          </Button>
        </div>
      </div>

      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
        {[
          { id: 'directory', label: 'Employee Directory', icon: Users },
          { id: 'attendance', label: 'Attendance & Overtime', icon: Clock },
          { id: 'leave', label: 'Leave & Self-Service', icon: Check },
          { id: 'recruitment', label: 'Recruitment ATS', icon: Briefcase },
        ].map((t) => (
          <Button key={t.id} size="sm" variant={tab === t.id ? 'primary' : 'ghost'} onClick={() => setTab(t.id as typeof tab)}>
            <t.icon className="h-3.5 w-3.5" /> {t.label}
          </Button>
        ))}
      </div>

      {tab === 'directory' && (
        <div className="space-y-4">
          {(d?.departments || []).length > 0 && (
            <Card className="p-4">
              <h2 className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Org Structure &amp; Departments</h2>
              <div className="flex flex-wrap gap-2 text-xs">
                {(d?.departments || []).map((dept) => (
                  <div key={dept.id} className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5">
                    <span className="font-semibold text-slate-800">{dept.name}</span>
                    {dept.manager && <span className="text-slate-500"> · Mgr: {dept.manager.full_name}</span>}
                    {typeof dept.employees_count === 'number' && <span className="ml-1 text-slate-400">({dept.employees_count})</span>}
                  </div>
                ))}
              </div>
            </Card>
          )}
          <Card className="p-5">
            <div className="divide-y divide-slate-100 text-xs">
              {(d?.employees || []).length === 0 ? (
                <p className="py-4 text-slate-500">No employees onboarded yet.</p>
              ) : (
                (d?.employees || []).map((emp) => (
                  <div key={emp.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div>
                      <p className="font-semibold text-slate-900">{emp.full_name} <span className="font-mono text-slate-400">({emp.employee_code})</span></p>
                      <p className="text-slate-500">
                        {emp.job_title}
                        {emp.department ? ` · ${emp.department.name}` : ''}
                        {emp.manager ? ` · Reports to ${emp.manager.full_name}` : ''}
                        {` · Leave Bal: ${Number(emp.annual_leave_balance_days)}d`}
                      </p>
                    </div>
                    <div className="flex items-center gap-3 text-right">
                      <div>
                        <Badge variant="success">{emp.status}</Badge>
                        <p className="mt-1 font-mono text-slate-700">{emp.currency_code} {Number(emp.base_salary).toFixed(2)}</p>
                      </div>
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          setEditingEmp(emp);
                          setEditJobTitle(emp.job_title);
                          setEditSalary(String(Number(emp.base_salary)));
                          setEditDepartmentId(emp.department_id || '');
                          setEditManagerId(emp.manager_id || '');
                          setEditContractEnd(emp.contract_end_date || '');
                          setEditStatus(emp.status);
                        }}
                      >
                        <Pencil className="h-3.5 w-3.5" /> Edit
                      </Button>
                    </div>
                  </div>
                ))
              )}
            </div>
          </Card>
        </div>
      )}

      {tab === 'attendance' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Attendance Logs</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {(d?.attendances || []).length === 0 ? (
                <p className="py-4 text-slate-500">No attendance logged yet.</p>
              ) : (
                (d?.attendances || []).map((a) => (
                  <div key={a.id} className="flex items-center justify-between py-2.5">
                    <span><strong>{a.employee?.full_name}</strong> · {a.work_date}</span>
                    <span>{Number(a.worked_hours)}h worked · <Badge variant="info">{Number(a.overtime_hours)}h OT</Badge></span>
                  </div>
                ))
              )}
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Record Attendance</h2>
            <div className="space-y-1">
              <Label htmlFor="att-emp">Employee</Label>
              <select
                id="att-emp"
                value={attEmpId || d?.employees[0]?.id || ''}
                onChange={(e) => setAttEmpId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.employees || []).map((e) => (
                  <option key={e.id} value={e.id}>{e.full_name}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="att-w">Worked Hrs</Label>
                <Input id="att-w" type="number" value={workedHours} onChange={(e) => setWorkedHours(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="att-ot">Overtime Hrs</Label>
                <Input id="att-ot" type="number" value={otHours} onChange={(e) => setOtHours(e.target.value)} />
              </div>
            </div>
            <Button className="w-full" disabled={!d?.employees.length} loading={logAttMutation.isPending} onClick={() => logAttMutation.mutate()}>
              Log Attendance
            </Button>
          </Card>
        </div>
      )}

      {tab === 'leave' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Leave Requests</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {(d?.leave_requests || []).length === 0 ? (
                <p className="py-4 text-slate-500">No leave requests.</p>
              ) : (
                (d?.leave_requests || []).map((lr) => (
                  <div key={lr.id} className="flex items-center justify-between py-2.5">
                    <div>
                      <p className="font-semibold text-slate-900">{lr.employee?.full_name}</p>
                      <p className="text-slate-500">{lr.leave_type} · {lr.start_date} ({Number(lr.days_requested)}d)</p>
                    </div>
                    {lr.status === 'pending' ? (
                      <div className="flex items-center gap-2">
                        <Button size="sm" variant="outline" loading={rejectLeaveMutation.isPending} onClick={() => rejectLeaveMutation.mutate(lr.id)}>
                          <XCircle className="h-3.5 w-3.5" /> Reject
                        </Button>
                        <Button size="sm" loading={approveLeaveMutation.isPending} onClick={() => approveLeaveMutation.mutate(lr.id)}>
                          <Check className="h-3.5 w-3.5" /> Approve
                        </Button>
                      </div>
                    ) : (
                      <Badge variant={lr.status === 'approved' ? 'success' : 'danger'}>{lr.status}</Badge>
                    )}
                  </div>
                ))
              )}
            </div>
          </Card>

          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Submit Leave Request</h2>
            <div className="space-y-1">
              <Label htmlFor="lv-emp">Employee</Label>
              <select
                id="lv-emp"
                value={leaveEmpId || d?.employees[0]?.id || ''}
                onChange={(e) => setLeaveEmpId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.employees || []).map((e) => (
                  <option key={e.id} value={e.id}>{e.full_name}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="lv-type">Leave Type</Label>
                <select
                  id="lv-type"
                  value={leaveType}
                  onChange={(e) => setLeaveType(e.target.value as typeof leaveType)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="annual">Annual Leave</option>
                  <option value="sick">Sick Leave</option>
                  <option value="unpaid">Unpaid Leave</option>
                  <option value="parental">Parental Leave</option>
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="lv-days">Days</Label>
                <Input id="lv-days" type="number" value={leaveDays} onChange={(e) => setLeaveDays(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="lv-start">Start Date</Label>
                <Input id="lv-start" type="date" value={leaveStartDate} onChange={(e) => setLeaveStartDate(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="lv-end">End Date</Label>
                <Input id="lv-end" type="date" value={leaveEndDate} onChange={(e) => setLeaveEndDate(e.target.value)} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="lv-rsn">Reason</Label>
              <Input id="lv-rsn" value={leaveReason} onChange={(e) => setLeaveReason(e.target.value)} />
            </div>
            <Button className="w-full" disabled={!d?.employees.length} loading={reqLeaveMutation.isPending} onClick={() => reqLeaveMutation.mutate()}>
              Submit Request
            </Button>
          </Card>
        </div>
      )}

      {tab === 'recruitment' && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div className="space-y-3 lg:col-span-2">
            {(d?.job_postings || []).length === 0 ? (
              <Card className="p-6 text-center text-xs text-slate-500">No open job requisitions yet.</Card>
            ) : (
              (d?.job_postings || []).map((job) => (
                <Card key={job.id} className="p-4 space-y-3 text-xs">
                  <div className="flex items-center justify-between">
                    <div>
                      <p className="text-sm font-semibold text-slate-900">{job.title}</p>
                      <p className="text-slate-500">{job.employment_type} · {job.applicants.length} applicants</p>
                    </div>
                    <Badge variant="success">{job.status}</Badge>
                  </div>
                  {job.applicants.length > 0 && (
                    <div className="divide-y divide-slate-100 rounded-lg border border-slate-100 px-3">
                      {job.applicants.map((a) => (
                        <div key={a.id} className="flex items-center justify-between py-2">
                          <div>
                            <p className="font-medium text-slate-900">{a.full_name}</p>
                            <p className="text-slate-500">{a.email}</p>
                          </div>
                          {a.stage === 'hired' ? (
                            <Badge variant="success">Hired</Badge>
                          ) : (
                            <div className="flex items-center gap-2">
                              <select
                                aria-label={`Stage for ${a.full_name}`}
                                value={a.stage}
                                onChange={(e) => stageApplicantMutation.mutate({ applicantId: a.id, stage: e.target.value })}
                                className="h-8 rounded border border-slate-200 bg-white px-2 text-xs"
                              >
                                <option value="applied">Applied</option>
                                <option value="screening">Screening</option>
                                <option value="interview">Interview</option>
                                <option value="offer">Offer</option>
                                <option value="rejected">Rejected</option>
                              </select>
                              <Button
                                size="sm"
                                variant="outline"
                                loading={hireMutation.isPending}
                                onClick={() => hireMutation.mutate(a.id)}
                              >
                                Hire &amp; Onboard
                              </Button>
                            </div>
                          )}
                        </div>
                      ))}
                    </div>
                  )}
                  <div className="flex flex-wrap gap-2 pt-1">
                    <Input
                      className="flex-1"
                      placeholder="Applicant full name"
                      value={appName}
                      onChange={(e) => setAppName(e.target.value)}
                    />
                    <Input
                      className="flex-1"
                      placeholder="applicant@email.com"
                      value={appEmail}
                      onChange={(e) => setAppEmail(e.target.value)}
                    />
                    <Button
                      size="sm"
                      variant="secondary"
                      disabled={!appName.trim() || !appEmail.trim()}
                      loading={addApplicantMutation.isPending}
                      onClick={() => addApplicantMutation.mutate(job.id)}
                    >
                      Add Applicant
                    </Button>
                  </div>
                </Card>
              ))
            )}
          </div>
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Open Job Posting</h2>
            <div className="space-y-1">
              <Label htmlFor="jb-title">Role Title</Label>
              <Input id="jb-title" value={jobTitleInput} onChange={(e) => setJobTitleInput(e.target.value)} placeholder="Senior Accountant" />
            </div>
            <Button className="w-full" disabled={!jobTitleInput.trim()} loading={createJobMutation.isPending} onClick={() => createJobMutation.mutate()}>
              Publish Requisition
            </Button>
          </Card>
        </div>
      )}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Onboard Employee">
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="emp-code">Employee Code</Label>
                <Input id="emp-code" value={code} onChange={(e) => setCode(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="emp-sal">Monthly Base Salary</Label>
                <Input id="emp-sal" type="number" value={salary} onChange={(e) => setSalary(e.target.value)} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="emp-name">Full Name</Label>
              <Input id="emp-name" value={fullName} onChange={(e) => setFullName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="emp-email">Work Email</Label>
              <Input id="emp-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="emp-job">Job Title</Label>
              <Input id="emp-job" value={jobTitle} onChange={(e) => setJobTitle(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createEmpMutation.isPending} onClick={() => createEmpMutation.mutate()}>Onboard</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
      <Dialog open={!!editingEmp} onOpenChange={(o) => !o && setEditingEmp(null)}>
        <DialogContent title={`Edit Employee — ${editingEmp?.full_name || ''}`}>
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="ed-emp-job">Job Title</Label>
                <Input id="ed-emp-job" value={editJobTitle} onChange={(e) => setEditJobTitle(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ed-emp-sal">Base Salary</Label>
                <Input id="ed-emp-sal" type="number" value={editSalary} onChange={(e) => setEditSalary(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="ed-emp-dept">Department</Label>
                <select
                  id="ed-emp-dept"
                  value={editDepartmentId}
                  onChange={(e) => setEditDepartmentId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="">Unassigned</option>
                  {(d?.departments || []).map((dept) => (
                    <option key={dept.id} value={dept.id}>{dept.name}</option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="ed-emp-mgr">Manager</Label>
                <select
                  id="ed-emp-mgr"
                  value={editManagerId}
                  onChange={(e) => setEditManagerId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="">None</option>
                  {(d?.employees || [])
                    .filter((cand) => cand.id !== editingEmp?.id)
                    .map((cand) => (
                      <option key={cand.id} value={cand.id}>{cand.full_name}</option>
                    ))}
                </select>
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="ed-emp-end">Contract End Date</Label>
                <Input id="ed-emp-end" type="date" value={editContractEnd} onChange={(e) => setEditContractEnd(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ed-emp-status">Status</Label>
                <select
                  id="ed-emp-status"
                  value={editStatus}
                  onChange={(e) => setEditStatus(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="active">Active</option>
                  <option value="on_leave">On Leave</option>
                  <option value="terminated">Terminated</option>
                </select>
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditingEmp(null)}>Cancel</Button>
              <Button loading={updateEmpMutation.isPending} onClick={() => updateEmpMutation.mutate()}>Save Profile</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
