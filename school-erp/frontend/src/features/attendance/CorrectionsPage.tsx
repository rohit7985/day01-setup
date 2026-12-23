import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useList, useListState } from '@/shared/api/hooks';
import { formatDate } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView } from '@/shared/ui/table';
import type { Correction } from './types';

const refresh = ['/attendance', '/dashboard', '/students'];

export function CorrectionsPage() {
  const { t } = useTranslation();
  const decides = useCanChange()('attendance.correct.approve');
  const state = useListState(['status']);
  const query = useList<Correction>('/attendance/corrections', state.params);
  const [refusing, setRefusing] = useState<Correction | null>(null);
  const approve = useAction((row: Correction) => api.put(`/attendance/corrections/${row.id}`, { approve: true }), { success: t('attendance.approved'), refresh });
  const mark = (value: Correction['from_status']) => (value === null ? t('attendance.notMarked') : t(`attendance.marks.${value}`));
  return (
    <Page title={t('attendance.corrections')} purpose={t('attendance.correctionsPurpose')} back={{ to: '/attendance', label: t('nav.attendance') }}>
      <ListView caption={t('attendance.corrections')} query={query} state={state} empty={{ title: t('attendance.noCorrections'), text: t('attendance.correctionsPurpose') }}
        filters={<FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={(['pending', 'approved', 'rejected'] as const).map((status) => [status, t(`status.${status}`)])} />} columns={[
          { key: 'student', header: t('fields.name'), cell: (row) => <>{row.student}<span className="block text-sm font-normal text-muted">{row.class}</span></> },
          { key: 'date', header: t('attendance.date'), cell: (row) => formatDate(row.date) },
          { key: 'change', header: t('audit.changes'), cell: (row) => t('attendance.change', { from: mark(row.from_status), to: mark(row.to_status) }) },
          { key: 'reason', header: t('students.reason'), cell: (row) => <>{row.reason}<span className="block text-sm text-muted">{row.requested_by}</span></> },
          { key: 'status', header: t('fields.status'), cell: (row) => <><StatusPill status={row.status} />{row.decided_by && <span className="block text-sm text-muted">{row.decided_by}{row.decision_note && `: ${row.decision_note}`}</span>}</> },
          ...(decides ? [{ key: 'actions', header: t('fields.actions'), align: 'right' as const, cell: (row: Correction) => row.status !== 'pending' ? '—' : row.is_own ? <span className="text-sm text-muted">{t('attendance.ownRequest')}</span> : (
            <span className="inline-flex flex-wrap justify-end gap-2">
              <Button size="sm" busy={approve.isPending} aria-label={t('attendance.approveNamed', { name: row.student })} onClick={() => approve.mutate(row)}>{t('attendance.approve')}</Button>
              <Button variant="secondary" size="sm" aria-label={t('attendance.refuseNamed', { name: row.student })} onClick={() => setRefusing(row)}>{t('attendance.refuse')}</Button>
            </span>
          ) }] : []),
        ]} />
      <Modal open={refusing !== null} onOpenChange={() => setRefusing(null)} title={t('attendance.refuseNamed', { name: refusing?.student ?? '' })}>{refusing && <RefuseForm row={refusing} onDone={() => setRefusing(null)} />}</Modal>
    </Page>
  );
}

function RefuseForm({ row, onDone }: { row: Correction; onDone: () => void }) {
  const { t } = useTranslation();
  const form = useSchemaForm(z.object({ note: z.string().trim().min(1).max(255) }), { note: '' });
  const save = useSave(refresh, onDone);
  return (
    <Form form={form} onSubmit={async (values) => { await api.put(`/attendance/corrections/${row.id}`, { approve: false, ...values }); await save(t('attendance.refused')); }}>
      <TextField name="note" label={t('students.reason')} />
      <SubmitButton danger>{t('attendance.refuse')}</SubmitButton>
    </Form>
  );
}
