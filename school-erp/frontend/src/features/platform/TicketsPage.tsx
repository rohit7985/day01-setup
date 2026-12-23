import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { severities, TicketDetail, ticketStatuses } from '@/features/school/SupportPage';
import { api } from '@/shared/api/client';
import { useList, useListState } from '@/shared/api/hooks';
import type { Ticket } from '@/shared/api/types';
import { formatDateTime } from '@/shared/lib/format';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextArea, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';

export function TicketsPage() {
  const { t } = useTranslation();
  const state = useListState(['status']);
  const query = useList<Ticket>('/platform/tickets', { sort: 'severity', ...state.params });
  const [shown, setShown] = useState<Ticket | null>(null);
  return (
    <Page title={t('nav.tickets')} purpose={t('tickets.purpose')}>
      <ListView caption={t('nav.tickets')} query={query} state={state} empty={{ title: t('tickets.empty'), text: t('tickets.emptyHint') }}
        filters={<><SearchBox state={state} label={t('support.search')} /><FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={ticketStatuses.map((status) => [status, t(`status.${status}`)])} /></>}
        columns={[
          { key: 'subject', header: t('support.subject'), cell: (ticket) => <button type="button" className="min-h-11 text-left font-medium text-primary underline underline-offset-4 md:min-h-0" onClick={() => setShown(ticket)}>{ticket.subject}</button> },
          { key: 'school', header: t('schools.one'), cell: (ticket) => ticket.school?.name },
          { key: 'severity', header: t('support.severity'), cell: (ticket) => t(`severity.${ticket.severity}`) },
          { key: 'status', header: t('fields.status'), cell: (ticket) => <StatusPill status={ticket.status} /> },
          { key: 'created', header: t('fields.created'), cell: (ticket) => formatDateTime(ticket.created_at) },
        ]} />
      <Modal open={shown !== null} onOpenChange={() => setShown(null)} title={shown?.subject ?? ''} description={shown?.school?.name}>
        {shown && <div className="space-y-6"><TicketDetail ticket={shown} /><AnswerForm ticket={shown} onDone={() => setShown(null)} /></div>}
      </Modal>
    </Page>
  );
}

const schema = z.object({ status: z.enum(['open', 'pending', 'resolved', 'closed']), severity: z.enum(['S1', 'S2', 'S3', 'S4']), resolution_note: z.string().trim().max(5000).transform((value) => value || null) });

function AnswerForm({ ticket, onDone }: { ticket: Ticket; onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(schema, { status: ticket.status, severity: ticket.severity, resolution_note: ticket.resolution_note ?? '' });
  return (
    <Form form={form} className="border-t border-line pt-5" onSubmit={async (values) => {
      await api.patch(`/platform/tickets/${ticket.id}`, values);
      await Promise.all(['/platform/tickets', '/platform/dashboard'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('tickets.saved'));
      onDone();
    }}>
      <div className="grid gap-4 sm:grid-cols-2">
        <SelectField name="status" label={t('fields.status')} options={ticketStatuses.map((status) => [status, t(`status.${status}`)])} />
        <SelectField name="severity" label={t('support.severity')} options={severities.map((severity) => [severity, t(`severity.${severity}`)])} />
      </div>
      <TextArea name="resolution_note" label={t('support.reply')} hint={t('tickets.replyHint')} optional />
      <SubmitButton>{t('tickets.save')}</SubmitButton>
    </Form>
  );
}
