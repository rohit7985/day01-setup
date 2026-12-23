import { useQueryClient } from '@tanstack/react-query';
import { useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { AttendanceHistory } from '@/features/attendance/AttendanceHistory';
import { useCan, useCanChange } from '@/features/auth/session';
import { api, buildUrl } from '@/shared/api/client';
import { refreshPaths, useAction, useData } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { CheckField, Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { Badge, Card, Facts } from '@/shared/ui/surface';
import { DocumentList } from './DocumentList';
import { AddressFields, ChildFields, ConsentFields, RegisterFields, childDefaults, childShape, chosenId, optionalEmail, optionalNumber, registerDefaults, registerShape, useRelations, useSections, requiredPhone } from './fields';
import { leftStatuses, purposes, type Guardian, type Student, type StudentRow } from './types';

const isFull = (student: StudentRow | Student): student is Student => 'dob' in student;
type Dialog = 'edit' | 'place' | 'leave' | 'return' | 'guardian' | 'link' | 'consent' | Guardian;

export function StudentPage() {
  const { id } = useParams();
  const query = useData<StudentRow | Student>(`/students/${id}`);
  return <Loaded query={query}>{(student) => (isFull(student) ? <FullRecord student={student} /> : <BasicRecord student={student} />)}</Loaded>;
}

const useBack = () => ({ to: '/students', label: useTranslation().t('nav.students') });
const place = (student: StudentRow) => (student.class ? `${student.class} ${student.section}` : '—');

/** For people who only need to find a child: a librarian, for example. */
function BasicRecord({ student }: { student: StudentRow }) {
  const { t } = useTranslation();
  return (
    <Page title={student.name} back={useBack()} action={<StatusPill status={student.status} />}>
      <Card><Facts items={[[t('students.admissionNo'), student.admission_number], [t('classes.class'), place(student)], [t('students.rollNo'), student.roll_no], [t('students.guardian'), student.guardian && `${student.guardian.name}, ${student.guardian.mobile}`]]} /></Card>
    </Page>
  );
}

function FullRecord({ student }: { student: Student }) {
  const { t } = useTranslation();
  const can = useCan();
  const change = useCanChange();
  const [dialog, setDialog] = useState<Dialog | null>(null);
  const saved = useSave(['/students', '/dashboard', '/reports', '/guardians', '/attendance'], () => setDialog(null));
  const edit = change('student.update');
  const active = student.status === 'active';
  const removeGuardian = useAction((guardian: Guardian) => api.delete(`/students/${student.id}/guardians/${guardian.id}`), { success: t('students.guardianRemoved'), refresh: ['/students'] });
  const address = [student.address_line1, student.address_line2, student.city, student.state, student.pin_code].filter(Boolean).join(', ') || null;
  const titles: Record<Extract<Dialog, string>, string> = {
    edit: t('students.edit'), place: t('students.changePlace'), leave: t('students.leave'), return: t('students.comeBack'), guardian: t('students.addGuardian'), link: t('students.linkGuardian'), consent: t('consent.change'),
  };
  return (
    <Page title={student.name} back={useBack()} action={(
      <div className="flex flex-wrap gap-2">
        {edit && <Button variant="secondary" onClick={() => setDialog('edit')}>{t('students.edit')}</Button>}
        {active && student.class !== null && change('student.transfer') && <Button variant="secondary" onClick={() => setDialog('place')}>{t('students.changePlace')}</Button>}
        {change('student.deactivate') && <Button variant="secondary" onClick={() => setDialog(active ? 'leave' : 'return')}>{t(active ? 'students.leave' : 'students.comeBack')}</Button>}
      </div>
    )}>
      <div className="flex flex-wrap items-center gap-5">
        <Photo student={student} editable={edit} />
        <div className="space-y-1">
          <p className="text-lg font-medium">{place(student)}{student.roll_no !== null && ` · ${t('students.rollShort', { number: student.roll_no })}`}</p>
          <p className="text-muted">{t('students.numberShort', { number: student.admission_number })}</p>
          <p className="flex flex-wrap items-center gap-2"><StatusPill status={student.status} />{student.left_on && <span className="text-sm text-muted">{t('students.leftOn', { date: formatDate(student.left_on), reason: student.leaving_reason ?? '—' })}</span>}</p>
        </div>
      </div>
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <Card title={t('students.details')}>
          <Facts items={[
            [t('students.dob'), formatDate(student.dob)], [t('students.gender'), t(`students.genders.${student.gender}`)], [t('students.bloodGroup'), student.blood_group],
            [t('students.admittedOn'), formatDate(student.admitted_on)], [t('students.addressTitle'), address], [t('students.ownMobile'), student.mobile], [t('students.ownEmail'), student.email], [t('students.previousSchool'), student.previous_school_name],
          ]} />
        </Card>
        <Card title={t('students.guardians')} actions={(
          <div className="flex flex-wrap gap-2 empty:hidden">
            {edit && <Button variant="secondary" size="sm" onClick={() => setDialog('guardian')}>{t('students.addGuardian')}</Button>}
            {change('student.sibling_link') && <Button variant="secondary" size="sm" onClick={() => setDialog('link')}>{t('students.linkGuardian')}</Button>}
          </div>
        )}>
          <ul className="divide-y divide-line">
            {student.guardians.map((guardian) => (
              <li key={guardian.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0">
                <div>
                  <p className="flex flex-wrap items-center gap-2 font-medium">{guardian.name}{guardian.is_primary && <Badge tone="green">{t('students.main')}</Badge>}{guardian.is_emergency_contact && <Badge>{t('students.emergency')}</Badge>}</p>
                  <p className="text-sm text-muted">{t(`students.relations.${guardian.relation}`)} · <a className="underline" href={`tel:${guardian.mobile}`}>{guardian.mobile}</a>{guardian.email && ` · ${guardian.email}`}</p>
                </div>
                {edit && (
                  <div className="flex gap-2">
                    <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: guardian.name })} onClick={() => setDialog(guardian)}>{t('common.edit')}</Button>
                    {!guardian.is_primary && (
                      <Confirm title={t('students.removeGuardianTitle', { name: guardian.name })} action={t('classes.remove')} onConfirm={() => removeGuardian.mutateAsync(guardian)}
                        trigger={<Button variant="secondary" size="sm" aria-label={t('classes.removeNamed', { name: guardian.name })}>{t('classes.remove')}</Button>}>{t('students.removeGuardianHint')}</Confirm>
                    )}
                  </div>
                )}
              </li>
            ))}
          </ul>
          {student.siblings.length > 0 && <p className="mt-3 text-sm">{t('students.siblings')} {student.siblings.map((other, index) => <span key={other.id}>{index > 0 && ', '}<Link className="text-primary underline underline-offset-4" to={`/students/${other.id}`}>{other.name}</Link></span>)}</p>}
        </Card>
        <Card title={t('consent.title')} actions={edit && student.guardians.length > 0 && <Button variant="secondary" size="sm" onClick={() => setDialog('consent')}>{t('consent.change')}</Button>}>
          <Facts items={purposes.map((purpose) => {
            const given = student.consents.find((row) => row.purpose === purpose && row.withdrawn_at === null);
            const ended = student.consents.filter((row) => row.purpose === purpose && row.withdrawn_at !== null).at(-1);
            const text = given ? t('consent.given', { date: formatDate(given.granted_at), name: given.guardian }) : ended ? t('consent.withdrawn', { date: formatDate(ended.withdrawn_at) }) : t('consent.none');
            return [t(`consent.short.${purpose}`), text];
          })} />
        </Card>
        <Card title={t('students.history')}>
          <ul className="divide-y divide-line">
            {student.enrollments.map((row) => (
              <li key={row.id} className="flex flex-wrap items-baseline justify-between gap-2 py-2 first:pt-0">
                <span className="font-medium">{row.session}</span>
                <span>{row.class} {row.section}{row.roll_no !== null && ` · ${t('students.rollShort', { number: row.roll_no })}`} <span className="text-sm text-muted">{t(`students.entry.${row.entry_type}`)}</span></span>
              </li>
            ))}
          </ul>
        </Card>
        {can('attendance.view') && <Card title={t('nav.attendance')} className="lg:col-span-2"><AttendanceHistory studentId={student.id} /></Card>}
        {can('student.document.upload') && <Card title={t('documents.title')} description={t('documents.hint')} className="lg:col-span-2"><StudentDocuments studentId={student.id} editable={change('student.document.upload')} /></Card>}
      </div>
      <Modal open={dialog !== null} onOpenChange={() => setDialog(null)} title={dialog === null ? '' : typeof dialog === 'string' ? titles[dialog] : t('common.editNamed', { name: dialog.name })}>
        {dialog === 'edit' && <EditForm student={student} onSaved={saved} />}
        {dialog === 'place' && <PlaceForm student={student} onSaved={saved} />}
        {dialog === 'leave' && <LeaveForm student={student} onSaved={saved} />}
        {dialog === 'return' && <ReturnForm student={student} onSaved={saved} />}
        {dialog === 'consent' && <ConsentForm student={student} onSaved={saved} />}
        {dialog === 'link' && <LinkForm student={student} onSaved={saved} />}
        {(dialog === 'guardian' || typeof dialog === 'object') && dialog !== null && <GuardianForm student={student} guardian={typeof dialog === 'object' ? dialog : null} onSaved={saved} />}
      </Modal>
    </Page>
  );
}

