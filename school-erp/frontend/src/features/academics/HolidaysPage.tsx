import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { FilterDate, ListView } from '@/shared/ui/table';
import { holidayTypes, type Holiday } from './types';
import { useSave } from './useSave';

export function HolidaysPage() {
  const { t, i18n } = useTranslation();
  const editable = useCanChange()('holiday_calendar.manage');
  const state = useListState(['from', 'to']);
  const query = useList<Holiday>('/holidays', state.params);
  const [editing, setEditing] = useState<Holiday | 'new' | null>(null);
  const remove = useAction((holiday: Holiday) => api.delete(`/holidays/${holiday.id}`), { success: t('holidays.deleted'), refresh: ['/holidays'] });
  const nameOf = (holiday: Holiday) => (i18n.resolvedLanguage === 'hi' && holiday.name_hi) || holiday.name;
  const add = editable && <Button onClick={() => setEditing('new')}><Plus aria-hidden />{t('holidays.add')}</Button>;
  return (
    <Page title={t('nav.holidays')} purpose={t('holidays.purpose')} action={add}>
      <ListView caption={t('nav.holidays')} query={query} state={state} empty={{ title: t('holidays.empty'), text: t('holidays.emptyHint'), action: add }}
        filters={<><FilterDate state={state} name="from" label={t('audit.from')} /><FilterDate state={state} name="to" label={t('audit.to')} /></>} columns={[
          { key: 'name', header: t('fields.name'), cell: nameOf },
          { key: 'dates', header: t('holidays.dates'), cell: (day) => day.starts_on === day.ends_on ? formatDate(day.starts_on) : t('years.range', { from: formatDate(day.starts_on), to: formatDate(day.ends_on) }) },
          { key: 'type', header: t('holidays.type'), cell: (day) => t(`holidays.types.${day.type}`) },
          ...(editable ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (day: Holiday) => (
            <span className="inline-flex flex-wrap justify-end gap-2">
              <Button variant="secondary" size="sm" aria-label={t('common.editNamed', { name: nameOf(day) })} onClick={() => setEditing(day)}>{t('common.edit')}</Button>
              <Confirm title={t('classes.deleteTitle', { name: nameOf(day) })} action={t('classes.delete')} onConfirm={() => remove.mutateAsync(day)}
                trigger={<Button variant="secondary" size="sm" aria-label={t('classes.deleteNamed', { name: nameOf(day) })}>{t('classes.delete')}</Button>}>{t('holidays.deleteHint')}</Confirm>
            </span>
          ) }] : []),
        ]} />
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={editing === 'new' ? t('holidays.add') : t('holidays.edit')}>
        {editing && <HolidayForm holiday={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
      </Modal>
    </Page>
  );
}

const schema = z.object({
  name: z.string().trim().min(1).max(100), name_hi: z.string().trim().max(100).transform((value) => value || null),
  starts_on: z.string().min(1), ends_on: z.string(), type: z.enum(holidayTypes),
});

function HolidayForm({ holiday, onDone }: { holiday: Holiday | null; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(schema, { name: holiday?.name ?? '', name_hi: holiday?.name_hi ?? '', starts_on: holiday?.starts_on ?? '', ends_on: holiday?.ends_on ?? '', type: holiday?.type ?? 'school' });
  const save = useSave(['/holidays'], onDone);
  return (
    <Form form={form} onSubmit={async (values) => {
      const body = { ...values, ends_on: values.ends_on || values.starts_on };
      await (holiday ? api.patch(`/holidays/${holiday.id}`, body) : api.post('/holidays', body));
      await save(t('holidays.saved', { name: values.name }));
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="name" label={t('fields.name')} />
        <TextField name="name_hi" label={t('subjects.nameHi')} lang="hi" optional />
        <TextField name="starts_on" type="date" label={t('holidays.first')} />
        <TextField name="ends_on" type="date" label={t('holidays.last')} hint={t('holidays.lastHint')} optional />
      </div>
      <SelectField name="type" label={t('holidays.type')} hint={t('holidays.typeHint')} options={holidayTypes.map((type) => [type, t(`holidays.types.${type}`)])} />
      <SubmitButton>{t('common.save')}</SubmitButton>
    </Form>
  );
}
