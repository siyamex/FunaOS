import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, GraduationCap, Plus, UserCheck } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface EnrollmentRow {
  id: string;
  student_id_code: string;
  student_name: string;
  status: string;
  attendance_percent: string;
  grade_letter?: string | null;
  invoice_id?: string | null;
}

interface CourseRow {
  id: string;
  course_code: string;
  title: string;
  term_code?: string | null;
  credits: number;
  tuition_fee: string;
  instructor_name: string;
  enrollments: EnrollmentRow[];
}

export function EducationPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [courseCode, setCourseCode] = useState('');
  const [title, setTitle] = useState('');
  const [termCode, setTermCode] = useState('2026-FALL');
  const [instructor, setInstructor] = useState('');
  const [tuition, setTuition] = useState('450');
  const [selectedCourseId, setSelectedCourseId] = useState('');
  const [studentCode, setStudentCode] = useState('');
  const [studentName, setStudentName] = useState('');
  const [gradeDrafts, setGradeDrafts] = useState<Record<string, { grade: string; attendance: string }>>({});

  const { data: res } = useQuery({
    queryKey: ['education-overview'],
    queryFn: () => apiRequest<{ courses: CourseRow[] }>('/education/overview'),
  });

  const courses = res?.data.courses ?? [];
  const activeCourseId = selectedCourseId || courses[0]?.id || '';

  const createCourseMutation = useMutation({
    mutationFn: () =>
      apiRequest<CourseRow>('/education/courses', {
        method: 'POST',
        body: JSON.stringify({
          course_code: courseCode,
          title,
          term_code: termCode || undefined,
          credits: 3,
          tuition_fee: Number(tuition),
          instructor_name: instructor,
        }),
      }),
    onSuccess: async (created) => {
      setCourseCode('');
      setTitle('');
      setInstructor('');
      setSelectedCourseId(created.data.id);
      await queryClient.invalidateQueries({ queryKey: ['education-overview'] });
      addToast({ title: 'Course published', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const enrollMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/education/courses/${activeCourseId}/enrollments`, {
        method: 'POST',
        body: JSON.stringify({ student_id_code: studentCode, student_name: studentName }),
      }),
    onSuccess: async () => {
      setStudentCode('');
      setStudentName('');
      await queryClient.invalidateQueries({ queryKey: ['education-overview'] });
      addToast({ title: 'Student enrolled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Enrollment failed', description: e.message, variant: 'error' }),
  });

  const gradeMutation = useMutation({
    mutationFn: ({ id, grade, attendance }: { id: string; grade: string; attendance?: number }) =>
      apiRequest(`/education/enrollments/${id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          status: 'completed',
          grade_letter: grade,
          ...(attendance !== undefined ? { attendance_percent: attendance } : {}),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['education-overview'] });
      addToast({ title: 'Grade & attendance updated', variant: 'success' });
    },
  });

  const billTuitionMutation = useMutation({
    mutationFn: (enrollmentId: string) =>
      apiRequest<{ invoice: { invoice_number: string } }>(`/education/enrollments/${enrollmentId}/invoice`, {
        method: 'POST',
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['education-overview'] });
      addToast({ title: `Tuition invoice ${resp.data.invoice.invoice_number} created`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Billing failed', description: e.message, variant: 'error' }),
  });

  const exportRoster = async (course: CourseRow) => {
    try {
      await apiDownload(
        `/education/courses/${course.id}/roster/export`,
        `${course.course_code.toLowerCase()}-roster.csv`,
      );
      addToast({ title: `${course.course_code} roster CSV downloaded`, variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-slate-900">
          <GraduationCap className="h-5 w-5 text-indigo-600" /> Education & Campus LMS
        </h1>
        <p className="text-sm text-slate-500">Manage academic courses, student enrollments, attendance, and grading.</p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5 space-y-5">
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              createCourseMutation.mutate();
            }}
          >
            <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
              <Plus className="h-4 w-4 text-indigo-600" /> Add Course
            </h2>
            <div>
              <Label>Course Code</Label>
              <Input value={courseCode} onChange={(e) => setCourseCode(e.target.value)} placeholder="CS-301" required />
            </div>
            <div>
              <Label>Course Title</Label>
              <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Distributed Systems" required />
            </div>
            <div>
              <Label>Instructor</Label>
              <Input value={instructor} onChange={(e) => setInstructor(e.target.value)} placeholder="Prof. Yusuf Naseer" required />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <Label>Tuition Fee</Label>
                <Input type="number" value={tuition} onChange={(e) => setTuition(e.target.value)} required />
              </div>
              <div>
                <Label>Term Code</Label>
                <Input value={termCode} onChange={(e) => setTermCode(e.target.value)} placeholder="2026-FALL" />
              </div>
            </div>
            <Button type="submit" className="w-full" disabled={createCourseMutation.isPending}>
              Publish Course
            </Button>
          </form>

          {courses.length > 0 && (
            <form
              className="space-y-3 border-t border-slate-100 pt-4"
              onSubmit={(e) => {
                e.preventDefault();
                enrollMutation.mutate();
              }}
            >
              <h3 className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <UserCheck className="h-3.5 w-3.5" /> Enroll Student
              </h3>
              <select
                value={activeCourseId}
                onChange={(e) => setSelectedCourseId(e.target.value)}
                className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                {courses.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.course_code} — {c.title}
                  </option>
                ))}
              </select>
              <Input value={studentCode} onChange={(e) => setStudentCode(e.target.value)} placeholder="STU-2026-01" required />
              <Input value={studentName} onChange={(e) => setStudentName(e.target.value)} placeholder="Aishath Leena" required />
              <Button type="submit" variant="secondary" className="w-full" disabled={enrollMutation.isPending}>
                Enroll Student
              </Button>
            </form>
          )}
        </Card>

        <div className="space-y-4 lg:col-span-2">
          {courses.map((course) => (
            <Card key={course.id} className="p-5 space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <span className="font-mono text-xs font-semibold text-indigo-600">{course.course_code}</span>
                  <h2 className="text-base font-semibold text-slate-900">{course.title}</h2>
                  <p className="text-xs text-slate-500">
                    Instructor: {course.instructor_name} · {course.credits} credits{course.term_code ? ` · ${course.term_code}` : ''} · Tuition: {Number(course.tuition_fee).toFixed(2)}
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <Badge variant="neutral">{course.enrollments.length} students</Badge>
                  <Button size="sm" variant="outline" onClick={() => exportRoster(course)}>
                    <Download className="h-3.5 w-3.5" /> Export Roster CSV
                  </Button>
                </div>
              </div>
              <div className="divide-y divide-slate-100 text-xs">
                {course.enrollments.map((enr) => {
                  const draft = gradeDrafts[enr.id] || { grade: enr.grade_letter || 'A', attendance: String(Number(enr.attendance_percent ?? 100)) };
                  return (
                    <div key={enr.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                      <div>
                        <span className="font-semibold text-slate-900">{enr.student_name}</span>{' '}
                        <span className="font-mono text-slate-500">({enr.student_id_code}) · {Number(enr.attendance_percent ?? 100)}% att</span>
                      </div>
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge variant={enr.status === 'completed' ? 'success' : 'neutral'}>
                          {enr.grade_letter ? `Grade ${enr.grade_letter}` : enr.status}
                        </Badge>
                        {!enr.grade_letter && (
                          <>
                            <select
                              aria-label={`Grade for ${enr.student_id_code}`}
                              value={draft.grade}
                              onChange={(e) => setGradeDrafts({ ...gradeDrafts, [enr.id]: { ...draft, grade: e.target.value } })}
                              className="h-7 rounded border border-slate-200 bg-white px-1.5 text-xs"
                            >
                              {['A+', 'A', 'B', 'C', 'D', 'F'].map((g) => (
                                <option key={g} value={g}>{g}</option>
                              ))}
                            </select>
                            <Input
                              aria-label={`Attendance % for ${enr.student_id_code}`}
                              className="h-7 w-16 text-xs"
                              type="number"
                              min="0"
                              max="100"
                              value={draft.attendance}
                              onChange={(e) => setGradeDrafts({ ...gradeDrafts, [enr.id]: { ...draft, attendance: e.target.value } })}
                            />
                            <Button size="sm" variant="outline" onClick={() => gradeMutation.mutate({ id: enr.id, grade: draft.grade, attendance: Number(draft.attendance) })}>
                              Save Grade
                            </Button>
                          </>
                        )}
                        {enr.invoice_id ? (
                          <Badge variant="success">Tuition Invoiced</Badge>
                        ) : (
                          <Button size="sm" variant="secondary" loading={billTuitionMutation.isPending} onClick={() => billTuitionMutation.mutate(enr.id)}>
                            Invoice Tuition
                          </Button>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            </Card>
          ))}
          {courses.length === 0 && <Card className="p-6 text-center text-xs text-slate-500">No courses published yet.</Card>}
        </div>
      </div>
    </div>
  );
}
