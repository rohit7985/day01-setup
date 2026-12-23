import { useQueryClient } from '@tanstack/react-query';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCan, useSchool } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useList, useListState } from '@/shared/api/hooks';
import type { Severity, Ticket, TicketStatus } from '@/shared/api/types';
import { formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Form, SelectField, SubmitButton, TextArea, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { StatusPill } from '@/shared/ui/status';
import { Facts } from '@/shared/ui/surface';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';

export const severities: Severity[] = ['S1', 'S2', 'S3', 'S4'];
export const ticketStatuses: TicketStatus[] = ['open', 'pending', 'resolved', 'closed'];
const schema = z.object({ subject: z.string().trim().min(1).max(200), body: z.string().trim().min(1).max(5000), severity: z.enum(['S1', 'S2', 'S3', 'S4']) });

export function SupportPage() {
  const { t } = useTranslation();
  // Tickets stay open to schools whose subscription has lapsed, but not to support staff looking in.
  const lookingIn = useSchool().support_expires_at !== null;
  const canOpen = useCan()('support_ticket.create') && !lookingIn;
  const state = useListState(['status']);
  const query = useList<Ticket>('/support-tickets', state.params);
  const [creating, setCreating] = useState(false);
  const [shown, setShown] = useState<Ticket | null>(null);
  const open = canOpen && <Button onClick={() => setCreating(true)}><Plus aria-hidden />{t('support.open')}</Button>;
  return (
    <Page title={t('nav.support')} purpose={t('support.purpose')} action={open}>
      <ListView caption={t('nav.support')} query={query} state={state} empty={{ title: t('support.empty'), text: t('support.emptyHint') }}
        filters={<><SearchBox state={state} label={t('support.search')} /><FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={ticketStatuses.map((status) => [status, t(`status.${status}`)])} /></>}
        columns={[
          { key: 'subject', header: t('support.subject'), cell: (ticket) => <button type="button" className="min-h-11 text-left font-medium text-primary underline underline-offset-4 md:min-h-0" onClick={() => setShown(ticket)}>{ticket.subject}</button> },
          { key: 'severity', header: t('support.severity'), cell: (ticket) => t(`severity.${ticket.severity}`) },
          { key: 'status', header: t('fields.status'), cell: (ticket) => <StatusPill status={ticket.status} /> },
          { key: 'created', header: t('fields.created'), cell: (ticket) => formatDateTime(ticket.created_at) },
        ]} />
      <Modal open={creating} onOpenChange={setCreating} title={t('support.open')} description={t('support.openHint')}><TicketForm onDone={() => setCreating(false)} /></Modal>
      <Modal open={shown !== null} onOpenChange={() => setShown(null)} title={shown?.subject ?? ''}>{shown && <TicketDetail ticket={shown} />}</Modal>
    </Page>
  );
}

export function TicketDetail({ ticket }: { ticket: Ticket }) {
  const { t } = useTranslation();
  return (
    <div className="space-y-4">
      <p className="whitespace-pre-wrap">{ticket.body}</p>
      <Facts items={[
        [t('fields.status'), <StatusPill key="status" status={ticket.status} />], [t('support.severity'), t(`severity.${ticket.severity}`)],
        [t('support.raisedBy'), ticket.raised_by], [t('fields.created'), formatDateTime(ticket.created_at)],
        ...(ticket.resolution_note ? [[t('support.reply'), <span key="note" className="whitespace-pre-wrap">{ticket.resolution_note}</span>] as [string, React.ReactNode]] : []),
      ]} />
    </div>
  );
}

function TicketForm({ onDone }: { onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(schema, { subject: '', body: '', severity: 'S3' });
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.post('/support-tickets', values);
      await client.invalidateQueries({ queryKey: ['/support-tickets'] });
      toast.success(t('support.sent', { subject: values.subject }));
      onDone();
    }}>
      <TextField name="subject" label={t('support.subject')} maxLength={200} />
      <SelectField name="severity" label={t('support.severity')} options={severities.map((severity) => [severity, t(`severity.${severity}`)])} />
      <TextArea name="body" label={t('support.body')} hint={t('support.bodyHint')} rows={6} />
      <SubmitButton>{t('support.send')}</SubmitButton>
    </Form>
  );
}
