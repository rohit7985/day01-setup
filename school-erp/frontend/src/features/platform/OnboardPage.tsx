import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';
import { z } from 'zod';
import { ProfileFields, phone, profileDefaults, profileShape } from '@/features/school/profileFields';
import { api } from '@/shared/api/client';
import { useData } from '@/shared/api/hooks';
import type { Plan, School } from '@/shared/api/types';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card } from '@/shared/ui/surface';

const schema = z.object({
  ...profileShape,
  owner: z.object({ name: z.string().trim().min(1).max(125), email: z.email().max(190), phone }),
  plan_id: z.string().min(1).transform(Number), billing_cycle: z.enum(['monthly', 'annual']),
});

export function OnboardPage() {
  const { t } = useTranslation();
  const plans = useData<Plan[]>('/platform/plans');
  return <Page title={t('schools.onboard')} purpose={t('onboard.purpose')} back={{ to: '/platform/schools', label: t('nav.schools') }}><Loaded query={plans}>{(data) => <OnboardForm plans={data.filter((plan) => plan.is_active)} />}</Loaded></Page>;
}

function OnboardForm({ plans }: { plans: Plan[] }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const client = useQueryClient();
  const form = useSchemaForm(schema, { ...profileDefaults(), owner: { name: '', email: '', phone: '' }, plan_id: '', billing_cycle: 'annual' });
  return (
    <Form form={form} onSubmit={async (values) => {
      const { data } = await api.post<{ data: School }>('/platform/schools', values);
      await Promise.all(['/platform/schools', '/platform/dashboard', '/platform/subscriptions'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('onboard.created', { school: data.name, email: values.owner.email }));
      void navigate(`/platform/schools/${data.id}`);
    }}>
      <Card title={t('onboard.owner')} description={t('onboard.ownerHint')}>
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField name="owner.name" label={t('fields.fullName')} autoComplete="off" />
          <TextField name="owner.email" type="email" label={t('fields.email')} autoComplete="off" autoCapitalize="none" />
          <TextField name="owner.phone" type="tel" label={t('fields.phone')} autoComplete="off" optional />
        </div>
      </Card>
      <Card title={t('onboard.plan')} description={t('onboard.planHint')}>
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField name="plan_id" label={t('dashboard.plan')} placeholder={t('common.choose')} options={plans.map((plan) => [plan.id, t('onboard.planOption', { plan: plan.name, days: plan.trial_days })])} />
          <SelectField name="billing_cycle" label={t('subscription.cycle')} options={[['annual', t('cycles.annual')], ['monthly', t('cycles.monthly')]]} />
        </div>
      </Card>
      <Card title={t('nav.school')} description={t('onboard.schoolHint')}><ProfileFields /></Card>
      <SubmitButton>{t('onboard.action')}</SubmitButton>
    </Form>
  );
}