function Photo({ student, editable }: { student: Student; editable: boolean }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const file = useRef<HTMLInputElement>(null);
  const [version, setVersion] = useState(0);
  const done = { onDone: () => { setVersion(version + 1); void refreshPaths(client, ['/students']); } };
  const upload = useAction((photo: File) => { const body = new FormData(); body.set('photo', photo); return api.post(`/students/${student.id}/photo`, body); }, { success: t('students.photoSaved'), ...done });
  const remove = useAction(() => api.delete(`/students/${student.id}/photo`), { success: t('students.photoRemoved'), ...done });
  return (
    <div className="flex items-center gap-3">
      {student.has_photo ? <img src={buildUrl(`/students/${student.id}/photo`, { v: undefined })} key={version} alt={t('students.photoOf', { name: student.name })} className="size-24 rounded-xl border border-line object-cover" />
        : <span aria-hidden className="grid size-24 place-items-center rounded-xl bg-raised text-3xl font-semibold text-muted">{student.first_name[0]}</span>}
      {editable && (
        <div className="flex flex-col gap-2">
          <input ref={file} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" tabIndex={-1} aria-label={t('students.photo')}
            onChange={(event) => { const chosen = event.target.files?.[0]; if (chosen) upload.mutate(chosen); event.target.value = ''; }} />
          <Button variant="secondary" size="sm" busy={upload.isPending} onClick={() => file.current?.click()}>{t(student.has_photo ? 'students.photoReplace' : 'students.photoAdd')}</Button>
          {student.has_photo && <Button variant="ghost" size="sm" busy={remove.isPending} onClick={() => remove.mutate()}>{t('students.photoRemove')}</Button>}
        </div>
      )}
    </div>
  );
}

