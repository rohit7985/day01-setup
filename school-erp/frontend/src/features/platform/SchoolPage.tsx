import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCan } from '@/features/auth/session';
import { profileFacts } from '@/features/school/profileFields';
import { subscriptionFacts } from '@/features/school/SubscriptionPage';
import { permissionLabel } from '@/features/people/permissions';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import type { Invitation, Plan, School, Subscription, SupportGrant } from '@/shared/api/types';
import { formatDate, formatDateTime, formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { CheckGroup, Form, SelectField, SubmitButton, TextArea, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { Card, Facts, Notice } from '@/shared/ui/surface';
import { useStartSupport } from './SupportAccessPage';

interface Detail {
  school: School; suspension_reason: string | null; subscription: Subscription;
  usage: { members: number; branches: number; last_activity_at: string | null }; pending_owner_invitation: Invitation | null;
}
type Dialog = 'suspend' | 'subscription' | 'support' | null;

export function SchoolPage() {
  const { t } = useTranslation();
  const { id } = useParams();
  const path = `/platform/schools/${id}`;
  const query = useData<Detail>(path);
  return (
    <Page title={query.data?.school.name ?? t('schools.one')} back={{ to: '/platform/schools', label: t('nav.schools') }}
      action={query.data && <StatusPill status={query.data.school.status} />}>
      <Loaded query={query} rows={8}>{(detail) => <SchoolDetail detail={detail} path={path} />}</Loaded>
    </Page>
  );
}

function SchoolDetail({ detail, path }: { detail: Detail; path: string }) {
  const { t } = useTranslation();
  const can = useCan();
  const { school, subscription, usage, pending_owner_invitation: invitation } = detail;
  const [dialog, setDialog] = useState<Dialog>(null);
  const close = () => setDialog(null);
  const refresh = [path, '/platform/schools', '/platform/dashboard', '/platform/subscriptions'];
  const resume = useAction(() => api.post(`${path}/resume`), { success: t('schools.resumed', { school: school.name }), refresh });
  const resend = useAction(() => api.post(`${path}/owner-invitation/resend`), { success: t('people.resent'), refresh: [path] });
  return (
    <div className="space-y-6">
      {school.status === 'suspended' && (
        <Notice tone="red" action={can('platform.schools.resume') && (
          <Confirm danger={false} trigger={<Button variant="secondary" size="sm">{t('schools.resume')}</Button>} title={t('schools.resumeTitle', { school: school.name })} action={t('schools.resume')} onConfirm={() => resume.mutateAsync()}>{t('schools.resumeText')}</Confirm>
        )}>{t('schools.suspendedFor', { reason: detail.suspension_reason ?? '—' })}</Notice>
      )}
      {invitation && (
        <Notice tone="amber" action={<Button variant="secondary" size="sm" busy={resend.isPending} onClick={() => resend.mutate()}>{t('people.resend')}</Button>}>
          {t('schools.ownerWaiting', { name: invitation.name, email: invitation.email, date: formatDate(invitation.expires_at) })}
        </Notice>
      )}
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <Card title={t('subscription.planTitle', { plan: subscription.plan.name })} actions={<StatusPill status={subscription.status} />}>
          <Facts items={subscriptionFacts(subscription, t)} />
          {can('platform.subscriptions.update') && <Button variant="secondary" className="mt-5" onClick={() => setDialog('subscription')}>{t('schools.changeSubscription')}</Button>}
        </Card>
        <Card title={t('schools.usage')}>
          <Facts items={[[t('schools.members'), formatNumber(usage.members)], [t('nav.branches'), formatNumber(usage.branches)], [t('schools.lastActivity'), usage.last_activity_at ? formatDateTime(usage.last_activity_at) : t('people.never')]]} />
        </Card>
        <Card title={t('nav.school')}><Facts items={[[t('schools.code'), school.code], ...profileFacts(school, t)]} /></Card>
        <Card title={t('schools.access')} description={t('schools.accessHint')}>
          <div className="flex flex-wrap gap-3">
            {can('platform.support.grant') && <Button variant="secondary" onClick={() => setDialog('support')}>{t('schools.openSupport')}</Button>}
            {school.status !== 'suspended' && can('platform.schools.suspend') && <Button variant="danger" onClick={() => setDialog('suspend')}>{t('schools.suspend')}</Button>}
          </div>
        </Card>
      </div>
      <Modal open={dialog === 'suspend'} onOpenChange={close} title={t('schools.suspendTitle', { school: school.name })} description={t('schools.suspendText')}><SuspendForm path={path} name={school.name} refresh={refresh} onDone={close} /></Modal>
      <Modal open={dialog === 'subscription'} onOpenChange={close} title={t('schools.changeSubscription')} description={school.name}><SubscriptionForm path={path} subscription={subscription} refresh={refresh} onDone={close} /></Modal>
      <Modal open={dialog === 'support'} onOpenChange={close} title={t('schools.openSupport')} description={t('schools.supportText', { school: school.name })}><SupportForm schoolId={school.id} /></Modal>
    </div>
  );
}

interface FormProps { path: string; refresh: string[]; onDone: () => void }
const suspendSchema = z.object({ reason: z.string().trim().min(1).max(500) });

function SuspendForm({ path, name, refresh, onDone }: FormProps & { name: string }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(suspendSchema, { reason: '' });
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.post(`${path}/suspend`, values);
      await Promise.all(refresh.map((key) => client.invalidateQueries({ queryKey: [key] })));
      toast.success(t('schools.suspendedDone', { school: name }));
      onDone();
    }}>
      <TextArea name="reason" label={t('schools.reason')} hint={t('schools.reasonHint')} rows={3} />
      <SubmitButton danger>{t('schools.suspend')}</SubmitButton>
    </Form>
  );
}

