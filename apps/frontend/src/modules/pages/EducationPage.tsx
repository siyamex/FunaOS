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
}

interface CourseRow {
  id: string;
  course_code: string;
  title: string;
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
  const [instructor, setInstructor] = useState('');
  const [tuition, setTuition] = useState('450');
  const [selectedCourseId, setSelectedCourseId] = useState('');
  const [studentCode, setStudentCode] = useState('');
  const [studentName, setStudentName] = useState('');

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
    mutationFn: (id: string) =>
      apiRequest(`/education/enrollments/${id}`, {
        method: 'PATCH',
        body: JSON.stringify({ status: 'completed', grade_letter: 'A' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['education-overview'] });
      addToast({ title: 'Grade submitted', variant: 'success' });
    },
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
            <div>
              <Label>Tuition Fee</Label>
              <Input type="number" value={tuition} onChange={(e) => setTuition(e.target.value)} required />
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
                    Instructor: {course.instructor_name} · {course.credits} credits · Tuition: {Number(course.tuition_fee).toFixed(2)}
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
                {course.enrollments.map((enr) => (
                  <div key={enr.id} className="flex items-center justify-between py-2">
                    <div>
                      <span className="font-semibold text-slate-900">{enr.student_name}</span>{' '}
                      <span className="font-mono text-slate-500">({enr.student_id_code})</span>
                    </div>
                    <div className="flex items-center gap-2">
                      <Badge variant={enr.status === 'completed' ? 'success' : 'neutral'}>
                        {enr.grade_letter ? `Grade ${enr.grade_letter}` : enr.status}
                      </Badge>
                      {!enr.grade_letter && (
                        <Button size="sm" variant="outline" onClick={() => gradeMutation.mutate(enr.id)}>
                          Assign A
                        </Button>
                      )}
                    </div>
                  </div>
                ))}
              </div>
            </Card>
          ))}
          {courses.length === 0 && <Card className="p-6 text-center text-xs text-slate-500">No courses published yet.</Card>}
        </div>
      </div>
    </div>
  );
}
