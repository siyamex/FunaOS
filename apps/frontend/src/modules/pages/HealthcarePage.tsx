import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, HeartPulse, Plus, Stethoscope } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface PatientRow {
  id: string;
  mrn: string;
  full_name: string;
  blood_group?: string | null;
  phone?: string | null;
}

interface EncounterRow {
  id: string;
  clinician_name: string;
  encounter_type: string;
  status: string;
  chief_complaint: string;
  diagnosis_code?: string | null;
  clinical_notes?: string | null;
  vitals?: { bp?: string; temp_c?: number } | null;
  prescriptions?: Array<{ drug: string; dosage: string }> | null;
  invoice_id?: string | null;
  patient?: { id: string; mrn: string; full_name: string } | null;
}

export function HealthcarePage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [mrn, setMrn] = useState('');
  const [fullName, setFullName] = useState('');
  const [bloodGroup, setBloodGroup] = useState('O+');
  const [patientId, setPatientId] = useState('');
  const [clinician, setClinician] = useState('Dr. Mariyam Ali');
  const [complaint, setComplaint] = useState('');
  const [vitalsBp, setVitalsBp] = useState('');
  const [vitalsTemp, setVitalsTemp] = useState('');
  const [rxDrug, setRxDrug] = useState('');
  const [diagnosisInput, setDiagnosisInput] = useState<Record<string, string>>({});
  const [search, setSearch] = useState('');

  const { data: res } = useQuery({
    queryKey: ['healthcare-overview', search],
    queryFn: () =>
      apiRequest<{ patients: PatientRow[]; encounters: EncounterRow[] }>(
        search.trim() ? `/healthcare/overview?q=${encodeURIComponent(search.trim())}` : '/healthcare/overview',
      ),
  });

  const exportEncounters = async () => {
    try {
      await apiDownload('/healthcare/encounters/export', 'healthcare-encounters.csv');
      addToast({ title: 'Clinical encounters CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const patients = res?.data.patients ?? [];
  const encounters = res?.data.encounters ?? [];
  const selectedPatientId = patientId || patients[0]?.id || '';

  const createPatientMutation = useMutation({
    mutationFn: () =>
      apiRequest<PatientRow>('/healthcare/patients', {
        method: 'POST',
        body: JSON.stringify({ mrn, full_name: fullName, blood_group: bloodGroup || undefined }),
      }),
    onSuccess: async (created) => {
      setMrn('');
      setFullName('');
      setPatientId(created.data.id);
      await queryClient.invalidateQueries({ queryKey: ['healthcare-overview'] });
      addToast({ title: 'Patient registered', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const createEncounterMutation = useMutation({
    mutationFn: () =>
      apiRequest('/healthcare/encounters', {
        method: 'POST',
        body: JSON.stringify({
          patient_id: selectedPatientId,
          clinician_name: clinician,
          encounter_type: 'outpatient',
          chief_complaint: complaint,
          ...(vitalsBp || vitalsTemp ? { vitals: { ...(vitalsBp ? { bp: vitalsBp } : {}), ...(vitalsTemp ? { temp_c: Number(vitalsTemp) } : {}) } } : {}),
          ...(rxDrug.trim() ? { prescriptions: [{ drug: rxDrug.trim(), dosage: 'As directed' }] } : {}),
        }),
      }),
    onSuccess: async () => {
      setComplaint('');
      setVitalsBp('');
      setVitalsTemp('');
      setRxDrug('');
      await queryClient.invalidateQueries({ queryKey: ['healthcare-overview'] });
      addToast({ title: 'Clinical encounter logged', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const completeMutation = useMutation({
    mutationFn: ({ id, diagnosis }: { id: string; diagnosis?: string }) =>
      apiRequest(`/healthcare/encounters/${id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: 'completed', diagnosis_code: diagnosis || 'ICD-Z00.0' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['healthcare-overview'] });
      addToast({ title: 'Encounter marked completed', variant: 'success' });
    },
  });

  const billMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ invoice: { invoice_number: string } }>(`/healthcare/encounters/${id}/bill`, {
        method: 'POST',
        body: JSON.stringify({ fee: 95 }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['healthcare-overview'] });
      addToast({ title: `Draft bill ${resp.data.invoice.invoice_number} created`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Billing failed', description: e.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-slate-900">
            <HeartPulse className="h-5 w-5 text-rose-600" /> Healthcare & Clinic EMR
          </h1>
          <p className="text-sm text-slate-500">Privacy-scoped patient registry, triage queue, and outpatient clinical encounters.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Input
            aria-label="Search Patient MRN or Name"
            placeholder="Filter by MRN or name..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-56"
          />
          <Button variant="outline" onClick={exportEncounters}>
            <Download className="h-4 w-4" /> Export Encounters CSV
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5 space-y-5">
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              createPatientMutation.mutate();
            }}
          >
            <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
              <Plus className="h-4 w-4 text-indigo-600" /> Register Patient
            </h2>
            <div>
              <Label>Medical Record # (MRN)</Label>
              <Input value={mrn} onChange={(e) => setMrn(e.target.value)} placeholder="MRN-1001" required />
            </div>
            <div>
              <Label>Full Name</Label>
              <Input value={fullName} onChange={(e) => setFullName(e.target.value)} placeholder="Hassan Ahmed" required />
            </div>
            <div>
              <Label>Blood Group</Label>
              <Input value={bloodGroup} onChange={(e) => setBloodGroup(e.target.value)} placeholder="O+" />
            </div>
            <Button type="submit" className="w-full" disabled={createPatientMutation.isPending}>
              Register Patient
            </Button>
          </form>

          {patients.length > 0 && (
            <form
              className="space-y-3 border-t border-slate-100 pt-4"
              onSubmit={(e) => {
                e.preventDefault();
                createEncounterMutation.mutate();
              }}
            >
              <h3 className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <Stethoscope className="h-3.5 w-3.5" /> Log Clinical Encounter
              </h3>
              <select
                value={selectedPatientId}
                onChange={(e) => setPatientId(e.target.value)}
                className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                {patients.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.mrn} — {p.full_name}
                  </option>
                ))}
              </select>
              <Input value={clinician} onChange={(e) => setClinician(e.target.value)} placeholder="Clinician Name" required />
              <Input value={complaint} onChange={(e) => setComplaint(e.target.value)} placeholder="Chief complaint" required />
              <div className="grid grid-cols-2 gap-2">
                <Input value={vitalsBp} onChange={(e) => setVitalsBp(e.target.value)} placeholder="BP (120/80)" />
                <Input value={vitalsTemp} type="number" step="0.1" onChange={(e) => setVitalsTemp(e.target.value)} placeholder="Temp °C" />
              </div>
              <Input value={rxDrug} onChange={(e) => setRxDrug(e.target.value)} placeholder="Prescription (optional)" />
              <Button type="submit" variant="secondary" className="w-full" disabled={createEncounterMutation.isPending}>
                Schedule Encounter
              </Button>
            </form>
          )}
        </Card>

        <Card className="p-5 lg:col-span-2">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Clinical Encounters Queue ({encounters.length})</h2>
          <div className="space-y-2.5">
            {encounters.map((enc) => (
              <div key={enc.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 p-3 text-xs">
                <div>
                  <div className="font-semibold text-slate-900">
                    {enc.patient?.full_name} <span className="font-mono text-slate-500">({enc.patient?.mrn})</span>
                    {enc.diagnosis_code && <Badge variant="info" className="ml-2">{enc.diagnosis_code}</Badge>}
                  </div>
                  <div className="text-slate-600">
                    {enc.clinician_name} · {enc.chief_complaint}
                    {enc.vitals?.bp ? ` · BP ${enc.vitals.bp}` : ''}
                    {enc.prescriptions?.[0] ? ` · Rx: ${enc.prescriptions[0].drug}` : ''}
                  </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant={enc.status === 'completed' ? 'success' : 'neutral'}>{enc.status}</Badge>
                  {enc.status !== 'completed' && (
                    <>
                      <Input
                        className="h-7 w-24 text-[11px]"
                        placeholder="ICD-10"
                        value={diagnosisInput[enc.id] ?? ''}
                        onChange={(e) => setDiagnosisInput({ ...diagnosisInput, [enc.id]: e.target.value })}
                      />
                      <Button size="sm" variant="outline" onClick={() => completeMutation.mutate({ id: enc.id, diagnosis: diagnosisInput[enc.id] })}>
                        Complete
                      </Button>
                    </>
                  )}
                  {enc.invoice_id ? (
                    <Badge variant="success">Billed</Badge>
                  ) : (
                    <Button size="sm" variant="secondary" loading={billMutation.isPending} onClick={() => billMutation.mutate(enc.id)}>
                      Bill Consultation
                    </Button>
                  )}
                </div>
              </div>
            ))}
            {encounters.length === 0 && <p className="text-xs text-slate-500">No encounters recorded yet.</p>}
          </div>
        </Card>
      </div>
    </div>
  );
}
