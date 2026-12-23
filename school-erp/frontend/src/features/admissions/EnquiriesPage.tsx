import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { z } from 'zod';
import type { AcademicSession } from '@/features/academics/types';
import { useSave } from '@/features/academics/useSave';
import { useCanChange } from '@/features/auth/session';
import { chosenId, optionalEmail, optionalText, requiredPhone } from '@/features/students/fields';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextArea, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';
import { YearAndClass, useYears } from './fields';
import { sources, type Enquiry } from './types';

export function EnquiriesPage() {
  const { t } = useTranslation();
  const change = useCanChange();
  const state = useListState(['status', 'due']);
  const query = useList<Enquiry>('/enquiries', state.params);
  const years = useYears();
  const [editing, setEditing] = useState<Enquiry | 'new' | null>(null);
  const status = useAction((row: Enquiry) => api.patch(`/enquiries/${row.id}`, { status: row.status === 'open' ? 'closed' : 'open' }), { success: t('enquiries.saved'), refresh: ['/enquiries', '/dashboard'] });
  const add = change('enquiry.create') && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('enquiries.add')}</Button>;
  return (
    <Page title={t('nav.enquiries')} purpose={t('enquiries.purpose')} action={add}>
      <ListView caption={t('nav.enquiries')} query={query} state={state} empty={{ title: t('enquiries.empty'), text: t('enquiries.emptyHint'), action: add }} filters={<>
        <SearchBox state={state} label={t('enquiries.search')} />
        <FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={(['open', 'converted', 'closed'] as const).map((value) => [value, t(`status.${value}`)])} />
        <FilterSelect state={state} name="due" label={t('enquiries.followUp')} all={t('common.all')} options={[['1', t('enquiries.due')]]} />
      </>} columns={[
        { key: 'child', header: t('enquiries.child'), cell: (row) => <>{row.child_name}<span className="block text-sm font-normal text-muted">{t('classes.level', { level: row.class_level })}, {row.session}</span></> },
        { key: 'guardian', header: t('students.guardian'), cell: (row) => <>{row.guardian_name}<span className="block text-sm text-muted">{row.mobile}</span></> },
        { key: 'source', header: t('enquiries.source'), cell: (row) => t(`enquiries.sources.${row.source}`) },
        { key: 'follow', header: t('enquiries.followUp'), cell: (row) => formatDate(row.follow_up_on) },
        { key: 'status', header: t('fields.status'), cell: (row) => <StatusPill status={row.status} /> },
        ...(change('enquiry.create') || change('enquiry.convert') ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (row: Enquiry) => row.status === 'converted' ? '—' : (
          <span className="inline-flex flex-wrap justify-end gap-2">
            {row.status === 'open' && change('enquiry.convert') && <Button asChild size="sm"><Link to={`/enquiries/${row.id}/apply`} state={row} aria-label={t('enquiries.applyNamed', { name: row.child_name })}>{t('enquiries.apply')}</Link></Button>}
            {change('enquiry.create') && <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: row.child_name })} onClick={() => setEditing(row)}>{t('common.edit')}</Button>}
            {change('enquiry.create') && <Button variant="secondary" size="sm" aria-label={t(row.status === 'open' ? 'enquiries.closeNamed' : 'enquiries.reopenNamed', { name: row.child_name })} onClick={() => status.mutate(row)}>{t(row.status === 'open' ? 'enquiries.close' : 'enquiries.reopen')}</Button>}
          </span>
        ) }] : []),
      ]} />
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={editing === 'new' ? t('enquiries.add') : t('enquiries.edit')}>
        {editing && <Loaded query={years}>{(all) => <EnquiryForm enquiry={editing === 'new' ? null : editing} years={all} onDone={() => setEditing(null)} />}</Loaded>}
      </Modal>
    </Page>
  );
}

const schema = z.object({
  child_name: z.string().trim().min(1).max(255), academic_session_id: chosenId, class_level: chosenId, guardian_name: z.string().trim().min(1).max(255), mobile: requiredPhone, email: optionalEmail,
  source: z.string().min(1), follow_up_on: z.string().transform((value) => value || null), notes: optionalText(2000),
});

function EnquiryForm({ enquiry, years, onDone }: { enquiry: Enquiry | null; years: AcademicSession[]; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(schema, {
    child_name: enquiry?.child_name ?? '', academic_session_id: String(enquiry?.academic_session_id ?? ''), class_level: String(enquiry?.class_level ?? ''), guardian_name: enquiry?.guardian_name ?? '', mobile: enquiry?.mobile ?? '',
    email: enquiry?.email ?? '', source: enquiry?.source ?? '', follow_up_on: enquiry?.follow_up_on ?? '', notes: enquiry?.notes ?? '',
  });
  const save = useSave(['/enquiries', '/dashboard'], onDone);
  return (
    <Form form={form} onSubmit={async (values) => { await (enquiry ? api.patch(`/enquiries/${enquiry.id}`, values) : api.post('/enquiries', values)); await save(t('enquiries.saved')); }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="child_name" label={t('enquiries.child')} className="sm:col-span-2" />
        <YearAndClass years={years} />
        <TextField name="guardian_name" label={t('students.guardian')} />
        <TextField name="mobile" type="tel" inputMode="tel" label={t('fields.phone')} />
        <TextField name="email" type="email" label={t('fields.email')} optional />
        <SelectField name="source" label={t('enquiries.source')} placeholder={t('common.choose')} options={sources.map((source) => [source, t(`enquiries.sources.${source}`)])} />
        <TextField name="follow_up_on" type="date" label={t('enquiries.followUp')} optional />
      </div>
      <TextArea name="notes" label={t('enquiries.notes')} rows={3} optional />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}
