import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { CheckField, CheckGroup, Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Badge, Card, Facts, Notice } from '@/shared/ui/surface';
import type { ClassSubject, SchoolClass, Section, Stream, Subject, Teacher } from './types';
import { useSave } from './useSave';

export function ClassPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const query = useData<SchoolClass>(`/classes/${id}`);
  return <Loaded query={query}>{(row) => <ClassDetail row={row} back={{ to: `/classes?session=${row.academic_session_id}`, label: t('nav.classes') }} />}</Loaded>;
}

type Dialog = { kind: 'rename' } | { kind: 'section'; section: Section | null } | { kind: 'classTeacher' | 'subjectTeacher'; section: Section } | { kind: 'subjects' };

function ClassDetail({ row, back }: { row: SchoolClass; back: { to: string; label: string } }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const permitted = useCanChange();
  const closed = row.session_status === 'closed';
  const change = (permission: string) => !closed && permitted(permission);
  const [dialog, setDialog] = useState<Dialog | null>(null);
  const refresh = [`/classes/${row.id}`, `/classes?filter[session]=${row.academic_session_id}`];
  const saved = useSave(refresh, () => setDialog(null));
  const removeSection = useAction((section: Section) => api.delete(`/sections/${section.id}`), { success: t('classes.sectionDeleted'), refresh });
  const removeTeacher = useAction((teachingId: number) => api.delete(`/teacher-assignments/${teachingId}`), { success: t('classes.teacherRemoved'), refresh });
  const removeClass = useAction(() => api.delete(`/classes/${row.id}`), { success: t('classes.deleted'), refresh: refresh.slice(1), onDone: () => void navigate(back.to) });
  const setSubjects = useAction((subjects: ClassSubject[]) => api.put(`/classes/${row.id}/subjects`, { subjects: subjects.map(({ subject_id, stream_id, is_compulsory }) => ({ subject_id, stream_id, is_compulsory })) }), { success: t('classes.subjectsSaved'), refresh });
  const streams = useData<Stream[]>('/streams');
  const streamName = (streamId: number | null) => streams.data?.find(({ id }) => id === streamId)?.name;

  return (
    <Page title={row.name} back={back} action={change('class.manage') && (
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => setDialog({ kind: 'rename' })}>{t('classes.rename')}</Button>
        {row.sections.length === 0 && (
          <Confirm title={t('classes.deleteTitle', { name: row.name })} action={t('classes.delete')} onConfirm={() => removeClass.mutateAsync()} trigger={<Button variant="danger">{t('classes.delete')}</Button>}>{t('classes.deleteHint')}</Confirm>
        )}
      </div>
    )}>
      {closed && <Notice>{t('classes.closed')}</Notice>}
      <section className="space-y-4" aria-labelledby="sections">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 id="sections" className="text-xl">{t('classes.sections')}</h2>
          {change('section.manage') && <Button variant="secondary" onClick={() => setDialog({ kind: 'section', section: null })}><Plus aria-hidden />{t('classes.addSection')}</Button>}
        </div>
        <div className="grid items-start gap-6 lg:grid-cols-2">
          {row.sections.map((section) => {
            const lead = section.teachers.find((one) => one.subject_id === null);
            const others = section.teachers.filter((one) => one.subject_id !== null);
            const title = t('classes.sectionTitle', { name: section.name });
            return (
              <Card key={section.id} title={title} actions={change('section.manage') && <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: title })} onClick={() => setDialog({ kind: 'section', section })}>{t('common.edit')}</Button>}>
                <Facts items={[
                  [t('classes.classTeacher'), lead?.name ?? t('classes.none')], [t('classes.stream'), section.stream ?? '—'],
                  [t('classes.capacity'), section.capacity === null ? '—' : formatNumber(section.capacity)], [t('classes.room'), section.room ?? '—'],
                ]} />
                {others.length > 0 && (
                  <ul className="mt-4 divide-y divide-line border-t border-line" aria-label={t('classes.subjectTeachers')}>
                    {others.map((one) => (
                      <li key={one.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span><span className="font-medium">{one.subject}</span> <span className="text-muted">{one.name}</span></span>
                        {change('subject_teacher.assign') && (
                          <Confirm title={t('classes.removeTeacherTitle', { name: one.name, subject: one.subject })} action={t('classes.remove')} onConfirm={() => removeTeacher.mutateAsync(one.id)}
                            trigger={<Button variant="secondary" size="sm" aria-label={t('classes.removeNamed', { name: `${one.subject}, ${one.name}` })}>{t('classes.remove')}</Button>}>{t('classes.removeTeacherHint')}</Confirm>
                        )}
                      </li>
                    ))}
                  </ul>
                )}
                <div className="mt-5 flex flex-wrap gap-2 empty:hidden">
                  {change('class_teacher.assign') && <Button variant="secondary" size="sm" aria-label={t('classes.setClassTeacherNamed', { name: title })} onClick={() => setDialog({ kind: 'classTeacher', section })}>{t('classes.setClassTeacher')}</Button>}
                  {change('subject_teacher.assign') && row.subjects.length > 0 && <Button variant="secondary" size="sm" aria-label={t('classes.addTeacherNamed', { name: title })} onClick={() => setDialog({ kind: 'subjectTeacher', section })}>{t('classes.addTeacher')}</Button>}
                  {change('section.manage') && section.teachers.length === 0 && (
                    <Confirm title={t('classes.deleteTitle', { name: title })} action={t('classes.delete')} onConfirm={() => removeSection.mutateAsync(section)}
                      trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: title })}>{t('classes.delete')}</Button>}>{t('classes.deleteHint')}</Confirm>
                  )}
                </div>
              </Card>
            );
          })}
        </div>
      </section>
      <Card title={t('nav.subjects')} actions={change('subject.manage') && <Button variant="secondary" onClick={() => setDialog({ kind: 'subjects' })}><Plus aria-hidden />{t('classes.addSubjects')}</Button>}>
        {row.subjects.length === 0 ? <p className="text-muted">{t('classes.noSubjects')}</p> : (
          <ul className="divide-y divide-line">
            {row.subjects.map((subject) => (
              <li key={`${subject.subject_id}:${subject.stream_id}`} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <span className="inline-flex flex-wrap items-center gap-2"><span className="font-medium">{subject.name}</span>
                  {!subject.is_compulsory && <Badge>{t('classes.optional')}</Badge>}{subject.stream_id !== null && <Badge>{streamName(subject.stream_id)}</Badge>}</span>
                {change('subject.manage') && (
                  <Button variant="secondary" size="sm" disabled={setSubjects.isPending} aria-label={t('classes.removeNamed', { name: subject.name })}
                    onClick={() => setSubjects.mutate(row.subjects.filter((other) => other !== subject))}>{t('classes.remove')}</Button>
                )}
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Modal open={dialog !== null} onOpenChange={() => setDialog(null)} title={dialog === null ? '' : {
        rename: t('classes.rename'), section: t(dialog.kind === 'section' && dialog.section ? 'classes.editSection' : 'classes.addSection'),
        classTeacher: t('classes.setClassTeacher'), subjectTeacher: t('classes.addTeacher'), subjects: t('classes.addSubjects'),
      }[dialog.kind]}>
        {dialog?.kind === 'rename' && <RenameForm row={row} onSaved={saved} />}
        {dialog?.kind === 'section' && <SectionForm row={row} section={dialog.section} streams={streams.data ?? []} onSaved={saved} />}
        {dialog?.kind === 'classTeacher' && <ClassTeacherForm section={dialog.section} onSaved={saved} />}
        {dialog?.kind === 'subjectTeacher' && <SubjectTeacherForm row={row} section={dialog.section} onSaved={saved} />}
        {dialog?.kind === 'subjects' && <SubjectsForm row={row} streams={streams.data ?? []} onSaved={saved} />}
      </Modal>
    </Page>
  );
}

type Saved = (message: string) => Promise<void>;
const optionalId = z.string().transform((value) => (value === '' ? null : Number(value)));
const requiredId = z.string().min(1).transform(Number);

function RenameForm({ row, onSaved }: { row: SchoolClass; onSaved: Saved }) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ name: z.string().trim().min(1).max(32) }), { name: row.name });
  return (
    <Form form={form} onSubmit={async (values) => { await api.patch(`/classes/${row.id}`, values); await onSaved(t('classes.saved')); }}>
      <TextField name="name" label={t('classes.name')} maxLength={32} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

const sectionSchema = z.object({
  name: z.string().trim().min(1).max(16), room: z.string().trim().max(32).transform((value) => value || null), stream_id: optionalId,
  capacity: z.string().trim().regex(/^([1-9]\d{0,2})?$/).transform((value) => (value === '' ? null : Number(value))),
});

function SectionForm({ row, section, streams, onSaved }: { row: SchoolClass; section: Section | null; streams: Stream[]; onSaved: Saved }) {
  const { t } = useTranslation();
  const form = useSchemaForm(sectionSchema, { name: section?.name ?? '', capacity: section?.capacity?.toString() ?? '', room: section?.room ?? '', stream_id: section?.stream_id?.toString() ?? '' });
  return (
    <Form form={form} onSubmit={async (values) => {
      await (section ? api.patch(`/sections/${section.id}`, values) : api.post(`/classes/${row.id}/sections`, values));
      await onSaved(t('classes.sectionSaved', { name: values.name }));
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="name" label={t('classes.sectionName')} maxLength={16} />
        <TextField name="capacity" label={t('classes.capacity')} inputMode="numeric" optional />
        <TextField name="room" label={t('classes.room')} maxLength={32} optional />
        {streams.length > 0 && <SelectField name="stream_id" label={t('classes.stream')} placeholder={t('classes.noStream')} options={streams.map(({ id, name }) => [id, name])} optional />}
      </div>
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function useTeachers() {
  return useData<Teacher[]>('/teachers');
}

function ClassTeacherForm({ section, onSaved }: { section: Section; onSaved: Saved }) {
  const query = useTeachers();
  return <Loaded query={query}>{(teachers) => <ClassTeacherFields section={section} teachers={teachers} onSaved={onSaved} />}</Loaded>;
}

function ClassTeacherFields({ section, teachers, onSaved }: { section: Section; teachers: Teacher[]; onSaved: Saved }) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ user_id: optionalId }), { user_id: section.teachers.find((one) => one.subject_id === null)?.user_id.toString() ?? '' });
  return (
    <Form form={form} onSubmit={async (values) => { await api.put(`/sections/${section.id}/class-teacher`, values); await onSaved(t('classes.teacherSaved')); }}>
      <SelectField name="user_id" label={t('classes.classTeacher')} hint={t('classes.teacherHint')} placeholder={t('classes.none')} options={teachers.map(({ user_id, name }) => [user_id, name])} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function SubjectTeacherForm({ row, section, onSaved }: { row: SchoolClass; section: Section; onSaved: Saved }) {
  const { t } = useTranslation();
  const query = useTeachers();
  const form = useSchemaForm(z.object({ subject_id: requiredId, user_id: requiredId }), { subject_id: '', user_id: '' });
  const taught = new Map(row.subjects.filter(({ stream_id }) => stream_id === null || stream_id === section.stream_id).map((subject) => [subject.subject_id, subject.name]));
  return (
    <Loaded query={query}>
      {(teachers) => (
        <Form form={form} onSubmit={async (values) => { await api.post(`/sections/${section.id}/teachers`, values); await onSaved(t('classes.teacherSaved')); }}>
          <SelectField name="subject_id" label={t('classes.subject')} placeholder={t('common.choose')} options={[...taught]} />
          <SelectField name="user_id" label={t('classes.teacher')} hint={t('classes.teacherHint')} placeholder={t('common.choose')} options={teachers.map(({ user_id, name }) => [user_id, name])} />
          <SubmitButton>{t('classes.addTeacher')}</SubmitButton>
        </Form>
      )}
    </Loaded>
  );
}

function SubjectsForm({ row, streams, onSaved }: { row: SchoolClass; streams: Stream[]; onSaved: Saved }) {
  const { t } = useTranslation();
  const query = useData<Subject[]>('/subjects?per_page=100');
  const form = useSchemaForm(z.object({ subject_ids: z.array(z.string()).min(1), stream_id: optionalId, is_compulsory: z.boolean() }), { subject_ids: [], stream_id: '', is_compulsory: true });
  return (
    <Loaded query={query}>
      {(all) => (
        <Form form={form} onSubmit={async ({ subject_ids, stream_id, is_compulsory }) => {
          const added = subject_ids.map((subject) => ({ subject_id: Number(subject), stream_id, is_compulsory }));
          const kept = row.subjects.filter((one) => !added.some((other) => other.subject_id === one.subject_id && other.stream_id === one.stream_id));
          await api.put(`/classes/${row.id}/subjects`, { subjects: [...kept.map((one) => ({ subject_id: one.subject_id, stream_id: one.stream_id, is_compulsory: one.is_compulsory })), ...added] });
          await onSaved(t('classes.subjectsSaved'));
        }}>
          <CheckGroup name="subject_ids" label={t('nav.subjects')} hint={all.length === 0 ? t('classes.subjectsFirst') : undefined} options={all.map(({ id, name }) => [id, name])} />
          {streams.length > 0 && <SelectField name="stream_id" label={t('classes.stream')} placeholder={t('classes.everyStream')} options={streams.map(({ id, name }) => [id, name])} />}
          <CheckField name="is_compulsory" label={t('classes.compulsory')} hint={t('classes.compulsoryHint')} />
          <SubmitButton>{t('classes.addSubjects')}</SubmitButton>
        </Form>
      )}
    </Loaded>
  );
}