type Props = { student: Student; onSaved: (message: string) => Promise<void> };
const editSchema = z.object({ ...childShape, ...registerShape, admission_number: z.string().trim().min(1).max(32), admitted_on: z.string().min(1) });

function EditForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const form = useSchemaForm(editSchema, { ...childDefaults(student), ...registerDefaults(student), admission_number: student.admission_number, admitted_on: student.admitted_on });
  return (
    <Form form={form} onSubmit={async (values) => { await api.patch(`/students/${student.id}`, values); await onSaved(t('students.saved')); }}>
      <ChildFields /><RegisterFields />
      <div className="grid gap-4 sm:grid-cols-2"><TextField name="admission_number" label={t('students.admissionNo')} /><TextField name="admitted_on" type="date" label={t('students.admittedOn')} /></div>
      <AddressFields />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function PlaceForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const sections = useSections();
  const form = useSchemaForm(z.object({ section_id: chosenId, roll_no: optionalNumber }), { section_id: String(student.section_id ?? ''), roll_no: String(student.roll_no ?? '') });
  return (
    <Form form={form} onSubmit={async (values) => { await api.put(`/students/${student.id}/place`, values); await onSaved(t('students.placeSaved')); }}>
      <SelectField key={sections.length} name="section_id" label={t('students.section')} placeholder={t('common.choose')} options={sections} />
      <TextField name="roll_no" inputMode="numeric" label={t('students.rollNo')} optional />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function LeaveForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ status: z.string().min(1), left_on: z.string().min(1), reason: z.string().trim().min(1).max(255) }), { status: '', left_on: '', reason: '' });
  return (
    <Form form={form} onSubmit={async (values) => { await api.post(`/students/${student.id}/leave`, values); await onSaved(t('students.leftSaved')); }}>
      <p className="text-muted">{t('students.leaveHint')}</p>
      <SelectField name="status" label={t('students.leaveAs')} placeholder={t('common.choose')} options={leftStatuses.map((status) => [status, t(`status.${status}`)])} />
      <TextField name="left_on" type="date" label={t('students.lastDay')} />
      <TextField name="reason" label={t('students.reason')} />
      <SubmitButton danger>{t('students.leave')}</SubmitButton>
    </Form>
  );
}

function ReturnForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ section_id: chosenId }), { section_id: '' });
  return (
    <Form form={form} onSubmit={async (values) => { await api.post(`/students/${student.id}/return`, values); await onSaved(t('students.returned')); }}>
      <SelectField name="section_id" label={t('students.section')} placeholder={t('common.choose')} options={useSections()} />
      <SubmitButton>{t('students.comeBack')}</SubmitButton>
    </Form>
  );
}

const guardianSchema = z.object({ name: z.string().trim().min(1).max(255), mobile: requiredPhone, email: optionalEmail, relation: z.string().min(1), is_primary: z.boolean(), is_emergency_contact: z.boolean() });

function GuardianForm({ student, guardian, onSaved }: Props & { guardian: Guardian | null }) {
  const { t } = useTranslation();
  const form = useSchemaForm(guardianSchema, { name: guardian?.name ?? '', mobile: guardian?.mobile ?? '', email: guardian?.email ?? '', relation: guardian?.relation ?? '', is_primary: guardian?.is_primary ?? false, is_emergency_contact: guardian?.is_emergency_contact ?? false });
  return (
    <Form form={form} onSubmit={async (values) => {
      await (guardian ? api.patch(`/students/${student.id}/guardians/${guardian.id}`, values) : api.post(`/students/${student.id}/guardians`, values));
      await onSaved(t('students.guardianSaved'));
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="name" label={t('fields.fullName')} />
        <SelectField name="relation" label={t('students.relation')} placeholder={t('common.choose')} options={useRelations()} />
        <TextField name="mobile" type="tel" inputMode="tel" label={t('fields.phone')} />
        <TextField name="email" type="email" label={t('fields.email')} optional />
      </div>
      <CheckField name="is_primary" label={t('students.mainGuardian')} hint={t('students.mainHint')} />
      <CheckField name="is_emergency_contact" label={t('students.emergency')} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

/** A parent who already has a child here is linked, not typed again, so brothers and sisters stay together. */
function LinkForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const [words, setWords] = useState('');
  const query = useData<{ id: number; name: string; mobile: string; children: string[] }[]>(`/guardians?q=${encodeURIComponent(words.trim())}&per_page=20`, words.trim().length >= 3);
  const form = useSchemaForm(z.object({ guardian_id: chosenId, relation: z.string().min(1) }), { guardian_id: '', relation: '' });
  const found = words.trim().length >= 3 ? (query.data ?? []).filter(({ id }) => !student.guardians.some((guardian) => guardian.id === id)) : [];
  return (
    <Form form={form} onSubmit={async ({ guardian_id, relation }) => { await api.put(`/students/${student.id}/guardians/${guardian_id}`, { relation }); await onSaved(t('students.guardianSaved')); }}>
      <label className="block"><span className="mb-1 block font-medium">{t('students.findGuardian')}</span>
        <input type="search" value={words} maxLength={100} onChange={(event) => { setWords(event.target.value); form.setValue('guardian_id', ''); }} className="h-11 w-full rounded-lg border border-control bg-surface px-3" />
      </label>
      <SelectField name="guardian_id" label={t('students.guardian')} placeholder={found.length > 0 ? t('common.choose') : t('students.typeToFind')} options={found.map((row) => [row.id, `${row.name}, ${row.mobile} (${row.children.join(', ')})`])} />
      <SelectField name="relation" label={t('students.relation')} placeholder={t('common.choose')} options={useRelations()} />
      <SubmitButton>{t('students.linkGuardian')}</SubmitButton>
    </Form>
  );
}

function ConsentForm({ student, onSaved }: Props) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ guardian_id: chosenId, purposes: z.array(z.string()) }), {
    guardian_id: String(student.guardians.find(({ is_primary }) => is_primary)?.id ?? ''), purposes: student.consents.filter(({ withdrawn_at }) => withdrawn_at === null).map(({ purpose }) => purpose),
  });
  return (
    <Form form={form} onSubmit={async (values) => { await api.put(`/students/${student.id}/consents`, values); await onSaved(t('consent.saved')); }}>
      <SelectField name="guardian_id" label={t('consent.who')} options={student.guardians.map(({ id, name }) => [id, name])} />
      <ConsentFields name="purposes" />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}

function StudentDocuments({ studentId, editable }: { studentId: number; editable: boolean }): ReactNode {
  const path = `/students/${studentId}/documents`;
  return <DocumentList list={path} item={(id) => `/student-documents/${id}`} canUpload={editable} canCheck={editable} />;
}
