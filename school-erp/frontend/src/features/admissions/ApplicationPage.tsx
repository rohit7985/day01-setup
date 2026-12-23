import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { useCan, useCanChange } from '@/features/auth/session';
import { DocumentRows } from '@/features/students/DocumentList';
import { ConsentFields, DuplicateNotice, chosenId, optionalNumber, useDuplicateCheck, useSections } from '@/features/students/fields';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { formatDate, formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card, Facts, Notice } from '@/shared/ui/surface';
import { ApplicationForm } from './ApplyPage';
import { useYears } from './fields';
import { StepPill } from './StepPill';
import type { Application, Step } from './types';

export function ApplicationPage() {
  const { id } = useParams();
  const query = useData<Application>(`/applications/${id}`);
  return <Loaded query={query}>{(row) => <Detail row={row} />}</Loaded>;
}

/** Each step: its address, who may take it, and whether something is written with it. */
const moves = {
  submitted: { path: 'submit', permission: 'application.update', asks: false }, verified: { path: 'verify', permission: 'admission_document.verify', asks: false },
  assessed: { path: 'assess', permission: 'admission_document.verify', asks: true }, approved: { path: 'approve', permission: 'application.approve', asks: false },
  rejected: { path: 'reject', permission: 'application.reject', asks: true }, withdrawn: { path: 'withdraw', permission: 'application.update', asks: true }, enrolled: { path: 'enrol', permission: 'admission.enroll', asks: true },
} as const satisfies Record<Exclude<Step, 'draft'>, { path: string; permission: string; asks: boolean }>;
type Move = keyof typeof moves;

const refresh = ['/applications', '/dashboard', '/students'];

function Detail({ row }: { row: Application }) {
  const { t } = useTranslation();
  const can = useCan();
  const change = useCanChange();
  const [dialog, setDialog] = useState<Move | 'edit' | null>(null);
  const years = useYears();
  const saved = useSave(refresh, () => setDialog(null));
  const move = useAction((to: Move) => api.post(`/applications/${row.id}/${moves[to].path}`), { success: t('applications.moved'), refresh });
  const possible = row.next.filter((step): step is Move => step !== 'draft' && change(moves[step].permission));
  const editable = ['draft', 'submitted', 'verified', 'assessed'].includes(row.status) && change('application.update');
  const address = [row.address_line1, row.address_line2, row.city, row.state, row.pin_code].filter(Boolean).join(', ') || null;
  const missing = row.requirements.filter((paper) => paper.is_mandatory && !row.documents.some((document) => document.requirement_id === paper.id && document.verified_at));
  return (
    <Page title={row.name} purpose={`${row.application_no} · ${t('classes.level', { level: row.class_level })}, ${row.session}`} back={{ to: '/applications', label: t('nav.applications') }} action={<StepPill step={row.status} />}>
      {row.student_id !== null && <Notice tone="green" action={can('student.view') && <Button asChild variant="secondary" size="sm"><Link to={`/students/${row.student_id}`}>{t('applications.openStudent')}</Link></Button>}>{t('applications.isStudent')}</Notice>}
      {row.status === 'rejected' && <Notice tone="red">{t('applications.refusedBecause', { reason: row.decision_reason })}</Notice>}
      {row.status === 'submitted' && missing.length > 0 && <Notice tone="amber">{t('applications.missing', { names: missing.map(({ name }) => name).join(', ') })}</Notice>}
      {(possible.length > 0 || editable) && (
        <div className="flex flex-wrap gap-2">
          {possible.map((step) => (
            <Button key={step} variant={step === 'rejected' || step === 'withdrawn' ? 'secondary' : 'primary'} busy={move.isPending && move.variables === step} onClick={() => (moves[step].asks ? setDialog(step) : move.mutate(step))}>{t(`applications.do.${step}`)}</Button>
          ))}
          {editable && <Button variant="secondary" onClick={() => setDialog('edit')}>{t('common.edit')}</Button>}
        </div>
      )}
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <Card title={t('students.child')}><Facts items={[[t('students.dob'), formatDate(row.dob)], [t('students.gender'), t(`students.genders.${row.gender}`)], [t('students.previousSchool'), row.previous_school_name], [t('students.addressTitle'), address]]} /></Card>
        <Card title={t('students.guardian')}><Facts items={[[t('fields.name'), row.guardian_name], [t('students.relation'), t(`students.relations.${row.guardian_relation}`)], [t('fields.phone'), <a key="tel" className="underline" href={`tel:${row.mobile}`}>{row.mobile}</a>], [t('fields.email'), row.email]]} /></Card>
        <Card title={t('documents.title')} description={t('documents.hint')} className="lg:col-span-2">
          <DocumentRows documents={row.documents} item={(id) => `/applications/${row.id}/documents/${id}`} upload={`/applications/${row.id}/documents`} refresh={[`/applications/${row.id}`]}
            canUpload={editable} canCheck={editable && change('admission_document.verify')} requirements={row.requirements} />
        </Card>
        <Card title={t('applications.history')} className="lg:col-span-2">
          <ol className="divide-y divide-line">
            {row.events.map((event, index) => (
              <li key={index} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 first:pt-0"><StepPill step={event.to} /><span className="text-sm text-muted">{formatDateTime(event.at)}{event.by && ` · ${event.by}`}</span>{event.remarks && <span className="w-full">{event.remarks}</span>}</li>
            ))}
          </ol>
        </Card>
      </div>
      <Modal open={dialog !== null} onOpenChange={() => setDialog(null)} title={dialog === null ? '' : dialog === 'edit' ? t('applications.edit') : t(`applications.do.${dialog}`)}>
        {dialog === 'edit' && <Loaded query={years}>{(all) => <ApplicationForm years={all} application={row} label={t('common.save')} onSubmit={async (values) => { await api.patch(`/applications/${row.id}`, values); await saved(t('applications.saved')); }} />}</Loaded>}
        {dialog === 'enrolled' && <EnrolForm row={row} onSaved={saved} />}
        {(dialog === 'rejected' || dialog === 'withdrawn' || dialog === 'assessed') && <RemarksForm row={row} step={dialog} onSaved={saved} />}
      </Modal>
    </Page>
  );
}