const money = z.string().trim().regex(/^(\d{1,10}(\.\d{1,2})?)?$/);
const subscriptionSchema = z.object({ plan_id: z.string(), billing_cycle: z.enum(['monthly', 'annual']), status: z.string(), price: money, trial_ends_at: z.string(), current_period_end: z.string() });

/** The school-local calendar day of a moment, as a date input wants it. */
const dayOf = (iso: string | null) => (iso ? new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date(iso)) : '');
const endOfDay = (day: string) => (day === '' ? null : `${day}T23:59:59+05:30`);

function SubscriptionForm({ path, subscription, refresh, onDone }: FormProps & { subscription: Subscription }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const plans = useData<Plan[]>('/platform/plans');
  const initial = {
    plan_id: String(subscription.plan.id), billing_cycle: subscription.billing_cycle, status: subscription.status as string, price: subscription.price ?? '',
    trial_ends_at: dayOf(subscription.trial_ends_at), current_period_end: dayOf(subscription.current_period_end),
  };
  const form = useSchemaForm(subscriptionSchema, initial);
  return (
    <Loaded query={plans}>
      {(list) => (
        <Form form={form} onSubmit={async (values) => {
          // Send only what was changed, so untouched dates keep their exact time.
          const next: Record<string, unknown> = { plan_id: Number(values.plan_id), billing_cycle: values.billing_cycle, status: values.status, price: values.price || null, trial_ends_at: endOfDay(values.trial_ends_at), current_period_end: endOfDay(values.current_period_end) };
          const changed = Object.fromEntries(Object.entries(next).filter(([key]) => values[key as keyof typeof values] !== initial[key as keyof typeof initial]));
          if (Object.keys(changed).length > 0) {
            await api.put(`${path}/subscription`, changed);
            await Promise.all(refresh.map((key) => client.invalidateQueries({ queryKey: [key] })));
            toast.success(t('schools.subscriptionSaved'));
          }
          onDone();
        }}>
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField name="plan_id" label={t('dashboard.plan')} options={list.filter((plan) => plan.is_active || plan.id === subscription.plan.id).map((plan) => [plan.id, plan.name])} />
            <SelectField name="status" label={t('fields.status')} options={(['trial', 'active', 'past_due', 'expired', 'suspended'] as const).map((status) => [status, t(`status.${status}`)])} />
            <SelectField name="billing_cycle" label={t('subscription.cycle')} options={[['annual', t('cycles.annual')], ['monthly', t('cycles.monthly')]]} />
            <TextField name="price" label={t('schools.price')} hint={t('schools.priceHint')} inputMode="decimal" optional />
            <TextField name="trial_ends_at" type="date" label={t('subscription.trialEnds')} optional />
            <TextField name="current_period_end" type="date" label={t('subscription.periodEnds')} optional />
          </div>
          <SubmitButton>{t('schools.saveSubscription')}</SubmitButton>
        </Form>
      )}
    </Loaded>
  );
}

const grantable = ['school.view', 'school.settings.view', 'branch.view', 'member.view', 'role.view', 'subscription.view', 'support_ticket.view'];
const supportSchema = z.object({ justification: z.string().trim().min(10).max(500), permissions: z.array(z.string()).min(1), ttl_minutes: z.string().transform(Number) });

function SupportForm({ schoolId }: { schoolId: number }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const start = useStartSupport(() => void navigate('/dashboard'));
  const form = useSchemaForm(supportSchema, { justification: '', permissions: ['school.view'], ttl_minutes: '30' });
  return (
    <Form form={form} onSubmit={async (values) => {
      const { data } = await api.post<{ data: SupportGrant }>('/platform/support-access-grants', { school_id: schoolId, ...values });
      await start.mutateAsync(data.id);
    }}>
      <TextArea name="justification" label={t('supportAccess.reason')} hint={t('supportAccess.reasonHint')} rows={3} />
      <CheckGroup name="permissions" label={t('supportAccess.scope')} options={grantable.map((permission) => [permission, permissionLabel(permission)])} />
      <SelectField name="ttl_minutes" label={t('supportAccess.duration')} options={[15, 30, 60, 240].map((minutes) => [minutes, t('supportAccess.minutes', { count: minutes })])} />
      <SubmitButton>{t('schools.openSupport')}</SubmitButton>
    </Form>
  );
}
