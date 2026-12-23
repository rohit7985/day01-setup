import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { z } from 'zod';
import type { AcademicSession } from '@/features/academics/types';
import { useSave } from '@/features/academics/useSave';
import { useCan } from '@/features/auth/session';
import { AddressFields, ChildFields, childDefaults, childShape, chosenId, optionalEmail, useRelations, requiredPhone } from '@/features/students/fields';
import { api } from '@/shared/api/client';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card } from '@/shared/ui/surface';
import { YearAndClass, useYears } from './fields';
import type { Application, Enquiry } from './types';

const schema = z.object({
  ...childShape, academic_session_id: chosenId, class_level: chosenId, guardian_name: z.string().trim().min(1).max(255), guardian_relation: z.string().min(1), mobile: requiredPhone, email: optionalEmail,
});

export function ApplyPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const years = useYears();
  const save = useSave(['/applications', '/dashboard'], () => undefined);
  return (
    <Page title={t('applications.add')} back={{ to: '/applications', label: t('nav.applications') }}>
      <Loaded query={years}>{(all) => <ApplicationForm years={all} label={t('applications.add')} onSubmit={async (values) => {
        const { data } = await api.post<{ data: Application }>('/applications', values);
        await save(t('applications.added', { number: data.application_no }));
        void navigate(`/applications/${data.id}`);
      }} />}</Loaded>
    </Page>
  );
}

/** What the family already told us is filled in; the rest is asked now. */
export function ConvertPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const navigate = useNavigate();
  const can = useCan();
  const enquiry = useLocation().state as Enquiry | null;
  const years = useYears();
  const save = useSave(['/applications', '/enquiries', '/dashboard'], () => undefined);
  return (
    <Page title={t('enquiries.apply')} purpose={enquiry?.child_name} back={{ to: '/enquiries', label: t('nav.enquiries') }}>
      <Loaded query={years}>{(all) => <ApplicationForm years={all} label={t('applications.add')} enquiry={enquiry} onSubmit={async (values) => {
        const { data } = await api.post<{ data: Application }>(`/enquiries/${id}/application`, values);
        await save(t('applications.added', { number: data.application_no }));
        void navigate(can('application.view') ? `/applications/${data.id}` : '/enquiries');
      }} />}</Loaded>
    </Page>
  );
}

export function ApplicationForm({ years, application, enquiry, label, onSubmit }: {
  years: AcademicSession[]; application?: Application; enquiry?: Enquiry | null; label: string; onSubmit: (values: z.output<typeof schema>) => Promise<void>;
}) {
  const { t } = useTranslation();
  const known = application ?? enquiry;
  const [first, ...rest] = (enquiry?.child_name ?? '').split(/\s+/);
  const form = useSchemaForm(schema, {
    ...childDefaults(application), ...(enquiry && !application ? { first_name: first ?? '', last_name: rest.join(' '), dob: enquiry.dob ?? '' } : {}),
    academic_session_id: String(known?.academic_session_id ?? ''), class_level: String(known?.class_level ?? ''), guardian_name: known?.guardian_name ?? '', mobile: known?.mobile ?? '', email: known?.email ?? '', guardian_relation: application?.guardian_relation ?? '',
  });
  return (
    <Form form={form} onSubmit={onSubmit} className="space-y-6">
      <Card title={t('applications.wanted')}><div className="grid gap-4 sm:grid-cols-2"><YearAndClass years={years} /></div></Card>
      <Card title={t('students.child')}><ChildFields /></Card>
      <Card title={t('students.guardian')}>
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField name="guardian_name" label={t('fields.fullName')} />
          <SelectField name="guardian_relation" label={t('students.relation')} placeholder={t('common.choose')} options={useRelations()} />
          <TextField name="mobile" type="tel" inputMode="tel" label={t('fields.phone')} />
          <TextField name="email" type="email" label={t('fields.email')} optional />
        </div>
      </Card>
      <Card title={t('students.addressTitle')}><AddressFields /></Card>
      <SubmitButton>{label}</SubmitButton>
    </Form>
  );
}