type Saved = (message: string) => Promise<void>;

function RemarksForm({ row, step, onSaved }: { row: Application; step: 'rejected' | 'withdrawn' | 'assessed'; onSaved: Saved }) {
  const { t } = useTranslation();
  const needed = step === 'rejected';
  const form = useSchemaForm(z.object({ remarks: z.string().trim().min(needed ? 1 : 0).max(255).transform((value) => value || null) }), { remarks: '' });
  return (
    <Form form={form} onSubmit={async (values) => { await api.post(`/applications/${row.id}/${moves[step].path}`, values); await onSaved(t('applications.moved')); }}>
      <TextField name="remarks" label={t(step === 'assessed' ? 'applications.assessment' : 'students.reason')} optional={!needed} />
      <SubmitButton danger={step !== 'assessed'}>{t(`applications.do.${step}`)}</SubmitButton>
    </Form>
  );
}

const enrolSchema = z.object({ section_id: chosenId, roll_no: optionalNumber, consents: z.array(z.string()) });

function EnrolForm({ row, onSaved }: { row: Application; onSaved: Saved }) {
  const { t } = useTranslation();
  const sections = useSections(row.academic_session_id, row.class_level);
  const form = useSchemaForm(enrolSchema, { section_id: '', roll_no: '', consents: [] });
  const check = useDuplicateCheck(async (values: z.output<typeof enrolSchema>, allow) => {
    await api.post(`/applications/${row.id}/enrol`, { ...values, allow_duplicate: allow });
    await onSaved(t('applications.enrolled'));
  });
  return (
    <Form form={form} onSubmit={(values) => check.submit(values)}>
      {sections.length === 0 && <Notice tone="amber">{t('applications.noSections')}</Notice>}
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField name="section_id" label={t('students.section')} placeholder={t('common.choose')} options={sections} />
        <TextField name="roll_no" inputMode="numeric" label={t('students.rollNo')} optional />
      </div>
      <ConsentFields />
      <DuplicateNotice check={check} />
      <SubmitButton>{t('applications.do.enrolled')}</SubmitButton>
    </Form>
  );
}
